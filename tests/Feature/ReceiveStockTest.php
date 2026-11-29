<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Product;
use App\Models\PurchaseOrder;
use Tests\AuthenticationTestCase;

class ReceiveStockTest extends AuthenticationTestCase
{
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
