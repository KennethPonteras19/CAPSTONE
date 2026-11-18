<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Staff;
use Illuminate\Support\Str;
use Tests\AuthenticationTestCase;

class StaffDeliveryZoneTest extends AuthenticationTestCase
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

    public function test_lookup_returns_configured_zone_fees_and_rejects_unverified_addresses(): void
    {
        foreach (config('delivery.zones') as $id => $zone) {
            $this->postJson(route('delivery-zone.lookup'), ['address' => $zone['name']])
                ->assertOk()->assertJsonPath('zone.zone_id', $id)
                ->assertJsonPath('zone.fee', $zone['fee']);
        }

        foreach (['Outside the service area', 'Silang, Imus', 'Indang-Mendez Road, Cavite'] as $address) {
            $this->postJson(route('delivery-zone.lookup'), compact('address'))
                ->assertUnprocessable()->assertJsonPath('success', false);
        }
        $this->postJson(route('delivery-zone.lookup'), [])->assertUnprocessable();
    }

    public function test_map_addresses_prefer_the_town_over_names_in_roads_or_landmarks(): void
    {
        $addresses = [
            'Indang–Mendez Road, Asis III, Panungyan II, Mendez, Cavite, 4121, Philippines' => 'mendez',
            'Indang-Mendez Road, Mendez-Nuñez, Cavite' => 'mendez',
            'Tagaytay–Mendez Road, Mendez, Cavite' => 'mendez',
            'Indang-Mendez Road, Indang, Cavite' => 'indang',
            'Silang Hardware, Unit 12, Imus, Cavite' => 'imus',
        ];

        foreach ($addresses as $address => $id) {
            $this->postJson(route('delivery-zone.lookup'), compact('address'))
                ->assertOk()->assertJsonPath('zone.zone_id', $id)
                ->assertJsonPath('zone.fee', config("delivery.zones.$id.fee"));
        }
    }

    public function test_checkout_recalculates_the_fee_and_total_from_the_verified_address(): void
    {
        $product = Product::create([
            'name' => 'Cement', 'category' => 'Building Materials',
            'stock' => 10, 'price' => 100, 'status' => 'Available',
        ]);
        $customer = Customer::create([
            'name' => 'Delivery Buyer', 'address' => 'Silang, Cavite', 'is_active' => true,
        ]);
        $payload = [
            'request_key' => (string) Str::uuid(), 'action' => 'checkout', 'type' => 'Delivery',
            'customer_id' => $customer->id, 'address' => 'Silang Hardware, Unit 12, Imus, Cavite',
            'delivery_zone' => 'Imus',
            'delivery_fee' => 1, 'payment_method' => 'Cash', 'amount_tendered' => 1100,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ];

        $this->postJson(route('pos.checkout'), $payload)->assertOk();
        $order = Order::firstOrFail();
        $this->assertSame($payload['address'], $order->address);
        $this->assertEquals(900, $order->delivery_fee);
        $this->assertEquals(1100, $order->total_amount);
        $this->assertEquals(1100, $order->paid_amount);
        $this->assertSame(8, $product->fresh()->stock);

        $payload['request_key'] = (string) Str::uuid();
        $payload['address'] = null;
        $this->postJson(route('pos.checkout'), $payload)->assertUnprocessable()
            ->assertJsonValidationErrors('order');
        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(8, $product->fresh()->stock);

        $payload['request_key'] = (string) Str::uuid();
        $payload['action'] = 'hold';
        $payload['address'] = 'Outside the service area';
        $payload['delivery_zone'] = 'Rural area';
        $payload['delivery_fee'] = 250;
        $this->postJson(route('pos.checkout'), $payload)->assertOk();
        $draft = Order::where('status', 'Held')->firstOrFail();
        $this->assertSame('Rural area', $draft->delivery_zone);
        $this->assertEquals(250, $draft->delivery_fee);
        $this->assertEquals(450, $draft->total_amount);
    }

    public function test_checkout_accepts_a_manually_typed_zone_and_fee(): void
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
            'delivery_zone' => 'Remote barangay', 'delivery_fee' => 350,
            'payment_method' => 'Cash', 'amount_tendered' => 450,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ];

        $this->postJson(route('pos.checkout'), $payload)->assertOk();
        $order = Order::firstOrFail();
        $this->assertSame('Entered delivery address', $order->address);
        $this->assertSame('Remote barangay', $order->delivery_zone);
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
        $payload['delivery_zone'] = str_repeat('x', 101);
        $this->postJson(route('pos.checkout'), $payload)->assertUnprocessable()
            ->assertJsonValidationErrors('delivery_zone');
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_delivery_accepts_a_new_customer_with_a_manually_typed_zone(): void
    {
        $product = Product::create([
            'name' => 'Cement', 'category' => 'Building Materials',
            'stock' => 10, 'price' => 100, 'status' => 'Available',
        ]);
        $payload = [
            'request_key' => (string) Str::uuid(), 'action' => 'checkout', 'type' => 'Delivery',
            'customer_name' => 'New Delivery Buyer', 'customer_phone' => '09171234567',
            'address' => 'Remote barangay, Cavite',
            'delivery_zone' => 'Remote barangay', 'delivery_fee' => 350,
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
        $this->assertSame('Remote barangay', $order->delivery_zone);
        $this->assertEquals(350, $order->delivery_fee);
    }
}
