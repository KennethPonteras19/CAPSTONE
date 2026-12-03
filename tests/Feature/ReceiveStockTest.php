<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Product;
use App\Models\PurchaseOrder;
use Tests\AuthenticationTestCase;

class ReceiveStockTest extends AuthenticationTestCase
{
    public function test_receiving_multiple_checked_lines_is_atomic_and_rejects_a_stale_resubmission(): void
    {
        $this->actingAs(Admin::create([
            'name' => 'Batch Admin', 'username' => 'batch-admin', 'email' => 'batch@example.test',
            'password' => 'password123', 'is_active' => true, 'permissions' => ['inventory'],
        ]), 'admin');

        $cement = Product::create(['name' => 'Cement', 'category' => 'Materials', 'stock' => 3, 'price' => 100]);
        $steel = Product::create(['name' => 'Steel', 'category' => 'Materials', 'stock' => 2, 'price' => 200]);
        $orderData = ['supplier' => 'Alpha Supply', 'status' => 'Ordered', 'total_amount' => 300, 'order_date' => today()];
        $first = PurchaseOrder::create(['po_number' => 'PO-0001'] + $orderData);
        $second = PurchaseOrder::create(['po_number' => 'PO-0002'] + $orderData);
        $firstLine = $first->items()->create(['product_id' => $cement->id, 'quantity' => 5, 'unit_price' => 60, 'subtotal' => 300]);
        $secondLine = $second->items()->create(['product_id' => $steel->id, 'quantity' => 3, 'unit_price' => 100, 'subtotal' => 300]);
        $items = [
            $firstLine->id => ['purchase_order_item_id' => $firstLine->id, 'purchase_order_id' => $first->id,
                'product_id' => $cement->id, 'expected_received' => 0, 'quantity' => 2, 'store_price' => '120.50'],
            $secondLine->id => ['purchase_order_item_id' => $secondLine->id, 'purchase_order_id' => $second->id,
                'product_id' => $steel->id, 'expected_received' => 0, 'quantity' => 4],
        ];
        $receive = route('inventory.updateStock');
        $inventory = route('inventory.management');
        $this->get($inventory)->assertOk()->assertSee('type="checkbox" data-receive-line', false);
        $this->from($inventory)->post($receive, ['supplier' => 'Alpha Supply', 'items' => $items, 'selection_count' => 2])
            ->assertRedirect($inventory)->assertSessionHasErrorsIn('receiveStock', ['items']);
        $this->get($inventory)->assertOk()->assertSee('data-receive-errors', false)->assertSee('value="4"', false);
        $this->assertSame(3, $cement->fresh()->stock);
        $this->assertEquals(0, $firstLine->fresh()->received_quantity);
        $this->assertDatabaseCount('stock_ins', 0);

        $items[$secondLine->id]['quantity'] = 3;
        $this->from($inventory)->post($receive, ['items' => $items, 'selection_count' => 2])
            ->assertRedirect($inventory)->assertSessionHasNoErrors();
        $this->assertSame('Partially Received', $first->fresh()->status);
        $this->assertSame('Received', $second->fresh()->status);
        $this->assertEquals(120.5, $cement->fresh()->price);
        $this->assertSame(5, $cement->fresh()->stock);
        $this->assertSame(5, $steel->fresh()->stock);

        $this->postJson($receive, ['items' => [$items[$firstLine->id]]])->assertUnprocessable();
        $this->assertDatabaseCount('stock_ins', 2);
        $this->assertEquals(2, $firstLine->fresh()->received_quantity);
    }

    public function test_receiving_uses_the_selected_supplier_order_line_and_optional_store_price(): void
    {
        $this->actingAs(Admin::create([
            'name' => 'Inventory Admin', 'username' => 'inventory-admin', 'email' => 'inventory@example.test',
            'password' => 'password123', 'is_active' => true, 'permissions' => ['inventory'],
        ]), 'admin');

        $product = Product::create(['name' => 'Cement', 'category' => 'Materials', 'stock' => 3, 'stock_unit' => 'bag', 'price' => 100]);
        $order = PurchaseOrder::create([
            'po_number' => 'PO-0001', 'supplier' => 'Alpha Supply', 'total_amount' => 600,
            'status' => 'Partially Received', 'order_date' => today(),
        ]);
        $lineData = ['product_id' => $product->id, 'quantity' => 5, 'unit_price' => 60, 'subtotal' => 300];
        $firstLine = $order->items()->create($lineData + ['received_quantity' => 1]);
        $selectedLine = $order->items()->create($lineData + ['received_quantity' => 2]);
        $closedOrder = PurchaseOrder::create([
            'po_number' => 'PO-0002', 'supplier' => 'Closed Supply', 'total_amount' => 300,
            'status' => 'Cancelled', 'order_date' => today(),
        ]);
        $closedLine = $closedOrder->items()->create($lineData);

        $inventory = route('inventory.management');
        $receive = route('inventory.updateStock');
        $this->get($inventory)->assertOk()
            ->assertSeeInOrder(['Alpha Supply', 'PO-0001', 'Ordered quantity', '5 bag', 'PO unit price', '₱60.00',
                'Remaining', '3 bag', 'Store price', '₱100.00'])
            ->assertDontSee('Closed Supply');

        $selected = [
            'purchase_order_id' => $order->id, 'purchase_order_item_id' => $selectedLine->id,
            'product_id' => $product->id, 'destination' => 'store',
        ];
        $this->postJson($receive, ['purchase_order_item_id' => $closedLine->id, 'quantity' => 1] + $selected)->assertUnprocessable();
        $this->postJson($receive, ['purchase_order_id' => $closedOrder->id, 'purchase_order_item_id' => $closedLine->id,
            'quantity' => 1] + $selected)->assertUnprocessable();
        $this->postJson($receive, ['quantity' => 4] + $selected)->assertUnprocessable();
        $this->assertDatabaseCount('stock_ins', 0);

        $this->from($inventory)->post($receive, ['quantity' => 1] + $selected)
            ->assertRedirect($inventory)->assertSessionHasNoErrors();
        $this->assertEquals(1, $firstLine->fresh()->received_quantity);
        $this->assertEquals(3, $selectedLine->fresh()->received_quantity);
        $this->assertEquals(100, $product->fresh()->price);

        $this->from($inventory)->post($receive, ['quantity' => 1, 'store_price' => '125.50'] + $selected)
            ->assertRedirect($inventory)->assertSessionHasNoErrors();
        $this->assertEquals(125.5, $product->fresh()->price);

        $this->from($inventory)->post($receive, ['quantity' => 1, 'destination' => 'warehouse', 'store_price' => '145.50'] + $selected)
            ->assertRedirect($inventory)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('product_warehouse_stocks', ['product_id' => $product->id, 'quantity' => 1]);
        $this->assertEquals(5, $selectedLine->fresh()->received_quantity);
        $this->assertEquals(5, $product->fresh()->stock);
        $this->assertEquals(125.5, $product->fresh()->price);
        $this->assertDatabaseCount('stock_ins', 3);
    }
}
