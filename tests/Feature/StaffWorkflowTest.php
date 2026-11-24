<?php

namespace Tests\Feature;

use App\Models\Admin;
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

    public function test_checkout_uses_database_prices_quantities_cashier_and_updates_every_screen(): void
    {
        $product = $this->product();
        $data = $this->payload($product);
        $data['items'][0]['price'] = '0.01';
        $data['total_amount'] = '0.01';
        $this->postJson('/pos/checkout', $data)->assertOk()->assertJsonStructure(['redirect', 'number']);
        $order = Order::firstOrFail();
        $this->assertEquals('200.50', $order->total_amount);
        $this->assertEquals('200.50', $order->paid_amount);
        $this->assertSame('Test Cashier', $order->staff_name);
        $this->assertSame(8, $product->fresh()->stock);
        $this->assertDatabaseHas('sales', ['order_id' => $order->id, 'qty' => 2, 'total_amount' => 200.50, 'paid_amount' => 200.50]);
        $this->assertDatabaseHas('order_payments', ['order_id' => $order->id, 'amount' => 200.50, 'tendered' => 1000]);
        $this->get('/dashboardstaff')->assertOk()->assertViewHas('metrics', fn ($metrics) => !array_key_exists('Items Sold Today', $metrics) && $metrics['Transactions Today'] == 1);
        $this->get('/transactions')->assertOk()->assertSee($order->number)->assertSee('200.50');
        $this->get('/staff/orders/'.$order->id)->assertOk()->assertSee('Cement')->assertSee('799.50');
        $this->get('/staff/inventory')->assertOk()->assertSee('Cement');
        $this->getJson('/staff/catalog')->assertOk()->assertJsonFragment(['stock' => 8]);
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
        $product = $this->product();
        $data = $this->payload($product);
        $first = $this->postJson('/pos/checkout', $data)->assertOk()->json('number');
        $this->postJson('/pos/checkout', $data)->assertOk()->assertJsonPath('number', $first);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_payments', 1);
        $this->assertSame(8, $product->fresh()->stock);
        $second = $this->postJson('/pos/checkout', $this->payload($product))->assertOk()->json('number');
        $this->assertNotSame($first, $second);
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
        $this->assertDatabaseCount('sales', 0);
        $this->get('/pos?order='.$order->id)->assertOk()->assertSee($order->number);
        $product->update(['price' => '125.00']);
        $this->postJson('/pos/checkout', $this->payload($product, ['order_id' => $order->id, 'version' => 1]))->assertOk();
        $this->assertEquals('250.00', $order->fresh()->total_amount);
        $this->assertSame(8, $product->fresh()->stock);
        $this->assertDatabaseCount('orders', 1);
        $this->postJson('/pos/checkout', $this->payload($product, ['order_id' => $order->id, 'version' => 1]))->assertUnprocessable();
        $this->postJson('/pos/checkout', $this->payload($product, ['action' => 'quote']))->assertOk();
        $this->assertDatabaseHas('orders', ['status' => 'Quotation', 'paid_amount' => 0]);
        $this->assertSame(8, $product->fresh()->stock);
    }

    public function test_discounts_delivery_partial_payment_and_followup_payment_reconcile(): void
    {
        $product = $this->product(['price' => 100]);
        $second = $this->product(['name' => 'Steel', 'price' => 50]);
        $customer = $this->customer();
        $data = $this->payload($product, ['type' => 'Delivery', 'customer_id' => $customer->id, 'address' => 'Silang, Cavite', 'delivery_fee' => 30, 'amount_tendered' => 100,
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'discount_percent' => 10], ['product_id' => $second->id, 'quantity' => 1]]]);
        $this->postJson('/pos/checkout', $data)->assertOk();
        $order = Order::firstOrFail();
        $this->assertEquals('30.00', $order->delivery_fee);
        $this->assertEquals('260.00', $order->total_amount);
        $this->assertEquals('20.00', $order->discount_amount);
        $this->assertSame('Partial', $order->payment_status);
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

    public function test_unpaid_cancellation_restores_stock_once_and_removes_revenue(): void
    {
        $product = $this->product(['stock' => 2]);
        $this->postJson('/pos/checkout', $this->payload($product, ['type' => 'Pickup', 'customer_id' => $this->customer()->id, 'payment_method' => 'Charge', 'amount_tendered' => 0]))->assertOk();
        $order = Order::firstOrFail();
        $this->assertSame('Out of Stock', $product->fresh()->status);
        $this->patch(route('staff.orders.status', $order), ['status' => 'Cancelled', 'version' => 1])->assertSessionHasNoErrors();
        $this->assertSame(2, $product->fresh()->stock);
        $this->assertSame('Low Stock', $product->fresh()->status);
        $this->assertDatabaseCount('sales', 0);
        $this->patchJson(route('staff.orders.status', $order), ['status' => 'Cancelled', 'version' => 2])->assertUnprocessable();
        $this->assertSame(2, $product->fresh()->stock);
    }

    public function test_paid_order_cannot_be_cancelled_and_fulfillment_follows_valid_transitions(): void
    {
        $product = $this->product();
        $this->postJson('/pos/checkout', $this->payload($product, ['type' => 'Delivery', 'customer_id' => $this->customer()->id, 'address' => 'Silang, Cavite', 'delivery_fee' => 0]))->assertOk();
        $order = Order::firstOrFail();
        $this->patchJson(route('staff.orders.status', $order), ['status' => 'Cancelled', 'version' => 1])->assertUnprocessable();
        $this->patchJson(route('staff.orders.status', $order), ['status' => 'Completed', 'version' => 1])->assertUnprocessable();
        foreach (['Processing', 'Ready', 'Out for Delivery', 'Completed'] as $index => $status) {
            $this->patch(route('staff.orders.status', $order), ['status' => $status, 'version' => $index + 1])->assertSessionHasNoErrors();
        }
        $this->assertNotNull($order->fresh()->completed_at);
        $this->assertDatabaseHas('sales', ['order_id' => $order->id, 'status' => 'Completed']);
        $this->assertSame(8, $product->fresh()->stock);
    }

    public function test_delivery_charge_partial_and_electronic_payments_validate_required_details(): void
    {
        $product = $this->product();
        foreach ([['type' => 'Delivery'], ['payment_method' => 'Charge', 'amount_tendered' => 0], ['amount_tendered' => 1]] as $overrides) {
            $this->postJson('/pos/checkout', $this->payload($product, $overrides))->assertUnprocessable();
        }
        $this->postJson('/pos/checkout', $this->payload($product, ['payment_method' => 'Online']))->assertUnprocessable()->assertJsonValidationErrors('reference');
        $this->postJson('/pos/checkout', $this->payload($product, ['payment_method' => 'Online', 'reference' => 'REF-1']))->assertUnprocessable();
        $this->postJson('/pos/checkout', $this->payload($product, ['payment_method' => 'Online', 'reference' => 'REF-1', 'amount_tendered' => 200.50]))->assertOk();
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
            ->assertSee('action="'.route('staff.customers.accounts.store').'"', false);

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
