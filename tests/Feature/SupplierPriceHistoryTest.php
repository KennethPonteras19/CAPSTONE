<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierProductPrice;
use Tests\AuthenticationTestCase;

class SupplierPriceHistoryTest extends AuthenticationTestCase
{
    public function test_price_changes_compare_the_previous_price_for_the_same_supplier_and_product(): void
    {
        $this->actingAs(Admin::create([
            'name' => 'Supplier Admin', 'username' => 'supplier-admin', 'email' => 'supplier@example.test',
            'password' => 'password123', 'is_active' => true, 'permissions' => ['suppliers'],
        ]), 'admin');
        $alpha = Supplier::create(['name' => 'Alpha Supply']);
        $beta = Supplier::create(['name' => 'Beta Supply']);
        $cement = Product::create(['name' => 'Cement', 'category' => 'Materials', 'stock' => 10, 'price' => 20]);
        $sand = Product::create(['name' => 'Sand', 'category' => 'Materials', 'stock' => 10, 'price' => 25]);
        $this->freezeSecond();
        foreach ([[$alpha, $cement, 12], [$beta, $cement, 40], [$alpha, $sand, 21],
            [$alpha, $cement, 15], [$alpha, $cement, 14.25], [$alpha, $cement, 14.25]] as $index => [$supplier, $product, $price]) {
            SupplierProductPrice::create([
                'supplier_id' => $supplier->id, 'product_id' => $product->id, 'unit_price' => $price,
                'recorded_at' => $index === 0 ? now()->subWeek() : now(), 'reference' => 'PO-000'.($index + 1),
            ]);
        }

        $this->get(route('suppliers'))->assertOk()->assertSeeInOrder([
            'Unit price', 'Price change', 'Reference', '₱0.00', 'PO-0006',
            'supplier-price-change decrease', '↓', '−₱0.75', 'PO-0005',
            'supplier-price-change increase', '↑', '+₱3.00', 'PO-0004',
        ], false)->assertSee('No previous price');
    }
}
