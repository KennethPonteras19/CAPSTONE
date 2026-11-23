<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Staff;
use Illuminate\Support\Str;
use Tests\AuthenticationTestCase;

class StaffDeliveryTest extends AuthenticationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(Staff::create([
            'name' => 'Delivery Cashier', 'username' => 'delivery.cashier',
            'password' => 'password123', 'role' => 'Staff',
            'is_active' => true, 'permissions' => ['pos'],
        ]), 'staff');
    }

    public function test_checkout_requires_a_manual_address_and_fee_and_saves_landmarks(): void
    {
        $product = Product::create([
            'name' => 'Cement', 'category' => 'Building Materials',
            'stock' => 10, 'price' => 100, 'status' => 'Available',
        ]);
        $customer = Customer::create([
            'name' => 'Manual Zone Buyer', 'address' => 'Saved address', 'is_active' => true,
        ]);
        $payload = [
            'request_key' => (string) Str::uuid(), 'action' => 'checkout', 'type' => 'Delivery',
            'customer_id' => $customer->id, 'address' => 'Entered delivery address',
            'delivery_landmark' => 'Behind the market', 'delivery_fee' => 350,
            'payment_method' => 'Cash', 'amount_tendered' => 450,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ];

        $this->postJson(route('pos.checkout'), $payload)->assertOk();
        $order = Order::firstOrFail();
        $this->assertSame('Entered delivery address', $order->address);
        $this->assertSame('Behind the market', $order->delivery_landmark);
        $this->assertEquals(350, $order->delivery_fee);
        $this->assertEquals(450, $order->total_amount);

        $payload['request_key'] = (string) Str::uuid();
        $payload['address'] = null;
        $this->postJson(route('pos.checkout'), $payload)->assertUnprocessable()
            ->assertJsonValidationErrors('order');
        $this->assertDatabaseCount('orders', 1);

        $payload['request_key'] = (string) Str::uuid();
        $payload['address'] = 'Entered delivery address';
        unset($payload['delivery_fee']);
        $this->postJson(route('pos.checkout'), $payload)->assertUnprocessable()
            ->assertJsonValidationErrors('order');
        $this->assertDatabaseCount('orders', 1);

        $payload['request_key'] = (string) Str::uuid();
        $payload['delivery_fee'] = 350;
        $payload['delivery_landmark'] = str_repeat('x', 1001);
        $this->postJson(route('pos.checkout'), $payload)->assertUnprocessable()
            ->assertJsonValidationErrors('delivery_landmark');
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_manual_delivery_accepts_a_new_customer(): void
    {
        $product = Product::create([
            'name' => 'Cement', 'category' => 'Building Materials',
            'stock' => 10, 'price' => 100, 'status' => 'Available',
        ]);
        $payload = [
            'request_key' => (string) Str::uuid(), 'action' => 'checkout', 'type' => 'Delivery',
            'customer_name' => 'New Delivery Buyer', 'customer_phone' => '09171234567',
            'address' => 'Remote barangay, Cavite',
            'delivery_landmark' => 'Behind the market', 'delivery_fee' => 350,
            'payment_method' => 'Cash', 'amount_tendered' => 450,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ];

        $this->postJson(route('pos.checkout'), $payload)->assertOk();
        $order = Order::firstOrFail();
        $this->assertDatabaseHas('customers', [
            'id' => $order->customer_id,
            'name' => 'New Delivery Buyer',
            'phone' => '09171234567',
        ]);
        $this->assertSame('Behind the market', $order->delivery_landmark);
        $this->assertEquals(350, $order->delivery_fee);
    }
}
