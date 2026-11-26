<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Consumable;
use App\Models\Customer;
use App\Models\CustomerCart;
use App\Models\Order;
use App\Models\Product;
use App\Models\Staff;
use App\Services\CustomerOrderService;
use App\Services\StaffOrderService;
use Database\Seeders\CommonNailsSeeder;
use Illuminate\Support\Str;
use Tests\AuthenticationTestCase;

class CustomerWorkflowTest extends AuthenticationTestCase
{
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->customer = Customer::create(['name' => 'Customer One', 'username' => 'buyer',
            'email' => 'buyer@example.test', 'password' => 'password123', 'phone' => '09171234567',
            'address' => 'Silang, Cavite', 'is_active' => true]);
        $this->actingAs($this->customer, 'customer');
    }

    private function product(array $attributes = []): Product
    {
        return Product::create(array_merge(['name' => 'Cement', 'category' => 'Building Materials',
            'price' => '100.25', 'stock' => 10, 'stock_unit' => 'bag', 'status' => 'Available'], $attributes));
    }

    private function consumable(array $attributes = []): Consumable
    {
        return Consumable::create(array_merge([
            'name' => 'Sand', 'category' => 'Consumables', 'unit' => 'ft3',
            'stock' => 250, 'price' => 150, 'is_active' => true,
        ], $attributes));
    }

    private function saveCart(Product $product, int $quantity = 2): array
    {
        $cart = app(CustomerOrderService::class)->cart($this->customer);

        return $this->putJson('/customer/order/cart', ['version' => $cart->version,
            'items' => [['product_id' => $product->id, 'quantity' => $quantity]]])->assertOk()->json();
    }

    private function checkoutData(array $cart, array $overrides = []): array
    {
        return array_merge(['request_key' => $cart['checkout_key'], 'version' => $cart['version'],
            'fulfillment' => 'pickup', 'payment_method' => 'Cash', 'name' => 'Customer One', 'phone' => '09171234567',
            'date' => today()->addDay()->toDateString(), 'time' => '08:15',
            'items' => array_map(fn ($item) => [
                'item_type' => $item['item_type'], 'item_id' => $item['id'],
                'sale_unit' => $item['sale_unit'] ?? 'unit', 'quantity' => $item['quantity'],
                'expected_price' => $item['price'],
            ], $cart['items'])], $overrides);
    }

    public function test_catalog_uses_database_products_and_cart_survives_navigation(): void
    {
        $product = $this->product(['name' => 'Builder\'s <script>alert(1)</script> Cement']);
        $this->get('/customer/order')->assertOk()->assertViewHas('products', fn ($products) => $products[0]['variants'][0]['id'] === $product->id && $products[0]['variants'][0]['unit'] === 'bag')
            ->assertDontSee('<script>alert(1)</script>', false);
        $cart = $this->saveCart($product);
        foreach (['order', 'cart', 'checkout'] as $page) {
            $this->get('/customer/'.$page.'?cart=untrusted')->assertOk()
                ->assertViewHas('customerCart', fn ($saved) => json_encode($saved) === json_encode($cart));
        }
        $this->assertDatabaseCount('customer_carts', 1);
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_customer_catalog_groups_sizes_and_keeps_different_brands_or_categories_separate(): void
    {
        $this->product(['name' => 'Steel Bar 10mm', 'category' => 'Hardware', 'price' => 100, 'stock' => 8]);
        $this->product(['name' => 'Steel Bar 12 mm', 'category' => 'Hardware', 'price' => 120, 'stock' => 5]);
        $this->product(['name' => 'Hollow Block #4', 'category' => 'Building Materials', 'price' => 30]);
        $this->product(['name' => 'Hollow Block #6', 'category' => 'Construction Materials', 'price' => 40]);
        $this->product(['name' => 'Boysen 1L', 'category' => 'Paint']);
        $this->product(['name' => 'Boysen 4L', 'category' => 'Paint']);
        $this->product(['name' => 'Steel Bar 14mm', 'category' => 'Hardware', 'brand' => 'Other brand']);
        $this->product(['name' => 'Boysen 8L', 'category' => 'Sealants']);

        $catalog = $this->get('/customer/order')->assertOk()->viewData('products');
        $steelBars = collect($catalog)->firstWhere('name', 'Steel Bar');
        $blocks = collect($catalog)->firstWhere('name', 'Hollow Block');

        $this->assertCount(2, $steelBars['variants']);
        $this->assertSame(['10mm', '12mm'], array_column($steelBars['variants'], 'variant_label'));
        $this->assertSame([100.0, 120.0], array_column($steelBars['variants'], 'price'));
        $this->assertSame([8, 5], array_column($steelBars['variants'], 'stock'));
        $this->assertCount(2, $blocks['variants']);
        $this->assertSame('Construction Materials', $blocks['category']);
        $this->assertSame(['#4', '#6'], array_column($blocks['variants'], 'variant_label'));
        $this->assertSame(['1L', '4L'], array_column($catalog->firstWhere('name', 'Boysen')['variants'], 'variant_label'));
        $this->assertNotNull($catalog->firstWhere('name', 'Steel Bar 14mm'));
        $this->assertNotNull($catalog->firstWhere('name', 'Boysen 8L'));
    }

    public function test_new_admin_products_automatically_join_the_customer_catalog_and_categories(): void
    {
        $first = $this->product(['name' => '1/2" PVC Pipe', 'category' => 'Pipes', 'brand' => 'Brand A']);
        $this->get(route('customer.order'))->assertOk()
            ->assertViewHas('products', fn ($catalog) => $catalog->first()['name'] === $first->name);

        $admin = Admin::create(['name' => 'Catalog Admin', 'username' => 'catalog.admin',
            'email' => 'catalog.admin@example.test', 'password' => 'password123',
            'is_active' => true, 'permissions' => ['products']]);
        $this->actingAs($admin, 'admin')->post(route('products.store'), [
            'name' => '3/4" PVC Pipe', 'category' => 'Plumbing', 'brand' => 'brand a',
            'stock_unit' => 'piece', 'stock' => 10, 'price' => 150,
        ])->assertSessionHasNoErrors()->assertRedirect(route('product.management'));
        $this->post(route('products.store'), [
            'name' => 'Safety Goggles', 'category' => 'Safety Equipment',
            'stock_unit' => 'piece', 'stock' => 7, 'price' => 95,
        ])->assertSessionHasNoErrors();

        $response = $this->actingAs($this->customer, 'customer')->get(route('customer.order'))
            ->assertOk()->assertSee('data-category="Plumbing"', false)
            ->assertSee('data-category="Safety Equipment"', false)->assertDontSee('data-category="Pipes"', false);
        $pipes = $response->viewData('products')->firstWhere('name', 'PVC Pipe');
        $this->assertSame(['1/2"', '3/4"'], array_column($pipes['variants'], 'variant_label'));
        $this->assertSame($first->id, $pipes['variants'][0]['id']);
        $this->assertSame('Pipes', $first->fresh()->category);
    }

    public function test_customer_catalog_groups_consumable_options_with_fractional_stock(): void
    {
        foreach (['Mix Additive 1L', 'Mix Additive 4L'] as $name) {
            Consumable::create(['name' => $name, 'category' => 'Additives', 'unit' => 'L',
                'stock' => 1.25, 'price' => 90, 'is_active' => true]);
        }
        $this->product(['name' => 'Mix Additive 10L', 'category' => 'Additives']);

        $catalog = $this->get(route('customer.order'))->assertOk()->viewData('products');
        $this->assertCount(2, $catalog);
        $options = $catalog->firstWhere('name', 'Mix Additive')['variants'];
        $this->assertSame(['1L', '4L'], array_column($options, 'variant_label'));
        $this->assertSame([1.25, 1.25], array_column($options, 'stock'));
        $this->assertSame(['consumable', 'consumable'], array_column($options, 'item_type'));
    }

    public function test_customer_can_order_truckloads_at_the_configured_price_and_stock_conversion(): void
    {
        $sand = $this->consumable(['truck_load_price' => 8500, 'truck_load_quantity' => 100]);
        $catalog = app(CustomerOrderService::class)->catalog(collect(), collect([$sand]));
        $this->assertSame(8500.0, $catalog[0]['variants'][0]['truck_load_price']);
        $this->assertSame(100.0, $catalog[0]['variants'][0]['truck_load_quantity']);

        $cart = $this->putJson('/customer/cart', ['version' => 1, 'items' => [[
            'item_type' => 'consumable', 'item_id' => $sand->id, 'sale_unit' => 'truck_load', 'quantity' => 2,
        ]]])->assertOk()->json();
        $this->assertEquals(8500, $cart['items'][0]['price']);
        $this->assertSame('truck load', $cart['items'][0]['unit']);
        $this->assertEquals(2, $cart['items'][0]['stock']);

        $this->postJson('/customer/checkout', $this->checkoutData($cart))->assertOk()
            ->assertJsonPath('total', '17000.00');
        $order = Order::with('items')->firstOrFail();
        $this->assertSame('truck load', $order->items[0]->unit);
        $this->assertEquals(2, $order->items[0]->quantity);
        $this->assertEquals(200, $order->items[0]->stock_quantity);
        $this->assertSame(50.0, (float) $sand->fresh()->stock);

        $sand->update(['truck_load_quantity' => 50]);
        app(StaffOrderService::class)->changeStatus($order, 'Cancelled', 1);
        $this->assertSame(250.0, (float) $sand->fresh()->stock);
    }

    public function test_truckload_and_unit_lines_share_one_stock_limit(): void
    {
        $sand = $this->consumable(['truck_load_price' => 8500, 'truck_load_quantity' => 100]);
        $this->putJson('/customer/cart', ['version' => 1, 'items' => [
            ['item_type' => 'consumable', 'item_id' => $sand->id, 'sale_unit' => 'truck_load', 'quantity' => 1],
            ['item_type' => 'consumable', 'item_id' => $sand->id, 'sale_unit' => 'unit', 'quantity' => 151],
        ]])->assertUnprocessable();

        $cart = $this->putJson('/customer/cart', ['version' => 1, 'items' => [
            ['item_type' => 'consumable', 'item_id' => $sand->id, 'sale_unit' => 'truck_load', 'quantity' => 1],
            ['item_type' => 'consumable', 'item_id' => $sand->id, 'sale_unit' => 'unit', 'quantity' => 150],
        ]])->assertOk()->json();
        $this->assertCount(2, $cart['items']);
        $this->postJson('/customer/checkout', $this->checkoutData($cart))->assertOk()
            ->assertJsonPath('total', '31000.00');
        $this->assertSame(0.0, (float) $sand->fresh()->stock);
    }

    public function test_truckload_price_or_capacity_changes_require_a_cart_review(): void
    {
        $sand = $this->consumable(['truck_load_price' => 8500, 'truck_load_quantity' => 100]);
        $cart = $this->putJson('/customer/cart', ['version' => 1, 'items' => [[
            'item_type' => 'consumable', 'item_id' => $sand->id, 'sale_unit' => 'truck_load', 'quantity' => 1,
        ]]])->assertOk()->json();
        $data = $this->checkoutData($cart);
        $sand->update(['truck_load_price' => 9000]);
        $this->postJson('/customer/checkout', $data)->assertUnprocessable()->assertJsonValidationErrors('order');

        $cart = $this->putJson('/customer/cart', ['version' => $cart['version'], 'items' => [[
            'item_type' => 'consumable', 'item_id' => $sand->id, 'sale_unit' => 'truck_load', 'quantity' => 1,
        ]]])->assertOk()->json();
        $sand->update(['truck_load_quantity' => 90]);
        $this->postJson('/customer/checkout', $this->checkoutData($cart))
            ->assertUnprocessable()->assertJsonValidationErrors('order');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_customer_can_add_multiple_variants_with_separate_prices_and_stock(): void
    {
        $tenMillimeter = $this->product([
            'name' => 'Steel Bar 10mm', 'category' => 'Hardware',
            'price' => 100, 'stock' => 8,
        ]);
        $twelveMillimeter = $this->product([
            'name' => 'Steel Bar 12mm', 'category' => 'Hardware',
            'price' => 120, 'stock' => 5,
        ]);
        $cart = $this->putJson('/customer/cart', [
            'version' => 1,
            'items' => [
                ['product_id' => $tenMillimeter->id, 'quantity' => 2],
                ['product_id' => $twelveMillimeter->id, 'quantity' => 1],
            ],
        ])->assertOk()->json();

        $this->postJson('/customer/checkout', $this->checkoutData($cart))->assertOk();

        $order = Order::with('items')->firstOrFail();
        $this->assertSame(
            ['Steel Bar 10mm', 'Steel Bar 12mm'],
            $order->items->pluck('name')->all()
        );
        $this->assertSame(
            ['200.00', '120.00'],
            $order->items->map(fn ($item) => number_format($item->total_amount, 2))->all()
        );
        $this->assertSame(6, $tenMillimeter->fresh()->stock);
        $this->assertSame(4, $twelveMillimeter->fresh()->stock);
    }

    public function test_common_nails_sell_by_the_kilo_and_keep_open_boxes_in_the_inventory_count(): void
    {
        $this->seed(CommonNailsSeeder::class);
        $nails = Product::where('name', 'Common Nails 1 1/2"')->firstOrFail();
        $this->assertSame('0 boxes (0 kg)', $nails->boxStockLabel());

        $admin = Admin::create([
            'name' => 'Inventory Admin', 'username' => 'inventory.admin', 'email' => 'inventory.admin@example.test',
            'password' => 'password123', 'is_active' => true,
        ]);
        $this->actingAs($admin, 'admin')->post(route('products.store'), [
            'id' => $nails->id, 'name' => $nails->name, 'category' => 'Hardware',
            'stock_boxes' => 20, 'original_stock_boxes' => 0, 'stock_unit' => 'kg', 'price' => 120,
        ])->assertRedirect(route('product.management'))->assertSessionHasNoErrors();
        $this->seed(CommonNailsSeeder::class);
        $this->assertDatabaseCount('products', 6);
        $this->assertSame('20 boxes (500 kg)', $nails->fresh()->boxStockLabel());

        $catalog = $this->actingAs($this->customer, 'customer')->get(route('customer.order'))
            ->assertOk()->viewData('products');
        $variants = $catalog->firstWhere('name', 'Common Nails')['variants'];
        $this->assertEqualsCanonicalizing(['1"', '1 1/2"', '2"', '2 1/2"', '3"', '4"'], array_column($variants, 'variant_label'));
        $this->assertCount(6, array_unique(array_column($variants, 'image_url')));
        foreach ($variants as $variant) {
            $this->assertSame('kg', $variant['unit']);
            $this->assertSame(120.0, $variant['price']);
            $this->assertFileExists(public_path(ltrim(parse_url($variant['image_url'], PHP_URL_PATH), '/')));
        }

        $cart = $this->saveCart($nails, 1);
        $this->postJson(route('customer.checkout.store'), $this->checkoutData($cart))->assertOk();
        $this->assertSame('20 boxes (499 kg)', $nails->fresh()->boxStockLabel());
        $this->assertDatabaseHas('order_items', [
            'product_id' => $nails->id, 'quantity' => 1, 'unit' => 'kg', 'total_amount' => 120,
        ]);
        $this->actingAs($admin, 'admin')->get(route('inventory.management'))
            ->assertOk()->assertSee('20 boxes (499 kg)');

        $staff = Staff::create([
            'name' => 'Test Cashier', 'username' => 'nails.cashier', 'password' => 'password123',
            'role' => 'Staff', 'is_active' => true,
        ]);
        $this->actingAs($staff, 'staff')->postJson(route('pos.checkout'), [
            'request_key' => (string) Str::uuid(), 'action' => 'checkout', 'type' => 'Pickup',
            'payment_method' => 'Cash', 'amount_tendered' => '3000.00',
            'items' => [['product_id' => $nails->id, 'quantity' => 24, 'discount_percent' => 0]],
        ])->assertOk();

        $this->get(route('staff.inventory'))->assertOk()->assertSee('19 boxes (475 kg)');
        $this->assertDatabaseHas('order_items', [
            'product_id' => $nails->id, 'quantity' => 24, 'unit' => 'kg', 'total_amount' => 2880,
        ]);
    }

    public function test_cart_updates_removals_and_stale_windows_are_handled(): void
    {
        $product = $this->product();
        $cart = $this->saveCart($product);
        $new = $this->putJson('/customer/cart', ['version' => $cart['version'],
            'items' => [['product_id' => $product->id, 'quantity' => 3]]])->assertOk()->json();
        $this->putJson('/customer/cart', ['version' => $cart['version'], 'items' => []])->assertConflict();
        $this->assertSame(3, CustomerCart::first()->items[0]['quantity']);
        $this->putJson('/customer/cart', ['version' => $new['version'], 'items' => []])->assertOk()->assertJsonPath('items', []);
    }

    public function test_cart_is_scoped_to_signed_in_customer_and_ignores_client_prices(): void
    {
        $product = $this->product();
        $cart = $this->saveCart($product);
        $other = Customer::create(['name' => 'Other', 'is_active' => true]);
        $this->actingAs($other, 'customer')->get('/customer/cart')->assertOk()
            ->assertViewHas('customerCart', fn ($snapshot) => $snapshot['items'] === []);
        $this->putJson('/customer/cart', ['version' => 1, 'customer_id' => $this->customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'price' => 0.01]]])
            ->assertOk()->assertJsonPath('items.0.price', 100.25);
        $this->assertSame($cart['items'][0]['quantity'], CustomerCart::where('customer_id', $this->customer->id)->first()->items[0]['quantity']);
    }

    public function test_unavailable_items_can_be_removed_one_at_a_time(): void
    {
        $first = $this->product();
        $second = $this->product(['name' => 'Steel']);
        $cart = $this->putJson('/customer/cart', ['version' => 1, 'items' => [
            ['product_id' => $first->id, 'quantity' => 2], ['product_id' => $second->id, 'quantity' => 2],
        ]])->assertOk()->json();
        $first->update(['stock' => 0]);
        $second->delete();
        $cart = $this->putJson('/customer/cart', ['version' => $cart['version'], 'items' => [
            ['product_id' => $second->id, 'quantity' => 2],
        ]])->assertOk()->assertJsonPath('items.0.stock', 0)->json();
        $this->putJson('/customer/cart', ['version' => $cart['version'], 'items' => []])
            ->assertOk()->assertJsonPath('items', []);
    }

    public function test_pickup_checkout_creates_real_unpaid_order_and_clears_cart_once(): void
    {
        $product = $this->product();
        $data = $this->checkoutData($this->saveCart($product), ['total_amount' => 0.01,
            'delivery_fee' => 900, 'customer_id' => 999, 'payment_status' => 'Paid']);
        $first = $this->postJson('/customer/checkout', $data)->assertOk()->json();
        $this->postJson('/customer/checkout', $data)->assertOk()->assertJsonPath('number', $first['number']);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_payments', 0);
        $order = Order::firstOrFail();
        $this->assertSame($this->customer->id, $order->customer_id);
        $this->assertSame('Pending', $order->status);
        $this->assertSame('Cash', $order->payment_method);
        $this->assertSame('Unpaid', $order->payment_status);
        $this->assertEquals('200.50', $order->total_amount);
        $this->assertEquals('0.00', $order->paid_amount);
        $this->assertSame($data['date'].' 08:15', $order->scheduled_at->format('Y-m-d H:i'));
        $this->assertSame(8, $product->fresh()->stock);
        $this->assertSame([], CustomerCart::first()->items);
        $this->assertDatabaseHas('sales', ['order_id' => $order->id, 'qty' => 2, 'total_amount' => 200.50, 'paid_amount' => 0]);
        $staff = Staff::create(['name' => 'Cashier', 'username' => 'cashier', 'password' => 'password123', 'role' => 'Staff', 'is_active' => true]);
        $this->actingAs($staff, 'staff')->get('/orders')->assertOk()->assertSee($order->number);
        $this->get('/staff/orders/'.$order->id)->assertOk()->assertSee($data['date']);
        $this->post('/staff/orders/'.$order->id.'/payments', ['request_key' => (string) Str::uuid(),
            'method' => 'Cash', 'amount' => '200.50'])->assertSessionHasNoErrors();
        $this->assertSame('Paid', $order->fresh()->payment_status);
        $this->assertDatabaseHas('sales', ['order_id' => $order->id, 'paid_amount' => 200.50]);
    }

    public function test_delivery_fee_and_address_are_saved_and_cancellation_restores_stock(): void
    {
        $product = $this->product();
        $this->get(route('customer.checkout'))->assertOk()->assertSee('id="address"', false)
            ->assertSee('id="deliveryLandmarks"', false)->assertDontSee('<iframe', false);
        $data = $this->checkoutData($this->saveCart($product), ['fulfillment' => 'delivery', 'address' => 'Delivery address',
            'delivery_landmark' => 'Blue gate', 'delivery_fee' => 0]);
        $this->postJson('/customer/checkout', $data)->assertOk();
        $order = Order::firstOrFail();
        $this->assertEquals('250.50', $order->total_amount);
        $this->assertEquals('50.00', $order->delivery_fee);
        $this->assertSame('Delivery address', $order->address);
        $this->assertSame('Blue gate', $order->delivery_landmark);
        app(StaffOrderService::class)->changeStatus($order, 'Cancelled', 1);
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_customer_must_select_a_supported_payment_method_and_staff_can_see_it(): void
    {
        $product = $this->product();
        $checkout = $this->get(route('customer.checkout'))->assertOk();
        foreach (Order::PAYMENT_METHODS as $method) {
            $checkout->assertSee('<option value="'.$method.'">'.$method.'</option>', false);
        }

        $cart = $this->saveCart($product);
        foreach ([null, 'Charge', 'Credit Card'] as $invalid) {
            $this->postJson('/customer/checkout', $this->checkoutData($cart, ['payment_method' => $invalid]))
                ->assertUnprocessable()->assertJsonValidationErrors('payment_method');
        }
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(10, $product->fresh()->stock);

        foreach (['Online', 'Cheque'] as $method) {
            $this->postJson('/customer/checkout', $this->checkoutData($cart, ['payment_method' => $method]))->assertOk();
            $this->assertDatabaseHas('orders', ['payment_method' => $method, 'payment_status' => 'Unpaid', 'paid_amount' => 0]);
            $cart = $this->saveCart($product);
        }
        $this->assertDatabaseCount('order_payments', 0);

        $staff = Staff::create(['name' => 'Cashier', 'username' => 'checkout.cashier',
            'password' => 'password123', 'role' => 'Staff', 'is_active' => true]);
        $order = Order::where('payment_method', 'Cheque')->firstOrFail();
        $this->actingAs($staff, 'staff')->get(route('staff.orders.show', $order))->assertOk()
            ->assertSee('<dd>Cheque</dd>', false)->assertSee('<option selected>Cheque</option>', false);
    }

    public function test_stock_failure_rolls_back_all_items_and_preserves_cart(): void
    {
        $first = $this->product();
        $second = $this->product(['name' => 'Steel']);
        $cart = $this->putJson('/customer/order/cart', ['version' => 1, 'items' => [
            ['product_id' => $first->id, 'quantity' => 2], ['product_id' => $second->id, 'quantity' => 2],
        ]])->assertOk()->json();
        $second->update(['stock' => 1]);
        $this->postJson('/customer/checkout', $this->checkoutData($cart))->assertUnprocessable();
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(10, $first->fresh()->stock);
        $this->assertCount(2, CustomerCart::first()->items);
    }

    public function test_price_changes_require_review_before_order_can_be_placed(): void
    {
        $product = $this->product();
        $data = $this->checkoutData($this->saveCart($product));
        $product->update(['price' => 110]);
        $this->postJson('/customer/checkout', $data)->assertUnprocessable()->assertJsonValidationErrors('order');
        $this->assertDatabaseCount('orders', 0);
        $snapshot = $this->get('/customer/checkout')->assertOk()->viewData('customerCart');
        $this->postJson('/customer/checkout', $this->checkoutData($snapshot))->assertOk()->assertJsonPath('total', '220.00');
    }

    public function test_invalid_quantities_duplicates_and_unknown_products_are_rejected(): void
    {
        $product = $this->product();
        foreach ([0, -1, 1.5, 11] as $quantity) {
            $this->putJson('/customer/cart', ['version' => 1, 'items' => [
                ['product_id' => $product->id, 'quantity' => $quantity],
            ]])->assertUnprocessable();
        }
        $this->putJson('/customer/cart', ['version' => 1, 'items' => [
            ['product_id' => $product->id, 'quantity' => 1], ['product_id' => $product->id, 'quantity' => 1],
        ]])->assertUnprocessable();
        $this->putJson('/customer/cart', ['version' => 1, 'items' => [
            ['product_id' => 999999, 'quantity' => 1],
        ]])->assertUnprocessable();
        $this->assertDatabaseCount('customer_carts', 0);
    }

    public function test_checkout_validates_contact_delivery_address_and_schedule(): void
    {
        $data = $this->checkoutData($this->saveCart($this->product()));
        foreach ([['date' => today()->toDateString()], ['time' => '03:00'], ['time' => '09:03'],
            ['name' => ''], ['phone' => ''], ['fulfillment' => 'delivery'], ['fulfillment' => 'invalid']] as $invalid) {
            $this->postJson('/customer/checkout', array_merge($data, $invalid))->assertUnprocessable();
        }
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_checkout_rejects_stale_carts_deleted_products_and_empty_carts(): void
    {
        $product = $this->product();
        $cart = $this->saveCart($product);
        $data = $this->checkoutData($cart);
        $this->postJson('/customer/checkout', array_merge($data, ['request_key' => (string) Str::uuid()]))->assertConflict();
        $product->delete();
        $this->get('/customer/cart')->assertOk()->assertViewHas('customerCart', fn ($snapshot) => $snapshot['items'][0]['stock'] === 0);
        $this->postJson('/customer/checkout', $data)->assertUnprocessable();
        $empty = $this->putJson('/customer/cart', ['version' => $cart['version'], 'items' => []])->assertOk()->json();
        $this->postJson('/customer/checkout', array_merge($data, ['version' => $empty['version'],
            'request_key' => $empty['checkout_key']]))->assertUnprocessable();
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_customers_cannot_replay_another_customers_order(): void
    {
        $data = $this->checkoutData($this->saveCart($this->product()));
        $this->postJson('/customer/checkout', $data)->assertOk();
        $other = Customer::create(['name' => 'Other', 'is_active' => true]);
        $this->actingAs($other, 'customer')->postJson('/customer/checkout', $data)->assertForbidden();
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_customer_endpoints_require_customer_authentication(): void
    {
        auth('customer')->logout();
        $this->getJson('/customer/order')->assertUnauthorized();
        $this->putJson('/customer/cart', ['version' => 1, 'items' => []])->assertUnauthorized();
        $this->postJson('/customer/checkout', [])->assertUnauthorized();
    }
}
