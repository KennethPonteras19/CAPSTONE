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
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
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
            'privacy_acknowledged' => true,
            'date' => today()->addDay()->toDateString(), 'time' => '08:15',
            'items' => array_map(fn ($item) => [
                'item_type' => $item['item_type'], 'item_id' => $item['id'],
                'sale_unit' => $item['sale_unit'] ?? 'unit', 'quantity' => $item['quantity'],
                'expected_price' => $item['price'],
            ], $cart['items'])], $overrides);
    }

    public function test_uncounted_consumable_can_be_ordered_without_reserving_numeric_stock(): void
    {
        $cart = app(CustomerOrderService::class)->cart($this->customer);
        $sand = $this->consumable(['stock' => 0]);
        $selection = ['version' => $cart->version, 'items' => [
            ['item_type' => 'consumable', 'item_id' => $sand->id, 'quantity' => 3.5],
        ]];
        $this->putJson('/customer/order/cart', $selection)->assertUnprocessable();
        $sand->update(['stock' => null]);
        $saved = $this->putJson('/customer/order/cart', $selection)->assertOk()->json();
        $this->assertNull($saved['items'][0]['stock']);
        $this->postJson('/customer/checkout', $this->checkoutData($saved))->assertOk();
        $this->assertDatabaseHas('order_items', ['consumable_id' => $sand->id, 'quantity' => 3.5, 'stock_quantity' => 0]);
        $this->assertNull($sand->fresh()->stock);
    }

    public function test_catalog_uses_database_products_and_cart_survives_navigation(): void
    {
        $product = $this->product(['name' => 'Builder\'s <script>alert(1)</script> Cement']);
        $this->get(route('storefront.order', ['sort' => 'stock_desc']))
            ->assertRedirect(route('customer.order', ['sort' => 'stock_desc']));
        $this->get(route('storefront.order', ['sort' => 'price_asc']))
            ->assertRedirect(route('customer.order', ['sort' => 'price_asc']));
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

    public function test_named_material_options_share_one_card_and_keep_independent_prices_and_stock(): void
    {
        $classification = ['category_group' => 'Construction Materials', 'category' => 'Lumber & Boards', 'stock_unit' => 'item'];
        $goodLumber = $this->product($classification + [
            'name' => 'Wood (Good Lumber) 2 x 2 x 10', 'size' => '2 x 2 x 10', 'price' => 110,
        ]);
        $niyog = $this->product($classification + [
            'name' => 'Wood (Niyog) 2 x 2 x 10', 'size' => '2 x 2 x 10', 'price' => 30, 'stock' => 6,
        ]);
        $futureOption = $this->product($classification + [
            'name' => 'Wood (Tanguile) 2 x 4 x 12', 'size' => '2 x 4 x 12', 'price' => 90,
        ]);
        $otherBrand = $this->product($classification + [
            'name' => 'Wood (Treated) 2 x 2 x 10', 'size' => '2 x 2 x 10', 'brand' => 'Other brand',
        ]);

        $catalog = $this->get(route('customer.order'))->assertOk()->viewData('products');
        $wood = $catalog->firstWhere('name', 'Wood');
        $this->assertCount(2, $catalog);
        $this->assertSame([$goodLumber->id, $niyog->id, $futureOption->id], array_column($wood['variants'], 'id'));
        $this->assertSame(['Good Lumber · 2 x 2 x 10', 'Niyog · 2 x 2 x 10', 'Tanguile · 2 x 4 x 12'], array_column($wood['variants'], 'variant_label'));
        $this->assertSame([110.0, 30.0, 90.0], array_column($wood['variants'], 'price'));
        $this->assertSame([10, 6, 10], array_column($wood['variants'], 'stock'));
        $this->assertSame($otherBrand->id, $catalog->firstWhere('name', $otherBrand->name)['variants'][0]['id']);

        $cart = $this->saveCart($niyog, 2);
        $this->postJson(route('customer.checkout.store'), $this->checkoutData($cart))->assertOk();
        $item = Order::sole()->items()->sole();
        $this->assertSame($niyog->id, $item->product_id);
        $this->assertSame('60.00', number_format($item->total_amount, 2));
        $this->assertEquals(2, $niyog->fresh()->reserved_stock);
        $this->assertEquals(0, $goodLumber->fresh()->reserved_stock);
    }

    public function test_named_options_with_a_shared_size_group_in_flat_categories(): void
    {
        $this->product(['name' => 'Wood (Good Lumber) 2 x 2 x 10']);
        $this->product(['name' => 'Wood (Niyog) 2×2×10']);

        $catalog = $this->get(route('customer.order'))->assertOk()->viewData('products');
        $wood = $catalog->sole();
        $this->assertSame('Wood', $wood['name']);
        $this->assertSame(['Good Lumber · 2 x 2 x 10', 'Niyog · 2×2×10'], array_column($wood['variants'], 'variant_label'));
    }

    public function test_customer_catalog_uses_a_distinct_thhn_photo_per_brand_and_preserves_uploads(): void
    {
        $sharedImage = 'images/products/catalog-reference/thhn-wire.jpg';
        $brands = ['Phelps Dodge' => 'phelps-dodge', 'Omega' => 'omega', 'Boston' => 'boston', 'Powerflex' => 'powerflex'];
        foreach ($brands as $brand => $fileName) {
            $this->product(['name' => 'THHN Wire #14/7', 'category' => 'Wire', 'brand' => $brand, 'image_path' => $sharedImage]);
            $this->product(['name' => 'THHN Wire #12/7', 'category' => 'Wire', 'brand' => $brand, 'image_path' => $sharedImage]);
            $this->assertFileExists(public_path("images/products/catalog-reference/thhn-{$fileName}.jpg"));
        }
        $uploaded = $this->product(['name' => 'THHN Wire #10/7', 'category' => 'Wire', 'brand' => 'Boston',
            'image_path' => 'products/custom-thhn.jpg']);

        $catalog = $this->get(route('customer.order'))->assertOk()->viewData('products');
        $variants = $catalog->flatMap(fn (array $family) => $family['variants']);
        foreach ($variants as $variant) {
            $fileName = $brands[$variant['brand']];
            $expected = $variant['id'] === $uploaded->id
                ? $uploaded->image_url
                : asset("images/products/catalog-reference/thhn-{$fileName}.jpg");
            $this->assertSame($expected, $variant['image_url']);
        }

        $this->get(route('customer.home'))->assertOk()->assertDontSee('Reference photo');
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

    public function test_qualified_sizes_and_package_sizes_share_customer_product_cards(): void
    {
        $variants = [
            ['PDX Wire #14/2 (1.6 mm)', 'Wire', null],
            ['PDX Wire #12/2 (2.0 mm)', 'Wire', null],
            ['GI Tubular (Red) 1" x 1" (0.8 mm)', 'Construction Materials', null],
            ['GI Tubular (Red) 3/4" x 3/4"', 'Construction Materials', null],
            ['GI Tubular (Yellow) 2" x 3" (1.2 mm)', 'Construction Materials', null],
            ['GI C-Purlin 1/4 Standard (White) 2" x 3"', 'Construction Materials', null],
            ['GI C-Purlin 1/4 Standard 2" x 6"', 'Construction Materials', null],
            ['GI C-Purlin 1/4 Substandard (Makapal) 2" x 3"', 'Construction Materials', null],
            ['Toilet Bowl Small', 'Pipes', 'Soho'],
            ['Toilet Bowl Big', 'Pipes', 'Soho'],
            ['Toilet Flush Set', 'Pipes', 'Soho'],
            ['Stikwel Water-Based Wood Glue - 1 kg Jar', 'Hardware', 'Stikwel'],
            ['Stikwel Water-Based Wood Glue - 500 g Pouch', 'Hardware', 'Stikwel'],
            ['PVC Pipe Cement - 100 cc', 'Pipes', 'Neltex'],
            ['PVC Pipe Cement - Tall Can', 'Pipes', 'Neltex'],
        ];
        foreach ($variants as [$name, $category, $brand]) {
            $this->product(['name' => $name, 'category' => $category, 'brand' => $brand]);
        }

        $catalog = $this->get(route('customer.order'))->assertOk()->viewData('products');
        $options = fn (string $family) => array_column($catalog->firstWhere('name', $family)['variants'], 'variant_label');
        $this->assertSame(['#12/2 (2.0 mm)', '#14/2 (1.6 mm)'], $options('PDX Wire'));
        $this->assertSame(['3/4" x 3/4"', '1" x 1" (0.8 mm)'], $options('GI Tubular (Red)'));
        $this->assertSame(['2" x 3" (White)', '2" x 6"'], $options('GI C-Purlin 1/4 Standard'));
        $this->assertSame(['Small', 'Big'], $options('Toilet Bowl'));
        $this->assertSame(['500 g Pouch', '1 kg Jar'], $options('Stikwel Water-Based Wood Glue'));
        $this->assertSame(['100 cc', 'Tall Can'], $options('PVC Pipe Cement'));
        $this->assertSame($catalog->flatMap(fn ($group) => $group['variants'])->count(), count($variants));
        $this->assertNotNull($catalog->firstWhere('name', 'GI Tubular (Yellow) 2" x 3" (1.2 mm)'));
        $this->assertNotNull($catalog->firstWhere('name', 'GI C-Purlin 1/4 Substandard (Makapal) 2" x 3"'));
        $this->assertNotNull($catalog->firstWhere('name', 'Toilet Flush Set'));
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

    public function test_only_length_can_be_enabled_for_board_foot_main_stock(): void
    {
        $wood = $this->consumable(['unit' => 'board_feet', 'stock' => 10]);
        $unit = $wood->sellingUnits()->create(['code' => 'board_feet', 'label' => 'Board feet',
            'price' => 35, 'stock_multiplier' => 1, 'calculation_type' => 'board_feet',
            'calculation_fields' => ['length', 'width'], 'calculation_defaults' => ['length' => 8, 'width' => 6, 'depth' => 1]]);
        $line = ['item_type' => 'consumable', 'item_id' => $wood->id, 'sale_unit' => 'unit', 'quantity' => 2];
        $send = fn ($measurements) => $this->putJson('/customer/cart', ['version' => 1,
            'items' => [$line + ['custom_measurements' => $measurements]]]);
        $send(['length' => 10, 'width' => 3])->assertUnprocessable();
        $send(['length' => 12])->assertUnprocessable(); // Two boards would use twelve board feet.
        $unit->update(['calculation_fields' => []]);
        $send(['length' => 10])->assertUnprocessable();
        $unit->update(['calculation_fields' => ['length']]);
        $cart = $send(['length' => 10])->assertOk()->json();
        $this->assertEquals(175, $cart['items'][0]['price']);
        $data = $this->checkoutData($cart);
        $data['items'][0]['custom_measurements'] = ['length' => 10];
        $this->postJson('/customer/checkout', $data)->assertOk()->assertJsonPath('total', '350.00');
        $this->assertEquals(10, $wood->fresh()->reserved_stock);
        $this->assertDatabaseHas('order_items', ['consumable_id' => $wood->id, 'stock_quantity' => 10]);
    }

    public function test_configured_pack_and_piece_can_be_purchased_together(): void
    {
        $admin = \App\Models\Admin::create(['name' => 'Inventory', 'username' => 'inventory',
            'email' => 'inventory@example.test', 'password' => 'password123', 'is_active' => true,
            'permissions' => ['inventory']]);
        $this->actingAs($admin, 'admin')->post(route('consumables.store'), [
            'name' => 'Fasteners', 'unit_entries' => [
                ['unit' => 'pcs', 'stock' => 21, 'price' => 5],
                ['unit' => 'pack', 'stock_multiplier' => 10, 'price' => 45, 'is_bulk' => true],
            ],
        ])->assertSessionHasNoErrors();
        $item = Consumable::where('name', 'Fasteners')->firstOrFail();
        $this->actingAs($this->customer, 'customer');
        $base = ['item_type' => 'consumable', 'item_id' => $item->id];
        $this->putJson('/customer/cart', ['version' => 1, 'items' => [
            $base + ['sale_unit' => 'pack', 'quantity' => 1.5],
        ]])->assertUnprocessable();
        $cart = $this->putJson('/customer/cart', ['version' => 1, 'items' => [
            $base + ['sale_unit' => 'pack', 'quantity' => 2],
            $base + ['sale_unit' => 'unit', 'quantity' => 1],
        ]])->assertOk()->json();
        $this->postJson('/customer/checkout', $this->checkoutData($cart))->assertOk()->assertJsonPath('total', '95.00');
        $this->assertEquals(21, $item->fresh()->reserved_stock);
    }

    private function sandWithTruckload(): Consumable
    {
        $sand = $this->consumable();
        $sand->sellingUnits()->create([
            'code' => 'truck_load', 'label' => 'truck load', 'is_bulk' => true,
            'price' => 8500, 'stock_multiplier' => 100,
        ]);

        return $sand;
    }

    public function test_customer_can_order_truckloads_at_the_configured_price_and_stock_conversion(): void
    {
        $sand = $this->sandWithTruckload();
        $catalog = app(CustomerOrderService::class)->catalog(collect(), collect([$sand]));
        $truckload = collect($catalog[0]['variants'][0]['selling_units'])->firstWhere('code', 'truck_load');
        $this->assertSame(8500.0, $truckload['price']);
        $this->assertSame(100.0, $truckload['stock_multiplier']);

        $cart = $this->putJson('/customer/cart', ['version' => 1, 'items' => [[
            'item_type' => 'consumable', 'item_id' => $sand->id, 'sale_unit' => 'truck_load', 'quantity' => 2,
        ]]])->assertOk()->json();
        $this->assertEquals(8500, $cart['items'][0]['price']);
        $this->assertSame('Elf (Truckload)', $cart['items'][0]['unit']);
        $this->assertEquals(2, $cart['items'][0]['stock']);

        $this->postJson('/customer/checkout', $this->checkoutData($cart))->assertOk()
            ->assertJsonPath('total', '17000.00');
        $order = Order::with('items')->firstOrFail();
        $this->assertSame('Elf (Truckload)', $order->items[0]->unit);
        $this->assertEquals(2, $order->items[0]->quantity);
        $this->assertEquals(200, $order->items[0]->stock_quantity);
        $this->assertSame(250.0, (float) $sand->fresh()->stock);
        $this->assertSame(200.0, (float) $sand->fresh()->reserved_stock);

        $sand->sellingUnits()->where('code', 'truck_load')->update(['stock_multiplier' => 50]);
        $workflow = app(StaffOrderService::class);
        $workflow->changeStatus($order, 'Processing', 1);
        $workflow->changeStatus($order, 'Ready', 2);
        $this->assertSame(50.0, (float) $sand->fresh()->stock);
        $this->assertSame(0.0, (float) $sand->fresh()->reserved_stock);
        $workflow->changeStatus($order, 'Cancelled', 3);
        $this->assertSame(250.0, (float) $sand->fresh()->stock);
    }

    public function test_truckload_and_unit_lines_share_one_stock_limit(): void
    {
        $sand = $this->sandWithTruckload();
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
        $this->assertSame(250.0, (float) $sand->fresh()->stock);
        $this->assertSame(250.0, (float) $sand->fresh()->reserved_stock);
        $order = Order::sole();
        $workflow = app(StaffOrderService::class);
        $workflow->changeStatus($order, 'Processing', 1);
        $workflow->changeStatus($order, 'Ready', 2);
        $this->assertSame(0.0, (float) $sand->fresh()->stock);
        $this->assertSame(0.0, (float) $sand->fresh()->reserved_stock);
    }

    public function test_truckload_price_or_capacity_changes_require_a_cart_review(): void
    {
        $sand = $this->sandWithTruckload();
        $cart = $this->putJson('/customer/cart', ['version' => 1, 'items' => [[
            'item_type' => 'consumable', 'item_id' => $sand->id, 'sale_unit' => 'truck_load', 'quantity' => 1,
        ]]])->assertOk()->json();
        $data = $this->checkoutData($cart);
        $sand->sellingUnits()->where('code', 'truck_load')->update(['price' => 9000]);
        $this->postJson('/customer/checkout', $data)->assertUnprocessable()->assertJsonValidationErrors('order');

        $cart = $this->putJson('/customer/cart', ['version' => $cart['version'], 'items' => [[
            'item_type' => 'consumable', 'item_id' => $sand->id, 'sale_unit' => 'truck_load', 'quantity' => 1,
        ]]])->assertOk()->json();
        $sand->sellingUnits()->where('code', 'truck_load')->update(['stock_multiplier' => 90]);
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
        $this->assertSame(8, $tenMillimeter->fresh()->stock);
        $this->assertSame(2, $tenMillimeter->fresh()->reserved_stock);
        $this->assertSame(5, $twelveMillimeter->fresh()->stock);
        $this->assertSame(1, $twelveMillimeter->fresh()->reserved_stock);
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
        $this->assertSame('20 boxes (500 kg)', $nails->fresh()->boxStockLabel());
        $this->assertSame(500, $nails->fresh()->availableStock());
        $this->assertDatabaseHas('order_items', [
            'product_id' => $nails->id, 'quantity' => 1, 'unit' => 'kg', 'total_amount' => 120,
        ]);
        $this->actingAs($admin, 'admin')->get(route('inventory.management'))
            ->assertOk()->assertSee('20 boxes (500 kg)');

        $staff = Staff::create([
            'name' => 'Test Cashier', 'username' => 'nails.cashier', 'password' => 'password123',
            'role' => 'Staff', 'is_active' => true,
        ]);
        $this->actingAs($staff, 'staff')->postJson(route('pos.checkout'), [
            'request_key' => (string) Str::uuid(), 'action' => 'checkout', 'type' => 'Pickup',
            'payment_method' => 'Cash', 'amount_tendered' => '3000.00',
            'items' => [['product_id' => $nails->id, 'quantity' => 24, 'discount_percent' => 0]],
        ])->assertOk();

        $this->get(route('staff.inventory'))->assertOk()->assertSee('20 boxes (500 kg)');
        $this->getJson(route('staff.catalog'))->assertOk()->assertJsonFragment(['id' => $nails->id, 'stock' => 500, 'stock_boxes' => 20]);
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
        $this->travelTo(now()->setDate(2026, 11, 28)->setTime(10, 0));
        $product = $this->product();
        $data = $this->checkoutData($this->saveCart($product), ['total_amount' => 0.01,
            'delivery_fee' => 900, 'customer_id' => 999, 'payment_status' => 'Paid']);
        $first = $this->postJson('/customer/checkout', $data)->assertOk()->json();
        $this->assertSame('ORD-20261128-01', $first['number']);
        $this->postJson('/customer/checkout', $data)->assertOk()->assertJsonPath('number', $first['number']);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_payments', 0);
        $order = Order::firstOrFail();
        $statusUrl = route('customer.checkout.order-status', ['number' => $order->number]);
        $this->assertSame($statusUrl, $first['redirect']);
        $this->get($statusUrl)->assertOk()->assertSee($order->number)->assertSee('Cash · Unpaid')
            ->assertSeeInOrder(['Order placed', 'Preparing order', 'Ready for pickup', 'Picked up', 'Order items'])
            ->assertSeeInOrder(['Pickup date', $order->scheduled_at->format('M j, Y')])
            ->assertDontSee('Tentative delivery date')
            ->assertDontSee('In transit')
            ->assertDontSee('data-confirm-delivery-receipt', false)
            ->assertDontSee('id="online-payment-dialog"', false);
        $this->postJson(route('customer.checkout.received', ['number' => $order->number]))
            ->assertUnprocessable()->assertJsonValidationErrors('order');
        $this->get(route('customer.checkout.orders'))->assertOk()->assertSee($statusUrl)
            ->assertDontSee('class="customer-order-progress"', false);
        $this->assertSame($this->customer->id, $order->customer_id);
        $this->assertSame('Pending', $order->status);
        $this->assertSame('Cash', $order->payment_method);
        $this->assertNull($order->payment_reference_due_at);
        $this->assertSame('Unpaid', $order->payment_status);
        $this->assertEquals('200.50', $order->total_amount);
        $this->assertEquals('0.00', $order->paid_amount);
        $this->assertSame($data['date'].' 08:15', $order->scheduled_at->format('Y-m-d H:i'));
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertSame(2, $product->fresh()->reserved_stock);
        $this->assertSame([], CustomerCart::first()->items);
        $this->assertDatabaseHas('sales', ['order_id' => $order->id, 'qty' => 2, 'total_amount' => 200.50, 'paid_amount' => 0]);
        $staff = Staff::create(['name' => 'Cashier', 'username' => 'cashier', 'password' => 'password123', 'role' => 'Staff', 'is_active' => true]);
        $this->actingAs($staff, 'staff')->get('/orders')->assertOk()->assertSee($order->number);
        $this->get('/staff/orders/'.$order->id)->assertOk()->assertSee($data['date']);
        $this->post('/staff/orders/'.$order->id.'/payments', ['request_key' => (string) Str::uuid(),
            'method' => 'Cash', 'amount' => '200.50'])->assertSessionHasNoErrors();
        $this->assertSame('Paid', $order->fresh()->payment_status);
        $this->assertDatabaseHas('sales', ['order_id' => $order->id, 'paid_amount' => 200.50]);
        foreach (['Processing', 'Ready'] as $status) {
            $this->patch(route('staff.orders.status', $order), ['status' => $status, 'version' => $order->fresh()->version])
                ->assertSessionHasNoErrors();
            $this->assertSame($status === 'Ready' ? 8 : 10, $product->fresh()->stock);
        }
        $this->patch(route('staff.orders.status', $order), ['status' => 'Completed', 'version' => $order->fresh()->version])
            ->assertSessionHasNoErrors();
        $this->assertSame(8, $product->fresh()->stock);
        $this->actingAs($this->customer, 'customer')->get($statusUrl)->assertOk()
            ->assertSee('Cash · Paid')->assertSee('Completed');
    }

    public function test_tentative_delivery_has_zero_fee_and_cancellation_releases_stock(): void
    {
        $product = $this->product();
        $this->get(route('customer.checkout'))->assertOk()->assertSee('id="address"', false)
            ->assertSee('id="deliveryLandmarks"', false)->assertDontSee('<iframe', false);
        $data = $this->checkoutData($this->saveCart($product), ['fulfillment' => 'delivery', 'address' => 'Delivery address',
            'delivery_landmark' => 'Blue gate', 'delivery_fee' => 900]);
        unset($data['time']);
        $this->postJson('/customer/checkout', $data)->assertOk();
        $order = Order::firstOrFail();
        $this->assertSame('200.50', $order->total_amount);
        $this->assertSame('0.00', $order->delivery_fee);
        $this->assertTrue($order->delivery_details_pending);
        $this->assertSame($data['date'].' 00:00:00', $order->scheduled_at->toDateTimeString());
        $this->assertSame('Delivery address', $order->address);
        $this->assertSame('Blue gate', $order->delivery_landmark);
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertSame(2, $product->fresh()->reserved_stock);
        app(StaffOrderService::class)->changeStatus($order, 'Cancelled', 1);
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertSame(0, $product->fresh()->reserved_stock);
        $this->assertDatabaseCount('sales', 0);
        $this->get(route('customer.checkout.orders'))->assertOk()->assertSee('Cancelled');
        $this->get(route('customer.checkout.order-status', ['number' => $order->number]))->assertOk()->assertSee('Cancelled')
            ->assertDontSee('class="customer-order-progress"', false);
    }

    public function test_delivery_progress_above_order_items_follows_staff_updates(): void
    {
        $data = $this->checkoutData($this->saveCart($this->product()), [
            'fulfillment' => 'delivery', 'address' => '29 Manual Street, Silang', 'delivery_landmark' => 'Blue gate',
        ]);
        $this->postJson(route('customer.checkout.store'), $data)->assertOk();
        $order = Order::sole();
        $parameters = ['number' => $order->number];
        $updates = route('customer.checkout.order-updates', $parameters);
        $customerStatus = route('customer.checkout.order-status', $parameters);
        $received = route('customer.checkout.received', $parameters);

        $this->get($customerStatus)->assertOk()
            ->assertSeeInOrder(['Order placed', 'Preparing for delivery', 'In transit', 'Delivered', 'Order items'])
            ->assertSeeTextInOrder(['Delivery address', '29 Manual Street, Silang', 'Landmark / directions', 'Blue gate'])
            ->assertSeeTextInOrder(['Tentative delivery date', $order->scheduled_at->format('M j, Y'), 'Delivery fee', '₱0.00'])
            ->assertSee('href="'.route('customer.more').'#contact"', false)
            ->assertDontSee('data-confirm-delivery-receipt', false)
            ->assertDontSee('08:15');
        $this->postJson($received)->assertUnprocessable()->assertJsonValidationErrors('order');
        $this->get(route('customer.more'))->assertOk()->assertSee('id="contact"', false);

        $staff = Staff::create(['name' => 'Dispatcher', 'username' => 'delivery.dispatcher', 'password' => 'password123',
            'role' => 'Staff', 'is_active' => true, 'permissions' => ['orders']]);
        $this->actingAs($staff, 'staff')->get(route('staff.orders.show', $order))->assertOk()
            ->assertSee('Customer requested delivery date')->assertSee('name="delivery_fee" type="text"', false)
            ->assertDontSee('08:15');
        $this->patchJson(route('staff.orders.status', $order), ['status' => 'Processing', 'version' => $order->version])
            ->assertUnprocessable()->assertJsonValidationErrors('order');
        $finalDate = today()->addDays(3);
        $details = ['delivery_date' => $finalDate->toDateString(), 'delivery_fee' => '65.50', 'version' => $order->version];
        $this->patch(route('staff.orders.delivery-details', $order), $details)->assertSessionHasNoErrors();
        $this->patchJson(route('staff.orders.delivery-details', $order), $details)
            ->assertUnprocessable()->assertJsonValidationErrors('order');
        $this->assertFalse($order->refresh()->delivery_details_pending);
        $this->assertSame('266.00', $order->total_amount);
        $this->assertDatabaseHas('sales', ['order_id' => $order->id, 'total_amount' => 266]);
        $this->actingAs($this->customer, 'customer')->getJson($updates)->assertOk()->assertJsonPath('html', fn ($html) =>
            str_contains($html, $finalDate->format('M j, Y')) && str_contains($html, '₱65.50')
                && str_contains($html, '₱266.00') && ! str_contains($html, 'Tentative delivery date'));

        $workflow = app(StaffOrderService::class);
        $workflow->changeStatus($order, 'Processing', $order->version);
        $workflow->changeStatus($order, 'Ready', $order->refresh()->version);
        $workflow->changeStatus($order, 'Out for Delivery', $order->refresh()->version);

        $html = $this->getJson($updates)->assertOk()
            ->assertJsonPath('html', fn ($html) => str_contains($html, 'data-confirm-delivery-receipt'))
            ->json('tracking');
        $this->assertMatchesRegularExpression('/aria-current="step"\s*>\s*<span[^>]*><\/span>\s*In transit/', $html);

        $alerts = route('staff.orders.delivery-confirmations');
        $staffOrder = route('staff.orders.show', $order);
        $staffStatus = route('staff.orders.status', $order);
        $complete = fn () => ['status' => 'Completed', 'version' => $order->refresh()->version];
        $this->actingAs($staff, 'staff')->getJson($alerts)->assertOk()->assertJsonPath('count', 0);
        $this->get($staffOrder)->assertOk()->assertSee('Waiting for the customer to confirm receipt.');
        $this->patchJson($staffStatus, $complete())->assertUnprocessable()
            ->assertJsonPath('errors.order.0', 'Wait for the customer to confirm receipt before completing this delivery.');

        $other = Customer::create(['name' => 'Another buyer', 'username' => 'other.delivery',
            'password' => 'password123', 'is_active' => true]);
        $this->actingAs($other, 'customer')->postJson($received)->assertNotFound();
        $this->assertNull($order->refresh()->customer_received_at);

        $this->actingAs($this->customer, 'customer')->post($received)->assertRedirect($customerStatus);
        $confirmation = $order->refresh()->customer_received_at;
        $confirmedVersion = $order->version;
        $this->assertNotNull($confirmation);
        $this->assertSame('Out for Delivery', $order->status);
        $this->assertNull($order->completed_at);
        $this->post($received)->assertRedirect($customerStatus);
        $this->assertTrue($order->refresh()->customer_received_at->eq($confirmation));
        $this->assertSame($confirmedVersion, $order->version);
        $this->get($customerStatus)->assertOk()->assertSee('You confirmed receipt. Staff will complete your order.')
            ->assertDontSee('data-confirm-delivery-receipt', false);
        $html = $this->getJson($updates)->assertOk()->json('tracking');
        $this->assertMatchesRegularExpression('/aria-current="step"\s*>\s*<span[^>]*><\/span>\s*Delivered/', $html);

        $this->actingAs($staff, 'staff')->getJson($alerts)->assertOk()->assertJsonPath('count', 1);
        $this->get(route('orders', ['confirmed_deliveries' => 1]))->assertOk()
            ->assertSee('Customer delivery confirmations awaiting completion')->assertSee($order->number)
            ->assertSee('Received by customer');
        $this->get($staffOrder)->assertOk()->assertSee('Received by customer')->assertSee('Payment required to complete');
        $this->patchJson($staffStatus, $complete())->assertUnprocessable()
            ->assertJsonPath('errors.order.0', 'Record the full remaining payment before completing this order.');
        $this->post(route('staff.orders.payment', $order), ['request_key' => (string) Str::uuid(),
            'method' => 'Cash', 'amount' => '266.00'])->assertSessionHasNoErrors();
        $this->get($staffOrder)->assertOk()->assertSee('Complete Order');
        $this->patch($staffStatus, $complete())->assertSessionHasNoErrors();
        $this->assertSame('Completed', $order->refresh()->status);
        $this->assertNotNull($order->completed_at);
        $this->getJson($alerts)->assertOk()->assertJsonPath('count', 0);
    }

    public function test_online_delivery_payment_opens_after_staff_updates_the_date_and_fee(): void
    {
        $this->freezeSecond();
        $data = $this->checkoutData($this->saveCart($this->product()), [
            'fulfillment' => 'delivery', 'payment_method' => 'Online', 'address' => '29 Manual Street, Silang',
        ]);
        unset($data['time']);
        $placed = $this->postJson(route('customer.checkout.store'), $data)->assertOk();
        $order = Order::sole();
        $parameters = ['number' => $order->number];
        $status = route('customer.checkout.order-status', $parameters);
        $updates = route('customer.checkout.order-updates', $parameters + ['include_payment_dialog' => 1]);
        $reference = route('customer.checkout.payment-reference', $parameters);
        $placed->assertJsonPath('redirect', $status);
        $this->assertNull($order->payment_reference_due_at);
        $this->get($status)->assertOk()->assertSee('The GCash and BDO payment QR codes will be available after confirmation.')
            ->assertDontSee('id="online-payment-dialog"', false);
        $this->getJson($updates)->assertOk()->assertJsonPath('paymentDialog', null);
        $this->postJson($reference, ['reference' => '00123456789'])->assertUnprocessable()->assertJsonValidationErrors('reference');

        $this->travel(30)->minutes();
        $staff = Staff::create(['name' => 'Dispatcher', 'username' => 'delivery.payment', 'password' => 'password123',
            'role' => 'Staff', 'is_active' => true]);
        $this->actingAs($staff, 'staff')->postJson(route('staff.orders.payment', $order), [
            'request_key' => (string) Str::uuid(), 'method' => 'Cash', 'amount' => '100.00',
        ])->assertUnprocessable()->assertJsonValidationErrors('order');
        $detailsRoute = route('staff.orders.delivery-details', $order);
        $details = ['delivery_date' => today()->addDays(2)->toDateString(), 'delivery_fee' => '80.25', 'version' => $order->version];
        $this->patchJson($detailsRoute, array_diff_key($details, ['delivery_fee' => true]))
            ->assertUnprocessable()->assertJsonValidationErrors('delivery_fee');
        $this->patch($detailsRoute, $details)->assertSessionHasNoErrors();
        $this->assertTrue($order->refresh()->payment_reference_due_at->eq(now()->addMinutes(15)));
        $this->actingAs($this->customer, 'customer')->getJson($updates)->assertOk()
            ->assertJsonPath('paymentDialog', fn ($html) => str_contains($html, '₱280.75') && str_contains($html, 'data-reference-deadline')
                && str_contains($html, 'customer-payment/online-payment-qr.jpg'));
        $this->postJson($reference, ['reference' => '00123456789'])->assertOk();

        $details = ['delivery_date' => today()->addDays(3)->toDateString(), 'version' => $order->refresh()->version];
        $this->actingAs($staff, 'staff')->patchJson($detailsRoute, $details + ['delivery_fee' => '120.00'])
            ->assertUnprocessable()->assertJsonValidationErrors('delivery_fee');
        $this->patch($detailsRoute, $details)->assertSessionHasNoErrors();
        $this->assertSame('80.25', $order->refresh()->delivery_fee);
        $this->assertSame($details['delivery_date'], $order->scheduled_at->toDateString());
    }

    public function test_customer_order_updates_show_saved_item_discounts_and_a_revised_online_balance(): void
    {
        $this->freezeSecond();
        $this->postJson(route('customer.checkout.store'), $this->checkoutData($this->saveCart($this->product()), [
            'payment_method' => 'Online',
        ]))->assertOk();
        $order = Order::sole();
        $version = $order->version;
        $item = $order->items()->sole();
        $staff = Staff::create(['name' => 'Discount Staff', 'username' => 'discount.staff', 'password' => 'password123',
            'role' => 'Staff', 'is_active' => true, 'permissions' => ['orders']]);
        $this->travel(2)->minutes();
        $this->actingAs($staff, 'staff')->patch(route('staff.orders.discounts', $order), [
            'version' => $version, 'discounts' => [$item->id => '29.75'],
        ])->assertSessionHasNoErrors();
        $this->assertTrue($order->refresh()->payment_reference_due_at->eq(now()->addMinutes(15)));
        $updates = route('customer.checkout.order-updates', ['number' => $order->number, 'items_version' => $version]);
        $this->actingAs($this->customer, 'customer')->getJson($updates)->assertOk()
            ->assertJsonPath('items', fn ($html) => str_contains($html, '₱170.75'))
            ->assertJsonPath('html', fn ($html) => str_contains($html, 'Total discount') && str_contains($html, '₱29.75')
                && str_contains($html, '₱170.75'))
            ->assertJsonPath('version', $version + 1);
        $this->getJson(route('customer.checkout.order-updates', ['number' => $order->number, 'items_version' => $version + 1]))
            ->assertOk()->assertJsonPath('items', null);
    }

    public function test_staff_updates_create_private_customer_order_notifications(): void
    {
        $feed = route('customer.checkout.notifications');
        $summary = route('customer.checkout.notifications', ['summary' => 1]);
        $markRead = route('customer.checkout.notifications.read');
        $clear = route('customer.checkout.notifications.clear');
        $this->get(route('customer.checkout.orders'))->assertOk()
            ->assertSeeInOrder([
                'data-theme-toggle', 'data-open-order-notifications', 'id="customer-order-notifications"',
                'Clear all', 'aria-label="Close order notifications"', 'aria-label="Logout"',
            ], false);
        $this->postJson(route('customer.checkout.store'), $this->checkoutData($this->saveCart($this->product()), [
            'fulfillment' => 'delivery', 'address' => '29 Manual Street, Silang',
        ]))->assertOk();
        $order = Order::sole();
        $this->getJson($feed)->assertOk()->assertJsonPath('updates', []);

        $staff = Staff::create(['name' => 'Order Staff', 'username' => 'notification.staff', 'password' => 'password123',
            'role' => 'Staff', 'is_active' => true, 'permissions' => ['orders']]);
        $this->actingAs($staff, 'staff');
        $detailsRoute = route('staff.orders.delivery-details', $order);
        $details = ['delivery_date' => today()->addDays(2)->toDateString(), 'delivery_fee' => '50.00'];
        for ($i = 0; $i < 2; $i++) {
            $this->patch($detailsRoute, $details + ['version' => $order->refresh()->version])->assertSessionHasNoErrors();
        }
        $this->patch(route('staff.orders.discounts', $order), [
            'version' => $order->refresh()->version, 'discounts' => [$order->items()->sole()->id => '10.00'],
        ])->assertSessionHasNoErrors();
        $status = route('staff.orders.status', $order);
        $this->patchJson($status, ['status' => 'Completed', 'version' => $order->refresh()->version])->assertUnprocessable();
        $this->patch($status, ['status' => 'Processing', 'version' => $order->version])->assertSessionHasNoErrors();
        $payment = ['method' => 'Cash', 'amount' => '100.00', 'request_key' => (string) Str::uuid()];
        for ($i = 0; $i < 2; $i++) {
            $this->post(route('staff.orders.payment', $order), $payment)->assertSessionHasNoErrors();
        }

        $first = $this->actingAs($this->customer, 'customer')->getJson($feed)->assertOk()
            ->assertJsonPath('unread', 4)->assertJsonCount(4, 'updates')
            ->assertJsonPath('updates.0.message', 'Payment recorded. Payment status: Partial.')
            ->assertJsonPath('updates.0.orderUrl', route('customer.checkout.order-status', ['number' => $order->display_number]))
            ->assertJsonPath('updates.1.message', 'Order status changed to Processing.')
            ->assertJsonPath('updates.2.message', 'Item discounts were updated.')
            ->assertJsonPath('updates.3.message', 'Delivery details were updated.');
        $latestId = $first->json('updates.0.id');

        $other = Customer::create(['name' => 'Another buyer', 'is_active' => true]);
        $this->actingAs($other, 'customer')->getJson($feed)->assertOk()->assertJsonPath('updates', []);
        $this->postJson($markRead, ['through' => $latestId])->assertOk()->assertJsonPath('unread', 0);
        $this->postJson($clear, ['through' => $latestId])->assertOk()->assertJsonPath('unread', 0);
        $this->actingAs($this->customer, 'customer')->getJson($summary)->assertExactJson(['unread' => 4]);

        foreach (range(1, 7) as $index) {
            $order->customerNotifications()->create(['message' => 'New update '.$index]);
        }
        $this->postJson($markRead, ['through' => $latestId])->assertOk()->assertJsonPath('unread', 7);
        $page = $this->getJson($feed)->assertOk()->assertJsonCount(10, 'updates');
        $this->getJson(route('customer.checkout.notifications', ['before' => $page->json('next')]))->assertOk()
            ->assertJsonCount(1, 'updates')->assertJsonPath('updates.0.message', 'Delivery details were updated.')
            ->assertJsonPath('next', null);
        $this->postJson($markRead, ['through' => $page->json('updates.0.id')])->assertOk()->assertJsonPath('unread', 0);
        $this->getJson($feed)->assertOk()->assertJsonCount(10, 'updates');

        $new = $order->customerNotifications()->create(['message' => 'Update arrived while the popup was open.']);
        $this->postJson($clear)->assertUnprocessable()->assertJsonValidationErrors('through');
        $this->postJson($clear, ['through' => $page->json('updates.0.id')])->assertOk()->assertJsonPath('unread', 1);
        $this->getJson($feed)->assertOk()->assertJsonCount(1, 'updates')->assertJsonPath('updates.0.id', $new->id)
            ->assertJsonPath('next', null);
        $this->assertSame(11, $order->customerNotifications()->whereNotNull('dismissed_at')->count());
        $this->postJson($clear, ['through' => $new->id])->assertOk()->assertJsonPath('unread', 0);
        $this->getJson($feed)->assertOk()->assertJsonPath('updates', []);
        $this->get(route('customer.checkout.order-status', ['number' => $order->display_number]))->assertOk();
    }

    public function test_delivery_address_suggestions_use_live_philippine_map_data_without_a_saved_address(): void
    {
        $this->customer->update(['address' => null]);
        $endpoint = 'https://address-search.example/api/';
        config(['customer.address_lookup_url' => $endpoint]);
        $street = ['properties' => ['name' => 'Aguinaldo Highway', 'city' => 'Silang', 'state' => 'Cavite', 'countrycode' => 'PH']];
        Http::fake([$endpoint.'*' => Http::response(['features' => [
            $street, $street,
            ['properties' => ['street' => 'Aguinaldo Highway', 'housenumber' => '42', 'district' => 'Lalaan I', 'city' => 'Silang', 'state' => 'Cavite', 'postcode' => '4118', 'countrycode' => 'PH']],
            ['properties' => ['name' => 'Another place', 'countrycode' => 'US']],
        ]])]);

        $route = route('customer.checkout.address-suggestions');
        $this->get(route('customer.checkout'))->assertOk()
            ->assertSee('aria-controls="deliveryAddressSuggestions"', false)
            ->assertSee($route)->assertDontSee('Choose a saved address');
        $expected = ['addresses' => ['Aguinaldo Highway, Silang, Cavite', '42 Aguinaldo Highway, Lalaan I, Silang, Cavite, 4118']];
        $this->postJson($route, ['query' => 'Agui  Silang'])->assertOk()->assertExactJson($expected);
        $this->postJson($route, ['query' => 'agui silang'])->assertOk()->assertExactJson($expected);
        $this->postJson($route, ['query' => 'ag'])->assertUnprocessable()->assertJsonValidationErrors('query');
        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $params);

            return ($params['q'] ?? null) === 'Agui Silang' && ($params['countrycode'] ?? null) === 'PH';
        });
    }

    public function test_delivery_address_suggestions_keep_manual_checkout_available_when_provider_fails(): void
    {
        Http::fake(['*' => Http::response([], 503)]);

        $this->postJson(route('customer.checkout.address-suggestions'), ['query' => 'Silang'])->assertServiceUnavailable();
        $data = $this->checkoutData($this->saveCart($this->product()), ['fulfillment' => 'delivery', 'address' => '29 Manual Street, Silang']);
        $this->postJson(route('customer.checkout.store'), $data)->assertOk();
        $this->assertSame('29 Manual Street, Silang', Order::sole()->address);
    }

    public function test_customer_must_select_a_supported_payment_method_and_staff_can_see_it(): void
    {
        $product = $this->product();
        $checkout = $this->get(route('customer.checkout'))->assertOk();
        foreach (Order::PAYMENT_METHODS as $method) {
            $checkout->assertSee('<option value="'.$method.'">'.$method.'</option>', false);
        }
        $checkout->assertDontSee('value="Cheque"', false);

        $cart = $this->saveCart($product);
        foreach ([null, 'Charge', 'Credit Card', 'Cheque'] as $invalid) {
            $this->postJson('/customer/checkout', $this->checkoutData($cart, ['payment_method' => $invalid]))
                ->assertUnprocessable()->assertJsonValidationErrors('payment_method');
        }
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(10, $product->fresh()->stock);

        $this->postJson('/customer/checkout', $this->checkoutData($cart, ['payment_method' => 'Online']))->assertOk();
        $this->assertDatabaseHas('orders', ['payment_method' => 'Online', 'payment_status' => 'Unpaid', 'paid_amount' => 0]);
        $this->assertDatabaseCount('order_payments', 0);

        $staff = Staff::create(['name' => 'Cashier', 'username' => 'checkout.cashier',
            'password' => 'password123', 'role' => 'Staff', 'is_active' => true]);
        $order = Order::sole();
        $this->actingAs($staff, 'staff')->get(route('staff.orders.show', $order))->assertOk()
            ->assertSee('<dd>Online</dd>', false)->assertSee('<option selected>Online</option>', false)
            ->assertDontSee('<option>Cheque</option>', false);
    }

    public function test_online_payment_dialog_and_both_live_views_follow_staff_updates(): void
    {
        $cart = $this->saveCart($this->product());
        $result = $this->postJson('/customer/checkout', $this->checkoutData($cart, ['payment_method' => 'Online']))->assertOk();
        $order = Order::sole();
        $status = route('customer.checkout.order-status', ['number' => $order->number, 'payment' => 1]);
        $history = route('customer.checkout.order-updates');
        $updates = route('customer.checkout.order-updates', ['number' => $order->number]);

        $result->assertJsonPath('redirect', $status);
        $this->get($status)->assertOk()->assertSee('id="online-payment-dialog"', false)
            ->assertSee('data-reference-deadline=', false)->assertSee('Submit reference')
            ->assertSee('aria-label="Open full-size GCash and BDO payment QR codes"', false)
            ->assertSeeInOrder([
                '<span>Open full-size GCash and BDO payment QR codes</span>',
                '<img src="'.asset('images/customer-payment/online-payment-qr.jpg'),
                'Submit reference',
            ], false)
            ->assertDontSee('customer-payment/viber-qr.png')->assertDontSee('customer-payment/messenger-qr.png')
            ->assertDontSeeText('Viber')->assertDontSeeText('Messenger');
        $this->getJson($history)->assertOk()->assertJsonPath('html', fn ($html) => str_contains($html, 'Payment · Unpaid'));
        $this->getJson($updates)->assertOk()->assertJsonPath('html', fn ($html) => str_contains($html, 'Online · Unpaid'));
        $this->assertDatabaseCount('order_payments', 0);

        $staff = Staff::create(['name' => 'Cashier', 'username' => 'payment.cashier', 'password' => 'password123',
            'role' => 'Staff', 'is_active' => true]);
        $this->actingAs($staff, 'staff')->get('/orders')->assertOk()
            ->assertSeeTextInOrder(['Online Orders', $order->number]);
        $this->post(route('staff.orders.payment', $order), ['request_key' => (string) Str::uuid(),
            'method' => 'Online', 'amount' => '100.00', 'reference' => 'TEST-TRANSFER-1'])->assertSessionHasNoErrors();
        $partial = $this->actingAs($this->customer, 'customer')->getJson($updates)->assertOk()
            ->assertSee('Online payment details')->json('html');
        $this->assertStringContainsString('Online · Partial', $partial);
        $this->assertStringContainsString('₱100.50', $partial);
        $this->travelTo($order->payment_reference_due_at->copy()->addSecond());
        $this->artisan('orders:expire-payment-references')->expectsOutput('Cancelled 0 order(s) with expired payment references.')->assertSuccessful();

        $this->actingAs($staff, 'staff')->post(route('staff.orders.payment', $order), ['request_key' => (string) Str::uuid(),
            'method' => 'Cash', 'amount' => '100.50'])->assertSessionHasNoErrors();
        $this->patch(route('staff.orders.status', $order), ['status' => 'Processing', 'version' => $order->fresh()->version])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->customer, 'customer')->getJson($updates)->assertOk()
            ->assertJsonPath('html', fn ($html) => str_contains($html, 'Online / Cash · Paid'))
            ->assertSee('The store is preparing your items.')->assertDontSee('Online payment details');
        $this->getJson($history)->assertOk()->assertSee('Processing')
            ->assertJsonPath('html', fn ($html) => str_contains($html, 'Payment · Paid'));
        $this->get($status)->assertOk()->assertDontSee('id="online-payment-dialog"', false);
    }

    public function test_timely_reference_is_saved_for_staff_verification_and_prevents_expiry(): void
    {
        $this->freezeSecond();
        $product = $this->product();
        $this->postJson('/customer/checkout', $this->checkoutData($this->saveCart($product), ['payment_method' => 'Online']))->assertOk();
        $order = Order::sole();
        $this->assertTrue($order->payment_reference_due_at->eq($order->placed_at->copy()->addMinutes(15)));
        $parameters = ['number' => $order->number];
        $reference = route('customer.checkout.payment-reference', $parameters);
        $confirmation = route('customer.checkout.order-status', $parameters + ['reference_received' => 1]);
        $this->get($confirmation)->assertOk()->assertDontSee('data-payment-reference-confirmation', false);
        $staff = Staff::create(['name' => 'Cashier', 'username' => 'ref.cashier', 'password' => 'password123',
            'role' => 'Staff', 'is_active' => true]);

        $this->actingAs($staff, 'staff')->patchJson(route('staff.orders.status', $order), ['status' => 'Processing', 'version' => $order->version])
            ->assertUnprocessable()->assertJsonValidationErrors('order');
        $other = Customer::create(['name' => 'Other customer', 'is_active' => true]);
        $this->actingAs($other, 'customer')->postJson($reference, ['reference' => 'REF123'])->assertNotFound();

        $this->travelTo($order->payment_reference_due_at->copy()->subSecond());
        $this->actingAs($this->customer, 'customer')->postJson($reference, ['reference' => '00123456789'])
            ->assertOk()->assertJsonPath('redirect', $confirmation);
        $this->post($reference, ['reference' => '00123456789'])->assertRedirect($confirmation);
        $this->postJson($reference, ['reference' => 'DIFFERENT-REF'])->assertUnprocessable();
        $this->travelTo($order->payment_reference_due_at);
        $this->artisan('orders:expire-payment-references')->expectsOutput('Cancelled 0 order(s) with expired payment references.')->assertSuccessful();

        $order->refresh();
        $this->assertSame('00123456789', $order->customer_payment_reference);
        $this->assertTrue($order->payment_reference_submitted_at->lt($order->payment_reference_due_at));
        $this->assertSame('Pending', $order->status);
        $this->assertSame('Unpaid', $order->payment_status);
        $this->assertDatabaseCount('order_payments', 0);
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertSame(2, $product->fresh()->reserved_stock);
        $this->get($confirmation)->assertOk()
            ->assertSeeInOrder(['Order received', 'The store received your payment reference and is verifying your payment.', 'Order placed', 'Order items'])
            ->assertSee('Payment reference 00123456789 submitted.')->assertDontSee('data-payment-reference-form', false);
        $this->actingAs($staff, 'staff')->get(route('staff.orders.show', $order))->assertOk()
            ->assertSee('Customer payment reference')->assertSee('value="00123456789"', false);
    }

    public function test_payment_screenshot_is_private_and_can_be_attached_to_a_submitted_reference(): void
    {
        $disk = Storage::fake('local');
        $this->postJson('/customer/checkout', $this->checkoutData($this->saveCart($this->product()), ['payment_method' => 'Online']))->assertOk();
        $order = Order::sole();
        $parameters = ['number' => $order->number];
        $reference = route('customer.checkout.payment-reference', $parameters);
        $download = route('customer.checkout.payment-screenshot', $parameters);
        $this->post($reference, ['reference' => 'REF123', 'screenshot' => UploadedFile::fake()->create('invalid.pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('screenshot');
        $this->postJson($reference, ['reference' => 'REF123'])->assertOk()->assertJsonPath('canAttachScreenshot', true);
        $this->get(route('customer.checkout.order-status', $parameters))->assertOk()->assertSee('Upload screenshot');
        $this->post($reference, ['reference' => 'REF123', 'screenshot' => $this->paymentScreenshot()], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('canAttachScreenshot', false);
        $path = $order->fresh()->customer_payment_reference_screenshot;
        $disk->assertExists($path);
        $this->get($download)->assertDownload('payment-reference.png');
        $this->postJson(route('customer.checkout.cancel', $parameters))->assertUnprocessable();
        $this->post($reference, ['reference' => 'REF123', 'screenshot' => $this->paymentScreenshot()], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame([$path], $disk->allFiles());

        $other = Customer::create(['name' => 'Other customer', 'is_active' => true]);
        $this->actingAs($other, 'customer')->get($download)->assertNotFound();
        $staff = Staff::create(['name' => 'Cashier', 'username' => 'proof.cashier', 'password' => 'password123', 'role' => 'Staff', 'is_active' => true]);
        $staffDownload = route('staff.orders.payment-screenshot', $order);
        $this->actingAs($staff, 'staff')->get(route('staff.orders.show', $order))->assertOk()->assertSee($staffDownload);
        $this->get($staffDownload)->assertDownload('payment-reference.png');
        $staff->update(['permissions' => ['pos']]);
        $this->get($staffDownload)->assertForbidden();
        $this->assertDatabaseCount('order_payments', 0);
    }

    private function paymentScreenshot(): UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRFAAAAAASUVORK5CYII=');

        return UploadedFile::fake()->createWithContent('payment.png', $png);
    }

    public function test_customer_can_cancel_only_their_pending_unpaid_order(): void
    {
        $product = $this->product();
        $this->postJson('/customer/checkout', $this->checkoutData($this->saveCart($product)))->assertOk();
        $order = Order::sole();
        $parameters = ['number' => $order->number];
        $cancel = route('customer.checkout.cancel', $parameters);
        $status = route('customer.checkout.order-status', $parameters);
        $this->get($status)->assertOk()->assertSee('aria-controls="cancel-order-dialog"', false)
            ->assertSee('id="cancel-order-dialog"', false)->assertSee('action="'.e($cancel).'"', false)
            ->assertSee('Keep order')->assertDontSee('return confirm(', false);
        $other = Customer::create(['name' => 'Other customer', 'is_active' => true]);
        $this->actingAs($other, 'customer')->postJson($cancel)->assertNotFound();
        $this->actingAs($this->customer, 'customer')->post($cancel)->assertRedirect($status);
        $this->get($status)->assertOk()->assertSee('Your order has been cancelled.')->assertDontSee('Cancel order')
            ->assertDontSee('id="cancel-order-dialog"', false);
        $this->postJson($cancel)->assertUnprocessable();
        $this->assertSame(0, $product->fresh()->reserved_stock);
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_scheduler_cancels_expired_online_orders_and_releases_products_and_consumables_once(): void
    {
        $this->freezeSecond();
        $product = $this->product();
        $consumable = Consumable::create(['name' => 'Mix Additive', 'unit' => 'L', 'stock' => 2.5, 'price' => 70, 'is_active' => true]);
        $cart = $this->putJson('/customer/cart', ['version' => 1, 'items' => [
            ['product_id' => $product->id, 'quantity' => 2],
            ['item_type' => 'consumable', 'item_id' => $consumable->id, 'quantity' => 0.75],
        ]])->assertOk()->json();
        $data = $this->checkoutData($cart, ['payment_method' => 'Online', 'items' => [
            ['product_id' => $product->id, 'quantity' => 2, 'expected_price' => 100.25],
            ['item_type' => 'consumable', 'item_id' => $consumable->id, 'quantity' => 0.75, 'expected_price' => 70],
        ]]);
        $this->postJson('/customer/checkout', $data)->assertOk();
        $order = Order::sole();
        $this->travelTo($order->payment_reference_due_at->copy()->subSecond());
        $this->artisan('orders:expire-payment-references')->expectsOutput('Cancelled 0 order(s) with expired payment references.')->assertSuccessful();
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertSame(2, $product->fresh()->reserved_stock);
        $this->assertEquals(2.5, $consumable->fresh()->stock);
        $this->assertEquals(0.75, $consumable->fresh()->reserved_stock);

        $this->travelTo($order->payment_reference_due_at);
        $this->artisan('orders:expire-payment-references')->expectsOutput('Cancelled 1 order(s) with expired payment references.')->assertSuccessful();
        $this->artisan('orders:expire-payment-references')->expectsOutput('Cancelled 0 order(s) with expired payment references.')->assertSuccessful();
        $this->assertSame('Cancelled', $order->fresh()->status);
        $this->assertNotNull($order->fresh()->payment_reference_expired_at);
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertSame(0, $product->fresh()->reserved_stock);
        $this->assertEquals(2.5, $consumable->fresh()->stock);
        $this->assertEquals(0, $consumable->fresh()->reserved_stock);
        $this->assertDatabaseCount('sales', 0);
        $this->getJson(route('customer.checkout.order-updates', ['number' => $order->number]))->assertOk()
            ->assertSee('payment reference deadline passed')->assertDontSee('Online payment details');
    }

    public function test_reference_at_the_deadline_triggers_cancellation_even_before_the_scheduler_runs(): void
    {
        $disk = Storage::fake('local');
        $product = $this->product();
        $this->postJson('/customer/checkout', $this->checkoutData($this->saveCart($product), ['payment_method' => 'Online']))->assertOk();
        $order = Order::sole();
        $this->travelTo($order->payment_reference_due_at);

        $this->post(route('customer.checkout.payment-reference', ['number' => $order->number]),
            ['reference' => 'LATE123', 'screenshot' => $this->paymentScreenshot()], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('reference');
        $this->assertSame('Cancelled', $order->fresh()->status);
        $this->assertNull($order->fresh()->customer_payment_reference);
        $this->assertSame([], $disk->allFiles());
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_staff_catalog_releases_expired_online_reservations_before_showing_availability(): void
    {
        $product = $this->product(['stock' => 2]);
        $this->postJson('/customer/checkout', $this->checkoutData($this->saveCart($product), ['payment_method' => 'Online']))->assertOk();
        $order = Order::sole();
        $staff = Staff::create(['name' => 'Cashier', 'username' => 'stock.cashier', 'password' => 'password123',
            'role' => 'Staff', 'is_active' => true]);

        $this->actingAs($staff, 'staff')->getJson(route('staff.catalog'))->assertOk()->assertJsonPath('0.stock', 2);
        $this->travelTo($order->payment_reference_due_at);
        $this->getJson(route('staff.catalog'))->assertOk()->assertJsonPath('0.stock', 2);
        $this->assertSame('Cancelled', $order->fresh()->status);
        $this->assertSame(2, $product->fresh()->stock);
        $this->assertSame(0, $product->fresh()->reserved_stock);
    }

    public function test_fully_requested_product_remains_in_stock_until_the_order_is_ready(): void
    {
        $product = $this->product(['name' => 'Boysen Roofgard B-2580 Chocolate Brown', 'stock' => 27, 'price' => 321]);
        $this->postJson(route('customer.checkout.store'), $this->checkoutData($this->saveCart($product, 27)))->assertOk();
        $order = Order::sole();
        $workflow = app(StaffOrderService::class);

        foreach (['Pending' => 27, 'Processing' => 27, 'Ready' => 0] as $status => $expectedStock) {
            if ($status !== 'Pending') {
                $workflow->changeStatus($order, $status, $order->fresh()->version);
            }
            $catalog = $this->get(route('customer.order'))->assertOk()->viewData('products');
            $this->assertSame($expectedStock, $catalog->sole()['variants'][0]['stock']);
            $this->assertSame($expectedStock, $product->fresh()->stock);
        }
        $this->assertSame('Out of Stock', $product->fresh()->status);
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
        $this->get(route('customer.checkout'))->assertOk()
            ->assertSee('type="checkbox" id="checkoutPrivacyAcknowledgment" name="privacy_acknowledged" required', false);
        $data = $this->checkoutData($this->saveCart($this->product()));
        foreach ([['date' => today()->toDateString()], ['time' => '03:00'], ['time' => '09:03'],
            ['name' => ''], ['phone' => ''], ['fulfillment' => 'delivery'], ['fulfillment' => 'invalid']] as $invalid) {
            $this->postJson('/customer/checkout', array_merge($data, $invalid))->assertUnprocessable();
        }
        $this->postJson('/customer/checkout', array_replace($data, ['privacy_acknowledged' => false]))
            ->assertUnprocessable()->assertJsonValidationErrors('privacy_acknowledged');
        unset($data['privacy_acknowledged']);
        $this->postJson('/customer/checkout', $data)->assertUnprocessable()->assertJsonValidationErrors('privacy_acknowledged');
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

    public function test_order_history_uses_short_numbers_and_keeps_filters_on_pagination_and_live_updates(): void
    {
        $other = Customer::create(['name' => 'Other', 'is_active' => true]);
        $attributes = [
            'customer_id' => $this->customer->id, 'customer_name' => $this->customer->name, 'staff_name' => 'Online order',
            'type' => 'Delivery', 'status' => 'Out for Delivery', 'payment_method' => 'Cash',
            'payment_status' => 'Paid', 'subtotal' => 100, 'total_amount' => 100, 'paid_amount' => 100,
            'placed_at' => '2026-11-28 12:00:00', 'scheduled_at' => '2026-11-29 08:00:00',
            'customer_received_at' => '2026-11-29 12:00:00',
        ];
        $legacy = Order::create($attributes + [
            'number' => 'ORD-20261128-01M8H7D5EQ4XE8EAQ4AY7G8C8F',
            'display_number' => 'ORD-20261128-01', 'request_key' => (string) Str::uuid(),
        ]);
        foreach (range(2, 11) as $sequence) {
            Order::create($attributes + ['number' => sprintf('ORD-20261128-%02d', $sequence), 'request_key' => (string) Str::uuid()]);
        }
        Order::create(array_replace($attributes, [
            'number' => 'ORD-20261128-12', 'request_key' => (string) Str::uuid(), 'customer_id' => $other->id,
        ]));
        Order::create(array_replace($attributes, [
            'number' => 'ORD-20261128-13', 'request_key' => (string) Str::uuid(), 'customer_received_at' => null,
        ]));
        Order::create(array_replace($attributes, [
            'number' => 'ORD-20261128-14', 'request_key' => (string) Str::uuid(), 'payment_status' => 'Partial', 'paid_amount' => 50,
        ]));
        Order::create(array_replace($attributes, [
            'number' => 'ORD-20261127-01', 'request_key' => (string) Str::uuid(), 'placed_at' => '2026-11-27 12:00:00',
        ]));

        $filters = ['status' => 'Delivered', 'payment_status' => 'Paid', 'from' => '2026-11-28', 'to' => '2026-11-28'];
        $list = 'customer.checkout.orders';
        $updates = 'customer.checkout.order-updates';
        $detail = 'customer.checkout.order-status';
        $shortLink = route($detail, ['number' => $legacy->display_number]);
        $this->get(route($list, $filters))->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->total() === 11 && $orders->count() === 10)
            ->assertSee(e(route($list, $filters + ['page' => 2])), false)
            ->assertSee(e(route($updates, $filters + ['page' => 1])), false);
        $this->get(route($list, $filters + ['page' => 2]))->assertOk()
            ->assertSee($shortLink)->assertDontSee($legacy->number)->assertDontSee('ORD-20261128-11');
        $this->getJson(route($updates, $filters + ['page' => 2]))->assertOk()->assertJsonPath('html',
            fn ($html) => str_contains($html, $shortLink) && !str_contains($html, 'ORD-20261128-11'));
        $this->get(route($list, ['search' => $legacy->display_number]))->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->total() === 1)->assertSee($shortLink);
        $this->get(route($list, ['search' => $legacy->number]))->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->total() === 1)->assertSee($shortLink);
        $this->get(route($list, ['status' => 'Out for Delivery']))->assertOk()
            ->assertSee('ORD-20261128-13')->assertDontSee($shortLink);
        $this->get(route($list, ['to' => '2026-11-27']))->assertOk()
            ->assertSee('ORD-20261127-01')->assertDontSee($shortLink);
        $this->get(route($list, ['status' => 'Cancelled']))->assertOk()->assertSee('No orders match these filters.');
        $this->get($shortLink)->assertOk()->assertSee($legacy->display_number)->assertDontSee($legacy->number);
        $this->get(route($detail, ['number' => $legacy->number]))->assertOk()->assertSee($legacy->display_number);
        $this->getJson(route($updates, ['number' => $legacy->display_number]))->assertOk();
        $this->actingAs($other, 'customer')->get($shortLink)->assertNotFound();
        $this->getJson(route($updates, ['number' => $legacy->display_number]))->assertNotFound();
    }

    public function test_customers_cannot_replay_another_customers_order(): void
    {
        $data = $this->checkoutData($this->saveCart($this->product()));
        $this->postJson('/customer/checkout', $data)->assertOk();
        $order = Order::sole();
        $other = Customer::create(['name' => 'Other', 'is_active' => true]);
        $this->actingAs($other, 'customer')->postJson('/customer/checkout', $data)->assertForbidden();
        $this->get(route('customer.checkout.orders'))->assertOk()->assertDontSee($order->number);
        $this->get(route('customer.checkout.order-status', ['number' => $order->number]))->assertNotFound();
        $this->getJson(route('customer.checkout.order-updates'))->assertOk()->assertDontSee($order->number);
        $this->getJson(route('customer.checkout.order-updates', ['number' => $order->number]))->assertNotFound();
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_customer_endpoints_require_customer_authentication(): void
    {
        $product = $this->product();
        auth('customer')->logout();
        config(['customer.evaluation_mode' => true]);
        $this->get('/login/customer?evaluation=1')->assertOk()
            ->assertSee('Make your first purchase at the store.')
            ->assertDontSee('Continue as evaluation visitor');
        $this->get('/customer/home')->assertRedirect(route('home'));
        $this->get(route('storefront.order'))->assertOk()
            ->assertViewHas('customerCart', ['items' => []])
            ->assertViewHas('products', fn ($products) => $products[0]['variants'][0]['id'] === $product->id)
            ->assertSee('id="checkoutLoginDialog"', false)
            ->assertSee('Please use your TMTA customer account to continue.')
            ->assertSee('please visit our physical store to make your first purchase.');
        $this->getJson('/customer/order')->assertUnauthorized();
        $this->putJson(route('customer.order.cart.update'), ['version' => 1, 'items' => []])->assertUnauthorized();
        $this->putJson('/customer/cart', ['version' => 1, 'items' => []])->assertUnauthorized();
        $this->postJson('/customer/checkout', [])->assertUnauthorized();
        $this->postJson(route('customer.checkout.address-suggestions'), ['query' => 'Silang'])->assertUnauthorized();
        $this->getJson('/customer/orders')->assertUnauthorized();
        $this->getJson(route('customer.checkout.order-updates'))->assertUnauthorized();
        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseCount('customer_carts', 0);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_evaluation_cleanup_deletes_visitor_carts_and_preserves_orders_and_real_customers(): void
    {
        $visitor = Customer::create(['name' => 'Evaluation Visitor', 'is_active' => true]);
        $account = Customer::create([
            'name' => 'Evaluation Visitor', 'username' => 'named.customer', 'password' => 'password123',
        ]);
        $contact = Customer::create(['name' => 'Walk-in Customer']);
        $this->actingAs($visitor, 'customer');
        $this->saveCart($this->product());
        $order = Order::create([
            'number' => 'VISITOR-ORDER', 'request_key' => (string) Str::uuid(), 'customer_id' => $visitor->id,
            'staff_name' => 'Customer order', 'type' => 'Pickup', 'status' => 'Completed',
            'subtotal' => 100, 'total_amount' => 100,
        ]);

        (require database_path('migrations/2026_11_26_000001_remove_evaluation_visitors.php'))->up();

        $this->assertModelMissing($visitor);
        $this->assertDatabaseMissing('customer_carts', ['customer_id' => $visitor->id]);
        $this->assertModelExists($account);
        $this->assertModelExists($contact);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'customer_id' => null, 'status' => 'Completed']);
    }
}
