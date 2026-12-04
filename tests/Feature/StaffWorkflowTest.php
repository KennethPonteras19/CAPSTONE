<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Consumable;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Staff;
use App\Support\ModuleAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\AuthenticationTestCase as TestCase;

class StaffWorkflowTest extends TestCase
{
    private Staff $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->staff = Staff::create(['name' => 'Test Cashier', 'username' => 'cashier', 'password' => 'password123', 'role' => 'Staff', 'is_active' => true]);
        $this->actingAs($this->staff, 'staff');
    }

    private function product(array $attributes = []): Product
    {
        return Product::create(array_merge(['name' => 'Cement', 'category' => 'Building Materials', 'stock' => 10, 'price' => '100.25', 'status' => 'Available'], $attributes));
    }

    private function payload(Product $product, array $overrides = []): array
    {
        return array_merge(['request_key' => (string) Str::uuid(), 'action' => 'checkout', 'type' => 'Pickup',
            'payment_method' => 'Cash', 'amount_tendered' => '1000.00',
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'discount_percent' => 0]]], $overrides);
    }

    private function customer(): Customer
    {
        return Customer::create(['name' => 'Buyer One', 'phone' => '09171234567', 'address' => 'Silang, Cavite', 'is_active' => true]);
    }

    public function test_order_back_link_keeps_listing_filters_and_has_a_safe_fallback(): void
    {
        $this->postJson(route('pos.checkout'), $this->payload($this->product()))->assertOk();
        $order = Order::firstOrFail();
        $listing = route('orders', ['status' => 'Completed', 'page' => 2]);
        $this->from($listing)->get(route('staff.orders.show', $order))
            ->assertOk()->assertSee('href="'.e($listing).'"', false);
        $this->from('https://outside.example/orders')->get(route('staff.orders.show', $order))
            ->assertOk()->assertSee('href="'.route('orders').'"', false)
            ->assertDontSee('outside.example');
    }

    public function test_regular_and_online_orders_are_filtered_and_paginated_separately(): void
    {
        $attributes = ['staff_name' => 'Test Cashier', 'customer_name' => 'Table Test Buyer',
            'type' => 'Pickup', 'status' => 'Pending', 'subtotal' => 100, 'total_amount' => 100];

        foreach (range(1, 16) as $index) {
            Order::create([...$attributes, 'number' => "REGULAR-{$index}", 'request_key' => (string) Str::uuid(),
                'staff_id' => $index === 1 ? null : $this->staff->id, 'payment_method' => 'Online']);
            Order::create([...$attributes, 'number' => "ONLINE-{$index}", 'request_key' => (string) Str::uuid(),
                'scheduled_at' => now()->addDay(), 'payment_method' => 'Cash']);
        }
        Order::create([...$attributes, 'number' => 'ONLINE-OTHER', 'request_key' => (string) Str::uuid(),
            'customer_name' => 'Other Buyer', 'scheduled_at' => now()->addDay()]);

        $filters = ['search' => 'Table Test Buyer'];
        $onlinePage = route('orders', [...$filters, 'online_orders_page' => 2]);

        $this->get(route('orders', $filters))->assertOk()
            ->assertSeeTextInOrder(['Regular Orders', 'REGULAR-16', 'Online Orders', 'ONLINE-16'])
            ->assertDontSee('ONLINE-OTHER')
            ->assertSee('href="'.e($onlinePage).'#online-orders"', false)
            ->assertViewHas('orders', fn ($orders) => $orders->total() === 16 && $orders->every(fn (Order $order) => ! $order->isPlacedOnline()))
            ->assertViewHas('onlineOrders', fn ($orders) => $orders->total() === 16 && $orders->every(fn (Order $order) => $order->isPlacedOnline()));

        $this->get($onlinePage)->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->currentPage() === 1)
            ->assertViewHas('onlineOrders', fn ($orders) => $orders->pluck('number')->all() === ['ONLINE-1']);

        $this->get(route('orders', [...$filters, 'page' => 2]))->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->pluck('number')->all() === ['REGULAR-1'])
            ->assertViewHas('onlineOrders', fn ($orders) => $orders->currentPage() === 1);
    }

    public function test_checkout_uses_database_prices_quantities_cashier_and_updates_every_screen(): void
    {
        $product = $this->product();
        $data = $this->payload($product);
        $data['items'][0]['price'] = '0.01';
        $data['total_amount'] = '0.01';
        $checkout = $this->postJson('/pos/checkout', $data)->assertOk()
            ->assertJsonStructure(['redirect', 'number', 'receipt' => ['url', 'label', 'choices']]);
        $order = Order::firstOrFail();
        $checkout->assertJsonPath('receipt.url', route('staff.receipts.show', ['order' => $order, 'template' => 'cash-sale']));
        $this->get($checkout->json('receipt.url'))->assertOk()->assertSee('CASH SALES TRANSACTION SLIP');
        $this->assertEquals('200.50', $order->total_amount);
        $this->assertEquals('200.50', $order->paid_amount);
        $this->assertSame('Test Cashier', $order->staff_name);
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertSame(2, $product->fresh()->reserved_stock);
        $this->assertDatabaseHas('sales', ['order_id' => $order->id, 'qty' => 2, 'total_amount' => 200.50, 'paid_amount' => 200.50]);
        $this->assertDatabaseHas('order_payments', ['order_id' => $order->id, 'amount' => 200.50, 'tendered' => 1000]);
        $this->get('/dashboardstaff')->assertOk()->assertViewHas('metrics', fn ($metrics) => !array_key_exists('Items Sold Today', $metrics) && $metrics['Transactions Today'] == 1);
        $this->get('/transactions')->assertOk()->assertSee($order->number)->assertSee('200.50');
        $this->get('/staff/orders/'.$order->id)->assertOk()->assertSee('Cement')->assertSee('799.50');
        $this->get('/staff/inventory')->assertOk()->assertSee('Cement');
        $this->getJson('/staff/catalog')->assertOk()->assertJsonFragment(['stock' => 10]);
    }

    public function test_insufficient_stock_rolls_back_the_entire_cart(): void
    {
        $first = $this->product();
        $second = $this->product(['name' => 'Steel', 'stock' => 1]);
        $data = $this->payload($first);
        $data['items'][] = ['product_id' => $second->id, 'quantity' => 2];
        $this->postJson('/pos/checkout', $data)->assertUnprocessable()->assertJsonValidationErrors('order');
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('order_payments', 0);
        $this->assertSame(10, $first->fresh()->stock);
        $this->assertSame(1, $second->fresh()->stock);
    }

    public function test_pos_cannot_sell_or_quote_a_stocked_item_awaiting_its_price(): void
    {
        $product = $this->product(['price' => 0, 'price_pending' => true]);

        $this->getJson(route('staff.catalog'))->assertOk()->assertJsonCount(0);
        foreach (['checkout', 'quote'] as $action) {
            $this->postJson(route('pos.checkout'), $this->payload($product, ['action' => $action]))
                ->assertUnprocessable()->assertJsonValidationErrors('order');
        }
        $this->assertSame(10, $product->refresh()->stock);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_staff_inventory_and_orders_find_items_using_partial_keywords(): void
    {
        $paint = $this->product(['name' => 'Boysen Flatwall Enamel White B-800', 'category' => 'Paint', 'brand' => 'Boysen']);
        $primer = $this->product(['name' => 'Boysen Primer B-55', 'category' => 'Paint', 'brand' => 'Boysen']);
        $this->postJson(route('pos.checkout'), $this->payload($paint))->assertOk();
        $this->postJson(route('pos.checkout'), $this->payload($primer))->assertOk();
        $matchingOrder = Order::oldest('id')->firstOrFail();

        $this->get(route('staff.inventory', ['search' => 'b-800   boys', 'category' => 'Paint']))->assertOk()
            ->assertViewHas('products', fn ($products) => $products->pluck('id')->all() === [$paint->id]);
        $this->get(route('orders', ['search' => 'b-800   boys']))->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->pluck('id')->all() === [$matchingOrder->id]);
    }

    public function test_pos_catalog_reports_boxes_without_changing_the_selling_quantity(): void
    {
        $nails = $this->product(['name' => 'Common Nails 2"', 'stock' => 625, 'stock_unit' => 'kg', 'units_per_box' => 25]);
        $cement = $this->product(['stock_unit' => 'bag']);

        $products = $this->get(route('pos'))->assertOk()->viewData('products');
        $this->assertSame(25, $products->firstWhere('id', $nails->id)['stock_boxes']);
        $this->assertNull($products->firstWhere('id', $cement->id)['stock_boxes']);

        $nails->update(['stock' => 601]);
        $this->getJson(route('staff.catalog'))->assertOk()
            ->assertJsonFragment(['id' => $nails->id, 'stock' => 601, 'stock_boxes' => 25, 'unit' => 'kg']);

        $nails->update(['stock' => 600]);
        $this->getJson(route('staff.catalog'))->assertOk()
            ->assertJsonFragment(['id' => $nails->id, 'stock' => 600, 'stock_boxes' => 24, 'unit' => 'kg']);
    }

    public function test_checkout_retry_is_idempotent_and_receipts_are_unique(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 28)->setTime(10, 0));
        $product = $this->product();
        $data = $this->payload($product);
        $this->postJson('/pos/checkout', $data)->assertOk()->assertJsonPath('number', 'ORD-20261128-01');
        $this->postJson('/pos/checkout', $data)->assertOk()->assertJsonPath('number', 'ORD-20261128-01');
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_payments', 1);
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertSame(2, $product->fresh()->reserved_stock);
        $this->postJson('/pos/checkout', $this->payload($product))->assertOk()->assertJsonPath('number', 'ORD-20261128-02');
        $this->travel(1)->day();
        $this->postJson('/pos/checkout', $this->payload($product))->assertOk()->assertJsonPath('number', 'ORD-20261129-01');
    }

    public function test_pos_can_create_a_named_customer_and_keep_anonymous_walk_ins(): void
    {
        $product = $this->product();
        $this->postJson('/pos/checkout', $this->payload($product, [
            'customer_name' => 'Maya Buyer',
            'customer_phone' => '09171234567',
        ]))->assertOk();

        $order = Order::firstOrFail();
        $this->assertDatabaseHas('customers', [
            'id' => $order->customer_id,
            'name' => 'Maya Buyer',
            'phone' => '09171234567',
        ]);
        $this->assertSame('Maya Buyer', $order->customer_name);

        $this->postJson('/pos/checkout', $this->payload($this->product()))->assertOk();
        $walkIn = Order::where('id', '!=', $order->id)->firstOrFail();
        $this->assertNull($walkIn->customer_id);
        $this->assertSame('POS Customer', $walkIn->customer_name);
    }

    public function test_duplicate_products_invalid_quantities_and_discounts_are_rejected(): void
    {
        $product = $this->product();
        $data = $this->payload($product);
        $data['items'][] = $data['items'][0];
        $this->postJson('/pos/checkout', $data)->assertUnprocessable()->assertJsonValidationErrors('order');
        $data['items'] = [['product_id' => $product->id, 'quantity' => -1, 'discount_percent' => 101]];
        $this->postJson('/pos/checkout', $data)->assertUnprocessable()->assertJsonValidationErrors(['items.0.quantity', 'items.0.discount_percent']);
        $data['items'][0] = ['product_id' => $product->id, 'quantity' => 1.5];
        $this->postJson('/pos/checkout', $data)->assertUnprocessable()->assertJsonValidationErrors('order');
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_held_order_and_quotation_are_saved_without_sales_and_can_be_resumed(): void
    {
        $product = $this->product();
        $this->postJson('/pos/checkout', $this->payload($product, ['action' => 'hold']))->assertOk();
        $order = Order::firstOrFail();
        $this->assertSame('Held', $order->status);
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertSame(0, $product->fresh()->reserved_stock);
        $this->assertDatabaseCount('sales', 0);
        $this->get('/pos?order='.$order->id)->assertOk()->assertSee($order->number);
        $product->update(['price' => '125.00']);
        $this->postJson('/pos/checkout', $this->payload($product, ['order_id' => $order->id, 'version' => 1]))->assertOk();
        $this->assertEquals('250.00', $order->fresh()->total_amount);
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertSame(2, $product->fresh()->reserved_stock);
        $this->assertDatabaseCount('orders', 1);
        $this->postJson('/pos/checkout', $this->payload($product, ['order_id' => $order->id, 'version' => 1]))->assertUnprocessable();
        $customer = $this->customer();
        $this->postJson('/pos/checkout', $this->payload($product, ['action' => 'quote', 'customer_id' => $customer->id]))->assertOk();
        $this->assertDatabaseHas('orders', ['status' => 'Quotation', 'paid_amount' => 0]);
        $quotation = Order::where('status', 'Quotation')->sole();
        $this->get('/pos?order='.$quotation->id)->assertOk()
            ->assertSee('id="customerId" value="'.$customer->id.'"', false)
            ->assertSee('placeholder="Search by name or contact number" value="'.e($customer->name).'"', false);
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertSame(2, $product->fresh()->reserved_stock);
    }

    public function test_discounts_delivery_partial_payment_and_followup_payment_reconcile(): void
    {
        $product = $this->product(['price' => 100]);
        $second = $this->product(['name' => 'Steel', 'price' => 50]);
        $customer = $this->customer();
        $data = $this->payload($product, ['type' => 'Delivery', 'customer_id' => $customer->id, 'address' => 'Silang, Cavite', 'delivery_fee' => 30, 'amount_tendered' => 100,
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'discount_amount' => 20], ['product_id' => $second->id, 'quantity' => 1]]]);
        $this->postJson('/pos/checkout', $data)->assertOk();
        $order = Order::firstOrFail();
        $this->assertEquals('30.00', $order->delivery_fee);
        $this->assertEquals('260.00', $order->total_amount);
        $this->assertEquals('20.00', $order->discount_amount);
        $this->assertSame('Partial', $order->payment_status);
        $this->postJson(route('staff.orders.payment', $order), ['request_key' => (string) Str::uuid(),
            'method' => 'Cheque', 'amount' => 160, 'reference' => 'OLD-METHOD'])
            ->assertUnprocessable()->assertJsonValidationErrors('method');
        $this->assertEquals(260, Sale::sum('total_amount'));
        $this->assertEquals(100, Sale::sum('paid_amount'));
        $payment = ['request_key' => (string) Str::uuid(), 'method' => 'Cash', 'amount' => 700];
        $this->post(route('staff.orders.payment', $order), $payment)->assertSessionHasNoErrors();
        $this->post(route('staff.orders.payment', $order), $payment)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('order_payments', 2);
        $this->assertEquals(260, Sale::sum('paid_amount'));
        $this->assertSame('Paid', $order->fresh()->payment_status);
        $this->get('/customers?customer='.$customer->id)->assertOk()
            ->assertSee('href="'.route('orders', ['customer' => $customer->id]).'"', false);
        $this->get(route('orders', ['customer' => $customer->id]))->assertOk()->assertSee($order->number);
        $this->get('/transactions?payment_status=Paid')->assertOk()->assertSee($order->number);
        $this->get('/transactions?payment_status=Partial')->assertOk()->assertDontSee($order->number);
    }

    public function test_pos_discount_in_pesos_cannot_exceed_the_line_and_stays_fixed_when_resuming_a_draft(): void
    {
        $product = $this->product(['price' => 100]);
        $item = ['product_id' => $product->id, 'quantity' => 2, 'discount_amount' => 200.01];
        $payload = $this->payload($product, ['action' => 'hold', 'items' => [$item]]);

        $this->postJson(route('pos.checkout'), $payload)->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.discount_amount');
        $this->assertDatabaseCount('orders', 0);

        $payload['items'][0]['discount_amount'] = 19.37;
        $this->postJson(route('pos.checkout'), $payload)->assertOk();
        $order = Order::sole();
        $this->get(route('pos', ['order' => $order->id]))->assertOk()
            ->assertViewHas('draft', fn (Order $draft) => (float) $draft->items->sole()->discount_amount === 19.37);

        $payload['items'][0]['quantity'] = 3;
        $this->postJson(route('pos.checkout'), array_replace($payload, [
            'request_key' => (string) Str::uuid(), 'action' => 'checkout', 'order_id' => $order->id, 'version' => $order->version,
        ]))->assertOk();
        $this->assertSame('19.37', $order->fresh()->discount_amount);
        $this->assertSame('280.63', $order->fresh()->total_amount);
    }

    public function test_staff_can_save_item_discounts_on_an_order_with_a_partial_payment(): void
    {
        $first = $this->product(['price' => 100]);
        $second = $this->product(['name' => 'Steel', 'price' => 50]);
        $this->postJson(route('pos.checkout'), $this->payload($first, [
            'customer_id' => $this->customer()->id, 'amount_tendered' => 100,
            'items' => [['product_id' => $first->id, 'quantity' => 2, 'discount_percent' => 10],
                ['product_id' => $second->id, 'quantity' => 1]],
        ]))->assertOk();
        $order = Order::sole();
        [$firstItem, $secondItem] = $order->items()->orderBy('id')->get()->all();
        $payment = $order->payments()->sole();
        $payment->update(['order_total_at_payment' => null]);
        $url = route('staff.orders.discounts', $order);

        $this->get(route('staff.orders.show', $order))->assertOk()->assertSee('Total Discount')
            ->assertSee('name="discounts['.$firstItem->id.']"', false)->assertSee('Press Enter to save discounts.')
            ->assertDontSee('>Save discounts</button>', false);

        $data = ['version' => $order->version, 'discounts' => [$firstItem->id => '30.25', $secondItem->id => '5.50']];
        $this->patch($url, $data)->assertSessionHasNoErrors();
        $this->assertSame('35.75', $order->refresh()->discount_amount);
        $this->assertSame('214.25', $order->total_amount);
        $this->assertEquals(114.25, $order->balance);
        $this->assertSame('Partial', $order->payment_status);
        $this->assertEquals(169.75, $firstItem->refresh()->total_amount);
        $this->assertEquals(44.50, $secondItem->refresh()->total_amount);
        $this->assertEquals(214.25, Sale::sum('total_amount'));
        $this->assertEquals(100, Sale::sum('paid_amount'));
        $this->assertEquals(230, $payment->refresh()->order_total_at_payment);
        $this->get(route('staff.receipts.show', ['order' => $order, 'template' => 'payment', 'payment' => $payment->id]))
            ->assertOk()->assertViewHas('previousBalance', 230.0)->assertViewHas('remainingBalance', 130.0);

        $this->patchJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('order');
        $this->patchJson($url, ['version' => $order->version, 'discounts' => [99999999 => '5.00']])
            ->assertUnprocessable()->assertJsonValidationErrors('discounts');
        $this->patchJson($url, ['version' => $order->version, 'discounts' => [$firstItem->id => '200.01']])
            ->assertUnprocessable()->assertJsonValidationErrors('discounts.'.$firstItem->id);
        $this->patchJson($url, ['version' => $order->version, 'discounts' => [$firstItem->id => '180', $secondItem->id => '50']])
            ->assertUnprocessable()->assertJsonValidationErrors('order');
        $this->assertEquals(30.25, $firstItem->refresh()->discount_amount);
        $this->assertSame('214.25', $order->fresh()->total_amount);
    }

    public function test_staff_payment_reference_is_required_only_for_online_payments(): void
    {
        $this->postJson(route('pos.checkout'), $this->payload($this->product(), [
            'customer_id' => $this->customer()->id, 'amount_tendered' => 25,
        ]))->assertOk();
        $order = Order::sole();
        $url = route('staff.orders.payment', $order);
        $payment = ['request_key' => (string) Str::uuid(), 'amount' => 40];

        $html = $this->get(route('staff.orders.show', $order))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-payment-reference-field\s+hidden\b/', $html);
        $this->postJson($url, $payment + ['method' => 'Online'])->assertUnprocessable()->assertJsonValidationErrors('reference');
        $this->post($url, $payment + ['method' => 'Cash', 'reference' => 'NOT-APPLICABLE'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('order_payments', ['request_key' => $payment['request_key'], 'reference' => null]);
        $this->post($url, ['request_key' => (string) Str::uuid(), 'amount' => 40, 'method' => 'Online', 'reference' => 'ONLINE-REF'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('order_payments', ['order_id' => $order->id, 'method' => 'Online', 'reference' => 'ONLINE-REF']);
    }

    public function test_unpaid_cancellation_releases_stock_once_and_removes_revenue(): void
    {
        $product = $this->product(['stock' => 2, 'status' => 'Low Stock']);
        $this->postJson('/pos/checkout', $this->payload($product, ['type' => 'Pickup', 'customer_id' => $this->customer()->id, 'payment_method' => 'Charge', 'amount_tendered' => 0]))->assertOk();
        $order = Order::firstOrFail();
        $this->assertSame(2, $product->fresh()->stock);
        $this->assertSame(2, $product->fresh()->reserved_stock);
        $this->assertSame('Low Stock', $product->fresh()->status);
        $this->patch(route('staff.orders.status', $order), ['status' => 'Cancelled', 'version' => 1])->assertSessionHasNoErrors();
        $this->assertSame(2, $product->fresh()->stock);
        $this->assertSame(0, $product->fresh()->reserved_stock);
        $this->assertDatabaseCount('sales', 0);
        $this->patchJson(route('staff.orders.status', $order), ['status' => 'Cancelled', 'version' => 2])->assertUnprocessable();
        $this->assertSame(2, $product->fresh()->stock);
    }

    public function test_paid_order_cannot_be_cancelled_and_fulfillment_follows_valid_transitions(): void
    {
        $product = $this->product();
        $consumable = Consumable::create(['name' => 'Sealant', 'unit' => 'L', 'stock' => 2.5, 'price' => 40, 'is_active' => true]);
        $data = $this->payload($product, ['type' => 'Delivery', 'customer_id' => $this->customer()->id, 'address' => 'Silang, Cavite', 'delivery_fee' => 0]);
        $data['items'][] = ['item_type' => 'consumable', 'item_id' => $consumable->id, 'quantity' => 0.75];
        $this->postJson('/pos/checkout', $data)->assertOk();
        $order = Order::firstOrFail();
        $this->patchJson(route('staff.orders.status', $order), ['status' => 'Cancelled', 'version' => 1])->assertUnprocessable();
        $this->patchJson(route('staff.orders.status', $order), ['status' => 'Completed', 'version' => 1])->assertUnprocessable();
        foreach (['Processing', 'Ready', 'Out for Delivery', 'Completed'] as $index => $status) {
            $this->patch(route('staff.orders.status', $order), ['status' => $status, 'version' => $index + 1])->assertSessionHasNoErrors();
            $this->assertSame($status === 'Processing' ? 10 : 8, $product->fresh()->stock);
            $this->assertEquals($status === 'Processing' ? 2.5 : 1.75, $consumable->fresh()->stock);
            $this->assertSame($status === 'Processing', $order->fresh()->stock_reserved);
        }
        $this->assertNotNull($order->fresh()->completed_at);
        $this->assertDatabaseHas('sales', ['order_id' => $order->id, 'status' => 'Completed']);
        $this->patchJson(route('staff.orders.status', $order), ['status' => 'Completed', 'version' => $order->fresh()->version])
            ->assertUnprocessable();
        $this->assertSame(8, $product->fresh()->stock);
        $this->assertSame(8, $product->fresh()->availableStock());
        $this->assertEquals(1.75, $consumable->fresh()->stock);
        $this->assertSame(1.75, $consumable->fresh()->availableStock());
    }

    public function test_delivery_charge_partial_and_electronic_payments_validate_required_details(): void
    {
        $product = $this->product();
        $this->get(route('pos'))->assertOk()->assertDontSee('value="Cheque"', false);
        $this->postJson('/pos/checkout', $this->payload($product, ['payment_method' => 'Cheque', 'reference' => 'OLD-METHOD']))
            ->assertUnprocessable()->assertJsonValidationErrors('payment_method');
        foreach ([['type' => 'Delivery'], ['payment_method' => 'Charge', 'amount_tendered' => 0], ['amount_tendered' => 1]] as $overrides) {
            $this->postJson('/pos/checkout', $this->payload($product, $overrides))->assertUnprocessable();
        }
        $this->postJson('/pos/checkout', $this->payload($product, ['payment_method' => 'Online']))->assertUnprocessable()->assertJsonValidationErrors('reference');
        $this->postJson('/pos/checkout', $this->payload($product, ['payment_method' => 'Online', 'reference' => 'REF-1']))->assertUnprocessable();
        $this->postJson('/pos/checkout', $this->payload($product, ['payment_method' => 'Online', 'reference' => 'REF-1', 'amount_tendered' => 200.50]))->assertOk();
    }

    public function test_existing_orders_that_already_deducted_stock_can_complete_or_cancel(): void
    {
        $product = $this->product(['stock' => 6]);
        $prior = [
            'type' => 'Pickup', 'customer_name' => 'Buyer', 'payment_method' => 'Cash',
            'staff_id' => $this->staff->id, 'staff_name' => $this->staff->name,
            'subtotal' => 200.50, 'total_amount' => 200.50, 'placed_at' => now(),
        ];
        $paid = Order::create($prior + ['number' => 'LEGACY-PAID', 'request_key' => (string) Str::uuid(), 'status' => 'Ready',
            'payment_status' => 'Paid', 'paid_amount' => 200.50]);
        $unpaid = Order::create($prior + ['number' => 'LEGACY-UNPAID', 'request_key' => (string) Str::uuid(), 'status' => 'Pending',
            'payment_status' => 'Unpaid', 'paid_amount' => 0]);

        foreach ([$paid, $unpaid] as $order) {
            $order->items()->create(['product_id' => $product->id, 'name' => $product->name,
                'quantity' => 2, 'unit_price' => 100.25, 'total_amount' => 200.50]);
        }

        $this->patch(route('staff.orders.status', $paid), ['status' => 'Completed', 'version' => 1])->assertSessionHasNoErrors();
        $this->assertSame(6, $product->fresh()->stock);
        $this->patch(route('staff.orders.status', $unpaid), ['status' => 'Cancelled', 'version' => 1])->assertSessionHasNoErrors();
        $this->assertSame(8, $product->fresh()->stock);
    }

    public function test_admin_can_update_or_sell_on_hand_stock_before_ready_but_cannot_delete_open_order_items(): void
    {
        $product = $this->product(['stock_unit' => 'bag', 'stock' => 2]);
        $this->postJson('/pos/checkout', $this->payload($product))->assertOk();
        $admin = Admin::create(['name' => 'Admin', 'username' => 'admin', 'email' => 'admin@example.test',
            'password' => 'password123', 'is_active' => true]);
        $this->actingAs($admin, 'admin');
        $this->postJson(route('products.store'), ['id' => $product->id, 'name' => $product->name,
            'category' => $product->category, 'stock' => 1, 'stock_unit' => 'bag', 'price' => 100.25])
            ->assertRedirect(route('product.management'))->assertSessionHasNoErrors();
        $this->deleteJson(route('products.delete', $product))->assertUnprocessable()->assertJsonValidationErrors('delete');
        $this->post('/sales/store', ['product_id' => $product->id, 'qty' => 1, 'payment_status' => 'Paid'])->assertSessionHas('success');
        $this->assertSame(0, $product->fresh()->stock);
    }

    public function test_ready_fails_atomically_if_another_order_used_the_stock_and_can_be_retried_after_restock(): void
    {
        $otherProduct = $this->product(['name' => 'Steel', 'stock' => 2]);
        $product = $this->product(['stock' => 2]);
        $this->postJson('/pos/checkout', $this->payload($product))->assertOk();
        $first = Order::sole();
        $data = $this->payload($product);
        $data['items'][] = ['product_id' => $otherProduct->id, 'quantity' => 2];
        $this->postJson('/pos/checkout', $data)->assertOk();
        $second = Order::latest('id')->firstOrFail();
        foreach ([$first, $second] as $order) {
            $this->patch(route('staff.orders.status', $order), ['status' => 'Processing', 'version' => 1])
                ->assertSessionHasNoErrors();
        }
        $this->assertSame(2, $product->fresh()->availableStock());
        $this->patch(route('staff.orders.status', $first), ['status' => 'Ready', 'version' => 2])
            ->assertSessionHasNoErrors();
        $this->patchJson(route('staff.orders.status', $second), ['status' => 'Ready', 'version' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors('order')->assertSee('Cement has 0 in stock');
        $this->assertSame('Processing', $second->fresh()->status);
        $this->assertSame(2, $otherProduct->fresh()->stock);
        $this->assertSame(2, $otherProduct->fresh()->reserved_stock);
        $product->refresh()->update(['stock' => 2]);
        $this->patch(route('staff.orders.status', $second), ['status' => 'Ready', 'version' => 2])
            ->assertSessionHas('success', 'Order status updated.');
        $this->assertSame('Ready', $second->fresh()->status);
        $this->assertSame(0, $product->fresh()->stock);
        $this->assertSame(0, $otherProduct->fresh()->stock);
    }

    public function test_cancelling_an_unpaid_ready_order_restores_stock_once(): void
    {
        $product = $this->product(['stock' => 2]);
        $this->postJson('/pos/checkout', $this->payload($product, ['customer_id' => $this->customer()->id,
            'payment_method' => 'Charge', 'amount_tendered' => 0]))->assertOk();
        $order = Order::sole();
        foreach (['Processing', 'Ready'] as $index => $status) {
            $this->patch(route('staff.orders.status', $order), ['status' => $status, 'version' => $index + 1])
                ->assertSessionHasNoErrors();
        }
        $this->assertSame(0, $product->fresh()->stock);
        $this->patch(route('staff.orders.status', $order), ['status' => 'Cancelled', 'version' => 3])
            ->assertSessionHasNoErrors();
        $this->patchJson(route('staff.orders.status', $order), ['status' => 'Cancelled', 'version' => 4])
            ->assertUnprocessable();
        $this->assertSame(2, $product->fresh()->stock);
        $this->assertSame(0, $product->fresh()->reserved_stock);
    }

    public function test_customer_contact_creation_update_and_escaping(): void
    {
        $this->post('/staff/customers', ['name' => "Buyer O'Neil", 'phone' => '09170000000', 'backup_phone' => '09170000001', 'address' => 'Cavite'])->assertSessionHasNoErrors();
        $customer = Customer::firstOrFail();
        $this->assertNull($customer->username);
        $this->assertNull($customer->password);
        $this->get('/customers?customer='.$customer->id)->assertOk()->assertSee("Buyer O&#039;Neil", false);
        $this->put('/staff/customers/'.$customer->id, ['name' => 'Updated Buyer', 'email' => 'buyer@example.test', 'phone' => '09170000002', 'backup_phone' => '09170000003', 'address' => 'Manila', 'password' => 'injected', 'is_active' => false])->assertSessionHasNoErrors();
        $this->assertSame('Updated Buyer', $customer->fresh()->name);
        $this->assertNull($customer->fresh()->password);
        $this->assertTrue($customer->fresh()->is_active);
        $this->assertSame('09170000003', $customer->fresh()->backup_phone);
        $this->get('/customers?search=Manila')->assertOk()->assertSee('Updated Buyer');
    }

    public function test_customer_requires_valid_name_and_two_distinct_contact_numbers(): void
    {
        $this->postJson('/staff/customers', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'phone', 'backup_phone']);
        $valid = ['name' => 'José Dela Cruz', 'phone' => '09170000000', 'backup_phone' => '09170000001'];
        foreach ([['name' => '<script>alert(1)</script>'], ['name' => '  '], ['phone' => 'abc'], ['phone' => '123'], ['backup_phone' => '+63 917 000 0000']] as $invalid) {
            $this->postJson('/staff/customers', array_merge($valid, $invalid))->assertUnprocessable();
        }
        $this->assertDatabaseCount('customers', 0);
        $this->post('/staff/customers', $valid)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('customers', $valid);
        $this->get('/customers?search=09170000001')->assertOk()->assertSee('José Dela Cruz');
        $customer = Customer::firstOrFail();
        $this->putJson('/staff/customers/'.$customer->id, array_merge($valid, ['backup_phone' => '']))
            ->assertUnprocessable()->assertJsonValidationErrors('backup_phone');
        $this->assertSame('09170000001', $customer->fresh()->backup_phone);
    }

    public function test_staff_can_create_a_customer_login_with_an_sms_recovery_number(): void
    {
        $this->get('/customers')->assertOk()
            ->assertSeeInOrder(['Add Customer', 'Create Customer Account'])
            ->assertSee('action="'.route('staff.customers.accounts.store').'"', false)
            ->assertDontSee('In-store receipt number')
            ->assertDontSee('name="receipt_number"', false);

        $this->post(route('staff.customers.accounts.store'), [
            'full_name' => 'José Dela Cruz',
            'username' => 'customer.login',
            'contact_number' => '0917 123 4567',
            'password' => 'customer-password',
            'role' => 'Admin',
            'is_active' => false,
            'permissions' => [],
            'recovery_phone' => '+639181234567',
        ])->assertSessionHas('success')->assertSessionHasNoErrors();

        $customer = Customer::where('username', 'customer.login')->sole();
        $this->assertDatabaseCount('customers', 1);
        $this->assertSame('José Dela Cruz', $customer->name);
        $this->assertSame('0917 123 4567', $customer->phone);
        $this->assertSame('+639171234567', $customer->recovery_phone);
        $this->assertTrue($customer->is_active);
        $this->assertSame(array_keys(ModuleAccess::catalog('customer')), $customer->permissions);
        $this->assertTrue(Hash::check('customer-password', $customer->password));
        $this->assertDatabaseMissing('admins', ['username' => $customer->username]);
        $this->assertDatabaseMissing('users', ['username' => $customer->username]);

        $this->put(route('staff.customers.update', $customer), [
            'name' => $customer->name, 'phone' => '09181234567', 'backup_phone' => '09191234567',
            'recovery_phone' => '+639181234567',
        ])->assertSessionHasNoErrors();
        $this->assertSame('+639171234567', $customer->fresh()->recovery_phone);

        auth('staff')->logout();
        Auth::forgetGuards();
        $this->postLogin('/login/customer/process', ['username' => $customer->username, 'password' => 'customer-password'])
            ->assertRedirect('/customer/dashboard');
        $this->assertAuthenticatedAs($customer, 'customer');
    }

    public function test_customer_account_creation_requires_valid_fields_and_rejects_taken_usernames(): void
    {
        $route = route('staff.customers.accounts.store');
        $this->from('/customers')->post($route, ['password' => 'too-short-but-redacted'])
            ->assertRedirect(route('customers').'#customerAccountForm')
            ->assertSessionHasErrorsIn('customerAccount', ['full_name', 'username', 'contact_number'])
            ->assertSessionMissing('_old_input.password');

        $valid = [
            'full_name' => 'Customer Account', 'username' => 'customer.login',
            'contact_number' => '09171234567', 'password' => 'customer-password',
        ];
        foreach ([
            'contact_number' => '555',
            'username' => $this->staff->username,
            'password' => 'short',
        ] as $field => $invalid) {
            $this->post($route, array_replace($valid, [$field => $invalid]))
                ->assertSessionHasErrorsIn('customerAccount', $field);
        }
        $this->assertDatabaseCount('customers', 0);

        $this->post($route, $valid)->assertSessionHasNoErrors();
        $this->post($route, $valid)->assertSessionHasErrorsIn('customerAccount', 'username');
        $this->assertDatabaseCount('customers', 1);
    }

    public function test_creating_a_customer_login_preserves_existing_pos_purchase_links(): void
    {
        $purchase = $this->postJson('/pos/checkout', $this->payload($this->product(), [
            'customer_name' => 'Existing Buyer', 'customer_phone' => '09171234567',
        ]))->assertOk()->json('number');
        $contact = Customer::sole();

        $this->post(route('staff.customers.accounts.store'), [
            'full_name' => $contact->name, 'username' => 'existing.buyer',
            'contact_number' => $contact->phone, 'password' => 'customer-password',
        ])->assertSessionHasNoErrors();

        $this->assertNull($contact->fresh()->username);
        $this->assertSame($contact->id, Order::where('number', $purchase)->sole()->customer_id);
        $this->assertDatabaseHas('customers', ['username' => 'existing.buyer']);
        $this->assertDatabaseCount('customers', 2);
    }

    public function test_dashboard_counts_pending_deliveries_and_paginates_recent_orders(): void
    {
        $product = $this->product(['stock' => 100]);
        for ($index = 0; $index < 7; $index++) {
            $this->postJson('/pos/checkout', $this->payload($product))->assertOk();
        }
        $orders = Order::latest('id')->get();
        foreach (['Pending', 'Processing', 'Ready', 'Out for Delivery', 'Completed', 'Cancelled', 'Held'] as $index => $status) {
            $orders[$index]->update(['type' => 'Delivery', 'status' => $status]);
        }
        $this->get('/dashboardstaff')->assertOk()->assertDontSee('New Sale')
            ->assertViewHas('metrics', fn ($metrics) => $metrics['Pending Deliveries'] === 4 && !isset($metrics['Items Sold Today']))
            ->assertViewHas('recentOrders', fn ($orders) => $orders->total() === 7 && $orders->count() === 5);
        $this->get('/dashboardstaff?recent_orders_page=2')->assertOk()
            ->assertViewHas('recentOrders', fn ($orders) => $orders->currentPage() === 2 && $orders->count() === 2)
            ->assertSee('aria-current="page"', false);
        $this->get('/dashboardstaff?recent_orders_page=999')->assertOk();
    }

    public function test_dashboard_alerts_follow_stock_changes_and_preserve_dashboard_pagination(): void
    {
        $outOfStock = $this->product(['name' => 'Empty Cement', 'stock' => 0]);
        foreach (range(1, 5) as $index) {
            $this->product(['name' => "Low Stock Item {$index}", 'stock' => 3, 'reorder_threshold' => 3]);
        }
        $inStock = $this->product(['name' => 'Initially In Stock', 'stock' => 7, 'reorder_threshold' => 3]);
        $query = ['recent_orders_page' => 2, 'stock_alerts_page' => 2];
        $url = route('staff.dashboard.inventory-alerts', $query);
        $pageOne = route('dashboardstaff', [...$query, 'stock_alerts_page' => 1]).'#inventory-alerts';

        $response = $this->getJson($url)->assertOk()->assertJsonPath('page', 2);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $html = $response->json('html');
        $this->assertStringContainsString('Low Stock Item 5', $html);
        $this->assertStringContainsString('href="'.e($pageOne).'"', $html);
        $this->assertStringNotContainsString('Empty Cement', $html);

        $outOfStock->update(['stock' => 40]);
        $this->getJson($url)->assertOk()->assertJsonPath('page', 1)->assertJsonPath('html', fn ($html) =>
            str_contains($html, '5 items') && ! str_contains($html, 'Empty Cement'));

        $inStock->update(['stock' => 0]);
        $this->getJson(route('staff.dashboard.inventory-alerts'))->assertOk()->assertJsonPath('html', fn ($html) =>
            str_contains($html, '6 items') && str_contains($html, 'Initially In Stock') && str_contains($html, 'Out of stock'));
    }

    public function test_dashboard_top_sellers_omit_trailing_zeros_and_keep_fractional_quantities(): void
    {
        foreach (['Hollow Block' => 145, 'Sand' => 10.250] as $name => $quantity) {
            Sale::create(['receipt_no' => (string) Str::uuid(), 'staff_name' => 'Test Cashier',
                'item_name' => $name, 'qty' => $quantity, 'total_amount' => 100, 'status' => 'Completed']);
        }

        $this->get(route('dashboardstaff'))->assertOk()->assertSeeTextInOrder(['Hollow Block', '145 sold', 'Sand', '10.25 sold'])
            ->assertDontSeeText('145.000 sold')->assertDontSeeText('10.250 sold');
    }

    public function test_legacy_sales_are_grouped_and_inventory_filters_use_actual_stock(): void
    {
        foreach ([['qty' => 3, 'total_amount' => 100], ['qty' => 2, 'total_amount' => 200]] as $line) {
            Sale::create(array_merge(['receipt_no' => 'OLD-1', 'staff_name' => 'Admin', 'item_name' => 'Old Product', 'status' => 'Completed', 'payment_status' => 'Paid', 'paid_amount' => $line['total_amount']], $line));
        }
        $this->get('/transactions')->assertOk()->assertViewHas('receipts', fn ($receipts) => $receipts->total() === 1 && $receipts->first()->total == 300);
        $this->get('/staff/receipt?receipt=OLD-1')->assertOk()->assertSee('300.00');
        $this->get('/dashboardstaff')->assertViewHas('metrics', fn ($metrics) => $metrics['Transactions Today'] == 1 && !array_key_exists('Items Sold Today', $metrics));
        $this->product(['name' => 'Low Cement', 'stock' => 3]);
        $this->product(['name' => 'Abundant Steel', 'stock' => 20]);
        $this->get('/staff/inventory?stock=low')->assertOk()->assertSee('Low Cement')->assertDontSee('Abundant Steel');
    }

    public function test_staff_write_endpoints_reject_an_admin_session(): void
    {
        auth('staff')->logout();
        $admin = Admin::create(['name' => 'Admin', 'username' => 'admin', 'email' => 'admin@example.test', 'password' => 'password123', 'is_active' => true]);
        $this->actingAs($admin, 'admin');
        $this->postJson('/pos/checkout', [])->assertUnauthorized();
        $this->postJson('/staff/customers', ['name' => 'Invalid'])->assertUnauthorized();
        $this->postJson(route('staff.customers.accounts.store'), [])->assertUnauthorized();
        $this->getJson('/staff/catalog')->assertUnauthorized();
    }

    public function test_admin_payment_syncs_to_staff_order_and_linked_sales_cannot_be_deleted(): void
    {
        $product = $this->product();
        $this->postJson('/pos/checkout', $this->payload($product, ['customer_id' => $this->customer()->id,
            'payment_method' => 'Charge', 'amount_tendered' => 0]))->assertOk();
        $sale = Sale::firstOrFail();
        $admin = Admin::create(['name' => 'Admin', 'username' => 'admin', 'email' => 'admin@example.test', 'password' => 'password123', 'is_active' => true]);
        $this->actingAs($admin, 'admin');
        $this->post('/sales/'.$sale->id.'/paid')->assertSessionHasNoErrors();
        $this->assertSame('Paid', Order::first()->payment_status);
        $this->assertEquals('200.50', Order::first()->paid_amount);
        $this->assertDatabaseCount('order_payments', 1);
        $this->delete('/sales/'.$sale->id)->assertSessionHas('error');
        $this->assertDatabaseCount('sales', 1);
    }

    public function test_price_changes_after_catalog_load_require_review_before_checkout(): void
    {
        $product = $this->product();
        $data = $this->payload($product);
        $data['items'][0]['expected_price'] = 100.25;
        $product->update(['price' => 120]);
        $this->postJson('/pos/checkout', $data)->assertUnprocessable()->assertJsonValidationErrors('order');
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(10, $product->fresh()->stock);
        $data['items'][0]['expected_price'] = 120;
        $this->postJson('/pos/checkout', $data)->assertOk();
        $this->assertEquals('240.00', Order::first()->total_amount);
    }
}
