<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Consumable;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductWarehouseStock;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\Staff;
use App\Models\StockIn;
use App\Models\SuperAdmin;
use App\Support\ModuleAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AuthenticationTestCase;

class ModulePermissionsTest extends AuthenticationTestCase
{
    public function test_public_storefront_preserves_account_permissions_and_protects_checkout(): void
    {
        $this->get('/')->assertOk()->assertViewIs('customer.home');
        $this->get(route('customer.home'))->assertRedirect(route('home'));
        $search = ['search' => 'steel'];
        $this->get(route('customer.order', $search))->assertRedirect(route('storefront.order', $search));
        $this->get(route('customer.more'))->assertRedirect(route('storefront.more'));
        $this->get(route('storefront.order', $search))->assertOk()->assertViewIs('customer.order');
        $this->get(route('storefront.more'))->assertOk()->assertViewIs('customer.more');
        foreach (['customer.cart', 'customer.checkout', 'customer.checkout.orders'] as $route) {
            $this->get(route($route))->assertRedirect(route('login'));
        }

        $this->actingAs($this->account('customer', ['dashboard']), 'customer');
        $this->get('/')->assertOk()->assertViewIs('customer.home')
            ->assertDontSee('class="storefront-search"', false)
            ->assertDontSee('href="'.route('customer.order').'"', false);
        $this->get(route('customer.home'))->assertForbidden();
        $this->get(route('customer.order'))->assertForbidden();
        $this->get(route('customer.more'))->assertForbidden();
        $this->followingRedirects()->get(route('storefront.order', $search))->assertForbidden();
        $this->followingRedirects()->get(route('storefront.more'))->assertForbidden();
    }

    public function test_restricted_admin_cannot_create_an_admin_with_broader_permissions(): void
    {
        $creator = $this->account('admin', ['accounts']);
        $this->actingAs($creator, 'admin')->post('/users', [
            'role' => 'Admin', 'name' => 'New Admin', 'username' => 'restricted.child',
            'email' => 'child@example.test', 'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertSessionHasNoErrors();
        $created = Admin::where('username', 'restricted.child')->sole();
        $this->assertSame(['accounts'], $created->permissions);
        $this->assertSame(['accounts'], $creator->fresh()->permissions);
        $this->actingAs($created, 'admin')->get('/add-account')->assertOk();
        $this->get('/settings')->assertForbidden();
        $this->postJson('/products/store', [])->assertForbidden();
    }

    public function test_admin_settings_keeps_profile_and_store_info_without_the_removed_tabs(): void
    {
        $this->actingAs($this->account('admin', ['settings']), 'admin');

        $this->get(route('settings'))->assertOk()
            ->assertSee('data-tab="profile"', false)
            ->assertSee('data-tab="store"', false)
            ->assertDontSee('Business Rules')
            ->assertDontSee('Maintenance')
            ->assertSee('action="'.route('settings.store.update').'"', false);
    }

    public function test_product_suggestions_use_the_permissions_of_their_search_pages(): void
    {
        Product::create(['name' => 'Boysen Flatwall Enamel White B-800', 'category' => 'Paint', 'stock' => 10, 'price' => 200]);
        $search = ['search' => 'b-800 boys'];
        $expected = ['items' => [['name' => 'Boysen Flatwall Enamel White B-800', 'category' => 'Paint']]];
        $scopes = [
            ['admin', 'products', 'products.product-suggestions'],
            ['admin', 'inventory', 'inventory.product-suggestions'],
            ['staff', 'pos', 'pos.product-suggestions'],
            ['staff', 'inventory', 'staff.inventory.product-suggestions'],
            ['customer', 'order', 'customer.order.product-suggestions'],
        ];

        $this->getJson(route('storefront.product-suggestions', $search))->assertOk()->assertExactJson($expected);
        foreach ($scopes as [, , $route]) {
            $this->getJson(route($route, $search))->assertUnauthorized();
        }
        foreach ($scopes as [$role, $module, $route]) {
            $allowed = $this->account($role, [$module]);
            $this->actingAs($allowed, $role)->getJson(route($route, $search))->assertOk()->assertExactJson($expected);
            $this->actingAs($this->account($role, []), $role)->getJson(route($route, $search))->assertForbidden();
        }
        $this->getJson(route('storefront.product-suggestions', $search))->assertForbidden();
    }

    public function test_staff_delivery_address_suggestions_use_pos_permissions(): void
    {
        Http::fake(['*' => Http::response(['features' => [
            ['properties' => ['name' => 'Aguinaldo Highway', 'city' => 'Silang', 'state' => 'Cavite', 'countrycode' => 'PH']],
        ]])]);
        $lookup = route('pos.address-suggestions');
        $search = ['query' => 'Agui Silang'];

        $this->postJson($lookup, $search)->assertUnauthorized();
        $this->actingAs($this->account('staff', ['orders']), 'staff');
        $this->get(route('pos'))->assertForbidden();
        $this->postJson($lookup, $search)->assertForbidden();
        Http::assertNothingSent();

        $this->actingAs($this->account('staff', ['pos']), 'staff');
        $this->get(route('pos'))->assertOk()->assertSee('aria-controls="deliveryAddressSuggestions"', false)->assertSee($lookup);
        $this->postJson($lookup, ['query' => 'Ag'])->assertUnprocessable()->assertJsonValidationErrors('query');
        $this->postJson($lookup, $search)->assertOk()
            ->assertExactJson(['addresses' => ['Aguinaldo Highway, Silang, Cavite']]);
        Http::assertSentCount(1);
    }

    public function test_dashboard_record_links_open_the_selected_product_and_receipt_with_module_access(): void
    {
        $product = Product::create(['name' => 'Stock Alert Block', 'category' => 'Masonry', 'stock' => 0, 'price' => 30]);
        Product::create(['name' => 'Stock Alert Block XL', 'category' => 'Masonry', 'stock' => 2, 'price' => 40]);

        $saleFields = ['staff_name' => 'Cashier', 'qty' => 1, 'total_amount' => 30, 'status' => 'Pending'];
        $sale = Sale::create($saleFields + ['receipt_no' => 'DASH-10', 'item_name' => 'Block']);
        $otherLine = Sale::create($saleFields + ['receipt_no' => 'DASH-10', 'item_name' => 'Cement']);
        Sale::create($saleFields + ['receipt_no' => 'DASH-100', 'item_name' => 'Sand']);

        $inventoryUrl = route('inventory.management', ['product_id' => $product->id]);
        $salesUrl = route('sales', ['sale_id' => $otherLine->id]);
        $inventoryLink = 'href="'.$inventoryUrl.'#inventory-products"';
        $salesLink = 'href="'.$salesUrl.'#sales-transactions"';

        $this->actingAs($this->account('admin', ['dashboard', 'inventory', 'sales']), 'admin');
        $this->get(route('dashboard'))->assertOk()->assertSee($inventoryLink, false)->assertSee($salesLink, false);

        $inventory = $this->get($inventoryUrl)->assertOk()->assertSee('Show all products');
        $this->assertSame([$product->id], $inventory['products']->pluck('id')->all());

        $sales = $this->get($salesUrl)->assertOk()->assertSee('id="selected-receipt"', false)->assertSee('Show all transactions');
        $this->assertSame(['DASH-10'], $sales['groupedSales']->keys()->all());
        $this->assertEqualsCanonicalizing([$sale->id, $otherLine->id], $sales['groupedSales']['DASH-10']->modelKeys());

        $this->actingAs($this->account('admin', ['dashboard']), 'admin');
        $this->get(route('dashboard'))->assertOk()->assertDontSee($inventoryLink, false)->assertDontSee($salesLink, false);
        $this->get($inventoryUrl)->assertForbidden();
        $this->get($salesUrl)->assertForbidden();
    }

    public function test_inventory_product_links_open_the_exact_product_management_record_with_access(): void
    {
        $fields = ['name' => 'Inventory Link Sand', 'category' => 'Aggregates', 'stock' => 10, 'price' => 25];
        $first = Product::create($fields);
        $duplicate = Product::create($fields);
        $other = Product::create(array_replace($fields, ['name' => 'Inventory Link Gravel']));

        $this->actingAs($this->account('admin', ['inventory', 'products']), 'admin');
        $inventory = $this->get(route('inventory.management'))->assertOk()->assertSee('View 2 records');
        foreach ([$first, $duplicate, $other] as $product) {
            $url = route('product.management', ['product_id' => $product->id]);
            $inventory->assertSee('href="'.$url.'#productTable"', false);
            $this->get($url)->assertOk()->assertSee('Show all products')
                ->assertViewHas('products', fn ($products) => $products->pluck('id')->all() === [$product->id]);
        }

        $this->actingAs($this->account('admin', ['inventory']), 'admin');
        $this->get(route('inventory.management'))->assertOk()->assertSee($first->name)
            ->assertDontSee('class="inventory-product-link"', false);
        $this->get(route('product.management', ['product_id' => $first->id]))->assertForbidden();
    }

    public function test_inventory_archive_links_open_the_archived_record_with_both_module_permissions(): void
    {
        $product = Product::create(['name' => 'Linked Archived Wood', 'category' => 'Lumber & Boards', 'stock' => 10, 'price' => 30]);
        $product->delete();
        $inventory = route('inventory.management');
        $destination = route('product.management', ['product_id' => $product->id]);
        $link = 'href="'.$destination.'#productTable"';
        $restore = route('inventory.products.restore', $product->id);
        $changes = ['id' => $product->id, 'name' => $product->name, 'category' => $product->category,
            'stock' => 10, 'stock_unit' => 'item', 'price' => 45];

        $this->actingAs($this->account('admin', ['inventory', 'products']), 'admin');
        $this->get($inventory)->assertOk()->assertSee($link, false);
        $this->get(route('product.management'))->assertOk()->assertDontSee($product->name);
        $this->get($destination)->assertOk()->assertSee($product->name)->assertSee('>Archived</span>', false)
            ->assertSee('action="'.$restore.'"', false)->assertSee('data-product=', false)
            ->assertDontSee('action="'.route('products.delete', $product->id).'"', false);
        $this->from($destination)->post(route('products.store'), array_replace($changes, ['price' => 'invalid']))
            ->assertSessionHasErrors('price')->assertRedirect($destination);
        $this->get($destination)->assertOk()
            ->assertViewHas('editingProduct', fn (?Product $editing) => $editing?->id === $product->id && $editing->trashed());
        $this->post(route('products.store'), $changes)->assertSessionHasNoErrors()->assertRedirect($destination.'#productTable');
        $this->assertEquals(45, Product::onlyTrashed()->findOrFail($product->id)->price);
        $this->get($destination)->assertOk()->assertSee('>Archived</span>', false);
        $this->patch($restore)->assertRedirect($inventory);
        $this->get($destination)->assertOk()->assertSee($product->name)->assertSee('data-product=', false)
            ->assertDontSee('>Archived</span>', false);
        $product->fresh()->delete();

        $this->actingAs($this->account('admin', ['inventory']), 'admin');
        $this->get($inventory)->assertOk()->assertSee($product->name)->assertDontSee($link, false);
        $this->get($destination)->assertForbidden();
        $this->postJson(route('products.store'), $changes)->assertForbidden();

        $this->actingAs($this->account('admin', ['products']), 'admin');
        $this->get($destination)->assertOk()->assertDontSee($product->name);
        $this->postJson(route('products.store'), array_replace($changes, ['price' => 50]))->assertNotFound();
        $this->assertEquals(45, Product::onlyTrashed()->findOrFail($product->id)->price);
        $this->patch($restore)->assertForbidden();
    }

    public function test_inventory_reorder_prefills_purchase_orders_and_keeps_receiving_in_the_toolbar(): void
    {
        $low = Product::create(['name' => 'Low stock cement', 'category' => 'Materials', 'stock' => 2, 'price' => 30]);
        $available = Product::create(['name' => 'Available cement', 'category' => 'Materials', 'stock' => 20, 'price' => 30]);
        $inventoryUrl = route('inventory.management');

        $this->actingAs($this->account('admin', ['inventory', 'purchase_orders']), 'admin');
        $inventory = $this->get($inventoryUrl)->assertOk()->assertSee('Receive Stock')
            ->assertDontSee('data-open-receive=', false)->assertDontSee('Repurchase');
        foreach ([$low, $available] as $product) {
            $destination = route('purchase.order', ['product_id' => $product->id]);
            $this->assertSame(1, substr_count($inventory->getContent(), 'href="'.$destination.'"'));
            $this->get($destination)->assertOk()->assertSee('const reorderProductId = '.$product->id.';', false);
        }

        $this->actingAs($this->account('admin', ['inventory']), 'admin');
        $this->get($inventoryUrl)->assertOk()->assertSee('Receive Stock')->assertDontSee('inventory-reorder-btn');
        $this->get(route('purchase.order', ['product_id' => $low->id]))->assertForbidden();
    }

    public function test_admin_creation_preserves_full_access_when_the_creator_has_full_access(): void
    {
        $this->actingAs($this->account('admin'), 'admin')->post('/users', [
            'role' => 'Admin', 'name' => 'New Admin', 'username' => 'full.child',
            'email' => 'child@example.test', 'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertSessionHasNoErrors();
        $this->assertSame(array_keys(ModuleAccess::catalog('admin')), Admin::where('username', 'full.child')->sole()->permissions);
    }

    public function test_receipt_templates_use_existing_permissions_for_library_samples_and_documents(): void
    {
        $order = Order::create(['number' => 'RECEIPT-PERM-1', 'request_key' => (string) Str::uuid(),
            'staff_name' => 'Cashier', 'type' => 'Walk-in', 'status' => 'Pending', 'subtotal' => 100, 'total_amount' => 100]);
        $sale = Sale::create(['receipt_no' => 'LEGACY-PERM', 'staff_name' => 'Cashier', 'item_name' => 'Item', 'qty' => 1,
            'total_amount' => 100, 'paid_amount' => 100, 'status' => 'Completed']);
        foreach (['staff.receipts', 'sales.receipts'] as $prefix) {
            $this->getJson(route($prefix.'.index'))->assertUnauthorized();
            $this->getJson(route($prefix.'.print', $order))->assertUnauthorized();
            $this->getJson(route($prefix.'.legacy', ['receipt' => $sale->receipt_no]))->assertUnauthorized();
            $this->getJson(route($prefix.'.sample', 'cash-sale'))->assertUnauthorized();
            $this->getJson(route($prefix.'.show', ['order' => $order, 'template' => 'invoice-preview']))->assertUnauthorized();
        }
        foreach ([['staff', ['pos']], ['staff', ['orders']], ['staff', ['transactions']], ['admin', ['sales']]] as [$role, $permissions]) {
            $account = $this->account($role, $permissions);
            $prefix = $role === 'admin' ? 'sales.receipts' : 'staff.receipts';
            $this->actingAs($account, $role)->get(route($prefix.'.index'))->assertOk()->assertSee('Receipt Templates');
            $this->get(route($prefix.'.sample', 'cash-sale'))->assertOk();
            $this->get(route($prefix.'.print', $order))->assertRedirect(route($prefix.'.show', ['order' => $order, 'template' => 'charge-sale', 'print' => 1]));
            $this->get(route($prefix.'.legacy', ['receipt' => $sale->receipt_no]))->assertOk();
            $this->get(route($prefix.'.show', ['order' => $order, 'template' => 'invoice-preview']))->assertOk();
            if ($role === 'staff') {
                $this->get(route('staff.orders.show', $order))->assertOk()->assertSee('href="'.route('staff.receipts.print', $order).'"', false);
                if ($permissions !== ['orders']) {
                    $this->post(route('staff.orders.payment', $order), [])->assertForbidden();
                }
            }
            $this->assertSame($permissions, $account->fresh()->permissions);
        }
        foreach (['staff', 'admin'] as $role) {
            $account = $this->account($role, ['dashboard']);
            $prefix = $role === 'admin' ? 'sales.receipts' : 'staff.receipts';
            $this->actingAs($account, $role)->get(route($prefix.'.index'))->assertForbidden();
            $this->get(route($prefix.'.sample', 'cash-sale'))->assertForbidden();
            $this->get(route($prefix.'.print', $order))->assertForbidden();
            $this->get(route($prefix.'.legacy', ['receipt' => $sale->receipt_no]))->assertForbidden();
            $this->get(route($prefix.'.show', ['order' => $order, 'template' => 'invoice-preview']))->assertForbidden();
            $this->assertSame(['dashboard'], $account->fresh()->permissions);
        }
    }

    public function test_manual_delivery_uses_pos_permission_and_the_old_lookup_is_removed(): void
    {
        $this->assertFalse(Route::has('delivery-zone.lookup'));
        $this->postJson('/delivery-zone/lookup', ['address' => 'Silang, Cavite'])->assertNotFound();

        foreach ([['pos'], ['sales'], null] as $permissions) {
            $staff = $this->account('staff', $permissions);
            $this->actingAs($staff, 'staff')->get(route('pos'))->assertOk()
                ->assertSee('id="deliveryAddress"', false)
                ->assertSee('id="deliveryFee"', false)
                ->assertDontSee('data-address-map-preview', false);
            $this->postJson('/delivery-zone/lookup', ['address' => 'Silang, Cavite'])->assertNotFound();
            $this->assertSame($permissions, $staff->fresh()->permissions);
        }

        foreach ([['dashboard'], ['orders'], ['transactions'], []] as $permissions) {
            $staff = $this->account('staff', $permissions);
            $this->actingAs($staff, 'staff')->get(route('pos'))->assertForbidden();
            $this->assertSame($permissions, $staff->fresh()->permissions);
        }
        $this->assertSame(config('modules.staff'), ModuleAccess::catalog('staff'));
        $patterns = array_merge(...array_column(config('modules.staff'), 'routes'));
        foreach (Route::getRoutes() as $route) {
            if (in_array('auth:staff', $route->gatherMiddleware(), true) && $route->getName() !== 'staff.access') {
                $this->assertContains('module.access:staff', $route->gatherMiddleware());
                $this->assertTrue(Str::is($patterns, $route->getName()), $route->getName());
            }
        }
    }

    public function test_product_image_upload_uses_the_existing_products_permission(): void
    {
        Storage::fake('public');
        $image = fn () => UploadedFile::fake()->createWithContent('product.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
        $product = Product::create(['name' => 'Hammer', 'category' => 'Tools', 'stock' => 10,
            'stock_unit' => 'piece', 'price' => 100]);
        $data = ['id' => $product->id, 'name' => $product->name, 'category' => $product->category,
            'stock' => 10, 'stock_unit' => 'piece', 'price' => 100];
        $denied = $this->account('admin', ['dashboard']);
        $this->actingAs($denied, 'admin')->get(route('product.management'))->assertForbidden();
        $this->post(route('products.store'), $data + ['image' => $image()])->assertForbidden();
        $this->assertNull($product->fresh()->image_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(['dashboard'], $denied->fresh()->permissions);

        $allowed = $this->account('admin', ['products']);
        $this->actingAs($allowed, 'admin')->get(route('product.management'))->assertOk()->assertSee('Insert Image');
        $this->postJson(route('products.import'), [])->assertUnprocessable();
        $this->post(route('products.store'), $data + ['image' => $image()])->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists($product->fresh()->image_path);
        $this->assertSame(['products'], $allowed->fresh()->permissions);
    }

    private function account(string $role, ?array $permissions = null)
    {
        $class = match ($role) {
            'admin' => Admin::class,
            'staff' => Staff::class,
            'customer' => Customer::class,
            'superadmin' => SuperAdmin::class,
        };
        $data = ['name' => 'Permission Test', 'username' => $role.Str::random(8),
            'password' => 'password123', 'is_active' => true, 'permissions' => $permissions];
        $data[$role === 'staff' ? 'role' : 'email'] = $role === 'staff' ? 'Staff' : Str::random(8).'@example.test';

        return $class::create($data);
    }

    public static function roles(): array
    {
        return [['admin'], ['staff'], ['customer']];
    }

    private function registerDiscoveredModule(string $role): void
    {
        Route::middleware(['web', 'auth:'.$role, 'module.access:'.$role])->group(function () use ($role) {
            // Register actions first to ensure discovery does not depend on order.
            Route::post('/'.$role.'/delivery-plans', fn () => 'Saved')->name($role.'.delivery_plans.store');
            Route::get('/'.$role.'/delivery-plans/{plan}', fn () => 'Detail')->name($role.'.delivery_plans.show');
            Route::get('/'.$role.'/delivery-plans', fn () => 'Delivery Plans')->name($role.'.delivery_plans.index');
        });
        Route::getRoutes()->refreshNameLookups();
    }

    #[DataProvider('roles')]
    public function test_new_route_modules_appear_in_both_superadmin_forms_and_can_be_assigned(string $role): void
    {
        $user = $this->account($role, ['dashboard']);
        $this->registerDiscoveredModule($role);
        $response = $this->actingAs($this->account('superadmin'), 'superadmin')
            ->get('/superadmin/system-users')->assertOk()->assertSee('Delivery Plans');

        $catalog = $response->viewData('moduleCatalog');
        $this->assertSame($role.'.delivery_plans.index', $catalog[$role]['delivery_plans']['route']);
        $this->assertSame(2, substr_count($response->getContent(), 'value="delivery_plans"'));
        foreach (array_diff(['admin', 'staff', 'customer'], [$role]) as $otherRole) {
            $this->assertArrayNotHasKey('delivery_plans', $catalog[$otherRole]);
        }
        $this->assertSame(['dashboard'], $user->fresh()->permissions);
        $this->assertSame(['dashboard'], ModuleAccess::permissions($user, $role));
        $this->assertSame([], ModuleAccess::permissions($this->account($role, []), $role));
        $this->assertContains('delivery_plans', ModuleAccess::permissions($this->account($role), $role));

        $this->put('/superadmin/system-users/permissions', [
            'role_key' => $role, 'id' => $user->id, 'permissions' => ['dashboard', 'delivery_plans'],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['dashboard', 'delivery_plans'], $user->fresh()->permissions);

        $this->post('/superadmin/system-users', [
            'role' => ucfirst($role), 'name' => 'New Module Account', 'username' => 'discovery.'.$role,
            'email' => 'discovery@example.test', 'password' => 'password123', 'password_confirmation' => 'password123',
            'permissions' => ['delivery_plans'],
        ])->assertSessionHasNoErrors();
        $created = Auth::guard($role)->getProvider()->retrieveByCredentials(['username' => 'discovery.'.$role]);
        $this->assertSame(['delivery_plans'], $created->permissions);
    }

    #[DataProvider('roles')]
    public function test_discovered_modules_gate_navigation_pages_and_writes(string $role): void
    {
        $this->registerDiscoveredModule($role);
        $navigation = match ($role) {
            'admin' => 'partials.workspace.module-links',
            'staff' => 'staff.partials.sidebar',
            'customer' => 'customer.partials.navigation',
        };
        $this->actingAs($this->account($role, ['delivery_plans']), $role);
        $this->get('/'.$role.'/delivery-plans')->assertOk();
        $this->get('/'.$role.'/delivery-plans/1')->assertOk();
        $this->postJson('/'.$role.'/delivery-plans')->assertOk();
        $this->view($navigation)->assertSee('Delivery Plans')
            ->assertSee('href="'.route($role.'.delivery_plans.index').'"', false);
        if ($role !== 'customer') {
            $this->view($navigation)->assertSee('fa-solid fa-layer-group', false);
        }

        $this->actingAs($this->account($role, ['dashboard']), $role);
        $this->get('/'.$role.'/delivery-plans')->assertForbidden();
        $this->get('/'.$role.'/delivery-plans/1')->assertForbidden();
        $this->postJson('/'.$role.'/delivery-plans')->assertForbidden();
        $this->view($navigation)->assertDontSee('Delivery Plans');
    }

    public function test_discovery_preserves_explicit_catalog_definitions_and_subfeatures(): void
    {
        $this->registerDiscoveredModule('admin');
        config(['modules.admin.dispatch' => [
            'label' => 'Dispatch Center', 'route' => 'admin.delivery_plans.index',
            'routes' => ['admin.delivery_plans.*'],
        ]]);
        Route::get('/pos/review', fn () => 'Order review')
            ->middleware(['auth:staff', 'module.access:staff'])->name('pos.review');
        Route::getRoutes()->refreshNameLookups();

        $this->assertSame(config('modules.admin'), ModuleAccess::catalog('admin'));
        $this->assertSame(config('modules.staff'), ModuleAccess::catalog('staff'));
        $this->actingAs($this->account('staff', ['pos']), 'staff');
        $this->get('/pos/review')->assertOk();
        $this->actingAs($this->account('staff', ['inventory']), 'staff');
        $this->get('/pos/review')->assertForbidden();
    }

    public function test_discovery_works_with_laravels_compiled_route_collection(): void
    {
        foreach (['admin', 'staff', 'customer'] as $role) {
            $this->registerDiscoveredModule($role);
        }
        $expected = ModuleAccess::catalogs();
        Route::setCompiledRoutes(Route::getRoutes()->compile());

        $this->assertSame($expected, ModuleAccess::catalogs());
        $this->actingAs($this->account('superadmin'), 'superadmin')
            ->get('/superadmin/system-users')->assertOk()->assertSee('Delivery Plans');
    }

    public function test_discovery_ignores_unprotected_routes_and_families_without_landing_pages(): void
    {
        Route::get('/public-tools', fn () => 'Public')->name('admin.public_tools');
        Route::get('/auth-only', fn () => 'Auth')->middleware('auth:admin')->name('admin.auth_only');
        Route::get('/module-only', fn () => 'Module')->middleware('module.access:admin')->name('admin.module_only');
        Route::middleware(['auth:admin', 'module.access:admin'])->group(function () {
            Route::post('/write-only', fn () => 'Write')->name('admin.write_only.store');
            Route::get('/details/{id}', fn () => 'Detail')->name('admin.details.index');
            Route::get('/unnamed', fn () => 'Unnamed');
            Route::get('/tools', fn () => 'Tools')->name('tools');
            Route::post('/tools', fn () => 'Saved')->name('tools.store');
        });
        Route::get('/public-tools-export', fn () => 'Public export')->name('tools.export');
        Route::getRoutes()->refreshNameLookups();

        $catalog = ModuleAccess::catalog('admin');
        $this->assertSame(['tools'], array_values(array_diff(array_keys($catalog), array_keys(config('modules.admin')))));
        $this->assertSame(['tools', 'tools.store'], $catalog['tools']['routes']);
        $this->assertSame('Tools', $catalog['tools']['label']);
        $this->assertSame([], ModuleAccess::catalog('superadmin'));
    }

    public function test_consumable_actions_belong_to_inventory_permission(): void
    {
        $this->actingAs($this->account('admin', ['inventory']), 'admin');
        foreach (['store', 'update', 'toggle-status', 'delete'] as $action) {
            $this->assertTrue(ModuleAccess::allowsRoute('admin', 'consumables.'.$action));
        }
        $this->postJson('/inventory-management/consumables', [])->assertUnprocessable();
        $this->actingAs($this->account('admin', ['reports']), 'admin');
        $this->postJson('/inventory-management/consumables', [])->assertForbidden();
        $this->putJson('/inventory-management/consumables/1', [])->assertForbidden();
        $this->patchJson('/inventory-management/consumables/1/toggle-status')->assertForbidden();
        $this->deleteJson('/inventory-management/consumables/1')->assertForbidden();
    }

    public function test_editor_explains_consumables_access_under_inventory(): void
    {
        $admin = $this->account('admin', ['inventory']);
        $response = $this->actingAs($this->account('superadmin'), 'superadmin')
            ->get('/superadmin/system-users')->assertOk()
            ->assertSee('Includes Consumables: add, edit, activate, deactivate, and delete.');
        $catalog = $response->viewData('moduleCatalog')['admin'];
        $this->assertContains('consumables.*', $catalog['inventory']['routes']);
        $this->assertArrayNotHasKey('consumables', $catalog);
        $this->assertSame(['inventory'], $admin->fresh()->permissions);
    }

    public function test_stock_loss_recording_uses_inventory_permission(): void
    {
        $loss = route('inventory.losses.store');
        $this->postJson($loss)->assertUnauthorized();
        $this->actingAs($this->account('admin', ['reports']), 'admin');
        $this->get(route('reports'))->assertOk()->assertSee('Inventory losses');
        $this->postJson($loss)->assertForbidden();

        $this->actingAs($this->account('admin', ['inventory']), 'admin');
        $this->assertTrue(ModuleAccess::allowsRoute('admin', 'inventory.losses.store'));
        $this->get(route('inventory.management'))->assertOk()->assertSee('Record stock loss');
        $this->postJson($loss)->assertUnprocessable();
        $this->getJson(route('reports'))->assertForbidden();
    }

    public function test_inventory_permission_allows_the_complete_consumables_workflow(): void
    {
        $this->actingAs($this->account('admin', ['inventory']), 'admin');
        $this->get(route('inventory.management'))
            ->assertOk()
            ->assertDontSee('Manage Consumables')
            ->assertSee('No consumables added yet.')
            ->assertSee('data-add-consumable', false)
            ->assertSee('Cubic Feet (ft³)')
            ->assertSee('Feet (ft)')
            ->assertSee('Truck Load Price (optional)')
            ->assertSee('Units per Truck Load')
            ->assertSee("document.getElementById('consumable_unit').addEventListener('input', updateConsumableUnitLabels)", false);
        $this->postJson(route('inventory.warehouse.transfer'), [])->assertUnprocessable();
        $data = ['name' => 'Permission Test Consumable', 'category' => 'Supplies', 'unit' => 'ft3',
            'stock' => 20, 'minimum_stock' => 5, 'price' => 10, 'truck_load_price' => 1250,
            'truck_load_quantity' => 100];
        $this->post(route('consumables.store'), $data)
            ->assertSessionHasNoErrors()->assertRedirect(route('inventory.management'));
        $consumable = Consumable::where('name', $data['name'])->firstOrFail();
        $this->assertSame('ft3', $consumable->unit);
        $this->assertSame('1250.00', $consumable->truck_load_price);
        $this->assertSame('100.000', $consumable->truck_load_quantity);
        $this->get(route('inventory.management'))->assertOk()
            ->assertDontSee('Manage Consumables')
            ->assertSee('data-add-consumable', false)
            ->assertSee('aria-label="Edit '.$consumable->name.'"', false)
            ->assertSee('aria-label="Deactivate '.$consumable->name.'"', false)
            ->assertSee('aria-label="Delete '.$consumable->name.'"', false);

        $this->put(route('consumables.update', $consumable), array_merge($data, [
            'stock' => 30, 'truck_load_price' => null, 'truck_load_quantity' => null,
        ]))
            ->assertSessionHasNoErrors()->assertRedirect(route('inventory.management'));
        $this->assertEquals(30, $consumable->fresh()->stock);
        $this->assertNull($consumable->fresh()->truck_load_price);
        $this->assertNull($consumable->fresh()->truck_load_quantity);
        $this->patch(route('consumables.toggle-status', $consumable))->assertRedirect(route('inventory.management'));
        $this->assertFalse($consumable->fresh()->is_active);
        $this->patch(route('consumables.toggle-status', $consumable))->assertRedirect(route('inventory.management'));
        $this->assertTrue($consumable->fresh()->is_active);

        $this->actingAs($this->account('admin', ['reports']), 'admin');
        $this->putJson(route('consumables.update', $consumable), array_merge($data, ['stock' => 99]))->assertForbidden();
        $this->patchJson(route('consumables.toggle-status', $consumable))->assertForbidden();
        $this->deleteJson(route('consumables.delete', $consumable))->assertForbidden();
        $this->assertEquals(30, $consumable->fresh()->stock);
        $this->assertTrue($consumable->fresh()->is_active);

        $this->actingAs($this->account('admin', ['inventory']), 'admin');
        $this->delete(route('consumables.delete', $consumable))->assertRedirect(route('inventory.management'));
        $this->assertDatabaseMissing('consumables', ['id' => $consumable->id]);
    }

    public function test_inventory_archive_is_restorable_and_preserves_stock_and_history(): void
    {
        $product = Product::create(['name' => 'Archive Test Sand', 'category' => 'Aggregates', 'stock' => 12, 'stock_unit' => 'bag', 'price' => 25]);
        ProductWarehouseStock::create(['product_id' => $product->id, 'quantity' => 8]);
        StockIn::create(['product_id' => $product->id, 'quantity' => 12, 'supplier' => 'Test Supplier', 'po_number' => 'PO-TEST', 'received_at' => now()]);
        $archive = route('inventory.products.archive', $product->id);
        $restore = route('inventory.products.restore', $product->id);
        $inventory = route('inventory.management');

        $this->actingAs($this->account('admin', ['products']), 'admin');
        $this->patchJson($archive)->assertForbidden();
        $this->patchJson($restore)->assertForbidden();

        $this->actingAs($this->account('admin', ['inventory', 'purchase_orders']), 'admin');
        $this->get($inventory)->assertOk()->assertSee('Archive '.$product->name)->assertSee('No archived products.');
        $this->patch($archive)->assertRedirect($inventory);
        $this->patch($archive)->assertRedirect($inventory);

        $this->assertNull(Product::find($product->id));
        $this->assertEquals(12, Product::onlyTrashed()->findOrFail($product->id)->stock);
        $this->get($inventory)->assertOk()
            ->assertViewHas('products', fn ($products) => $products->isEmpty())
            ->assertViewHas('warehouseStocks', fn ($stocks) => $stocks->isEmpty())
            ->assertViewHas('stockIns', fn ($stockIns) => $stockIns->first()->product->name === $product->name)
            ->assertSee('Restore '.$product->name);
        $this->get(route('storefront.order'))->assertOk()->assertDontSee($product->name);
        $this->postJson(route('purchase.order.store'), ['supplier' => 'Test Supplier', 'products' => [[
            'product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10,
        ]]])->assertUnprocessable()->assertJsonValidationErrors('products.0.product_id');

        $this->patch($restore)->assertRedirect($inventory);
        $this->patch($restore)->assertRedirect($inventory);
        $this->assertEquals(12, Product::findOrFail($product->id)->stock);
        $this->get($inventory)->assertOk()->assertSee('No archived products.')
            ->assertViewHas('warehouseStocks', fn ($stocks) => (int) $stocks->first()->quantity === 8);
    }

    public function test_inventory_rejects_archiving_a_product_on_an_open_purchase_order(): void
    {
        $product = Product::create(['name' => 'Block', 'category' => 'Masonry', 'stock' => 5, 'price' => 25]);
        $order = PurchaseOrder::create(['po_number' => 'PO-ARCHIVE', 'supplier' => 'Test Supplier', 'status' => 'Pending',
            'order_date' => today(), 'total_amount' => 25]);
        $order->items()->create(['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 25, 'subtotal' => 25]);
        $this->actingAs($this->account('admin', ['inventory']), 'admin');

        $this->patchJson(route('inventory.products.archive', $product->id))->assertUnprocessable()->assertJsonValidationErrors('archive');
        $this->assertNotNull(Product::find($product->id));
    }

    public function test_inventory_groups_matching_records_before_pagination(): void
    {
        $attributes = ['name' => 'PVC Pipe 2in', 'category' => 'Plumbing', 'brand' => 'TMTA', 'stock_unit' => 'length', 'price' => 100];
        $first = Product::create($attributes + ['stock' => 12]);
        foreach (range(1, 15) as $number) {
            Product::create(array_replace($attributes, ['name' => 'Elbow '.$number, 'stock' => 1]));
        }
        $otherBrand = Product::create(array_replace($attributes, ['brand' => 'Other', 'stock' => 8]));
        $otherUnit = Product::create(array_replace($attributes, ['stock_unit' => 'piece', 'stock' => 9]));
        $otherSize = Product::create(array_replace($attributes, ['name' => 'PVC Pipe 3in', 'stock' => 7]));
        $second = Product::create(array_replace($attributes, ['name' => 'pvc  pipe 2in', 'stock' => 5]));

        $this->actingAs($this->account('admin', ['inventory']), 'admin');
        $response = $this->get(route('inventory.management'))->assertOk()->assertSee('17 length')->assertSee('View 2 records');
        $groups = $response->viewData('productGroups');
        $this->assertSame([$second->id, $first->id], $groups[$second->id]->modelKeys());
        foreach ([$otherBrand, $otherUnit, $otherSize] as $distinct) {
            $this->assertSame([$distinct->id], $groups[$distinct->id]->modelKeys());
        }
        $this->assertSame(19, $response->viewData('products')->total());
        $this->get(route('inventory.management', ['inventory_products_page' => 2]))->assertOk()
            ->assertViewHas('products', fn ($products) => ! $products->pluck('id')->contains($first->id));
    }

    public function test_staff_sidebar_renders_every_enabled_module(): void
    {
        $this->actingAs($this->account('staff'), 'staff');
        $sidebar = $this->view('staff.partials.sidebar')
            ->assertSee('class="admin-sidebar"', false)->assertSee('Staff navigation');
        foreach (ModuleAccess::catalog('staff') as $definition) {
            $sidebar->assertSee('href="'.route($definition['route']).'"', false);
            $this->get(route($definition['route']))->assertOk()
                ->assertSee('css/admin-sidebar.css')->assertSee('Staff navigation');
        }
    }

    public function test_editor_presents_only_real_modules_for_each_role(): void
    {
        $this->account('staff');
        $response = $this->actingAs($this->account('superadmin'), 'superadmin')
            ->get('/superadmin/system-users')->assertOk();
        $response->assertSee('Point of Sale')->assertSee('Purchase Orders')->assertSee('Full system access');
        $response->assertSee('css/admin-sidebar.css')->assertSee('class="admin-sidebar"', false)
            ->assertSee('Super Admin navigation');
        $catalog = $response->viewData('moduleCatalog');
        $this->assertSame(['dashboard', 'pos', 'transactions', 'inventory', 'orders', 'customers'], array_keys($catalog['staff']));
        $this->assertSame(['dashboard', 'home', 'order', 'more', 'cart', 'checkout'], array_keys($catalog['customer']));
        $this->assertArrayNotHasKey('system_users', $catalog['admin']);
        $response->assertSee('data-module-role="staff"', false)->assertSee('module-permissions.js');
    }

    public function test_admin_sidebar_renders_every_enabled_module_including_suppliers(): void
    {
        $this->actingAs($this->account('admin'), 'admin');
        $sidebar = $this->view('partials.workspace.module-links');

        foreach (ModuleAccess::catalog('admin') as $definition) {
            $sidebar->assertSee('href="'.route($definition['route']).'"', false)
                ->assertSee($definition['label']);
        }
        $sidebar->assertSee('fa-solid fa-truck', false);
        $this->get('/dashboard')->assertOk()->assertSee('Supplier Management');
        $this->get('/suppliers')->assertOk()->assertViewIs('admin.suppliers')->assertSee('Supplier Management');
    }

    public function test_admin_navigation_pages_share_a_page_header(): void
    {
        $this->actingAs($this->account('admin'), 'admin');

        foreach (ModuleAccess::catalog('admin') as $module) {
            $this->get(route($module['route']))->assertOk()
                ->assertSee('<header class="admin-page-header">', false)
                ->assertSee('data-admin-clock', false)
                ->assertSee('css/admin-workspace.css', false);
        }

        $this->get(route('product.management'))->assertSee('<h1>Product Management</h1>', false);
        $this->get(route('inventory'))->assertSee('<h1>Inventory</h1>', false);
    }

    public function test_new_admin_modules_without_an_icon_render_safely_and_respect_permissions(): void
    {
        config(['modules.admin.new_module' => [
            'label' => 'New Module', 'route' => 'admin.new-module', 'routes' => ['admin.new-module'],
        ]]);
        Route::get('/admin/new-module', fn () => 'New module')
            ->middleware(['auth:admin', 'module.access:admin'])->name('admin.new-module');
        Route::getRoutes()->refreshNameLookups();

        $this->actingAs($this->account('admin', ['new_module']), 'admin');
        $this->view('partials.workspace.module-links')
            ->assertSee('New Module')->assertSee('fa-solid fa-layer-group', false)
            ->assertDontSee('Supplier Management');

        $this->actingAs($this->account('admin', ['dashboard']), 'admin');
        $this->view('partials.workspace.module-links')->assertDontSee('New Module');
        $this->get('/admin/new-module')->assertForbidden();
    }

    #[DataProvider('roles')]
    public function test_superadmin_can_save_each_roles_modules_and_clear_all(string $role): void
    {
        $user = $this->account($role);
        $this->actingAs($this->account('superadmin'), 'superadmin');
        $this->put('/superadmin/system-users/permissions', [
            'role_key' => $role, 'id' => $user->id, 'permissions' => ['dashboard'],
        ])->assertSessionHasNoErrors()->assertRedirect('/superadmin/system-users');
        $this->assertSame(['dashboard'], $user->fresh()->permissions);

        $this->put('/superadmin/system-users/permissions', [
            'role_key' => $role, 'id' => $user->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame([], $user->fresh()->permissions);
    }

    #[DataProvider('roles')]
    public function test_accounts_cannot_grant_themselves_permissions(string $role): void
    {
        $user = $this->account($role, ['dashboard']);
        $this->actingAs($user, $role)->put('/superadmin/system-users/permissions', [
            'role_key' => $role, 'id' => $user->id, 'permissions' => ['settings'],
        ])->assertRedirect('/login');
        $this->assertSame(['dashboard'], $user->fresh()->permissions);
    }

    #[DataProvider('roles')]
    public function test_out_of_role_permissions_are_rejected_without_changing_access(string $role): void
    {
        $user = $this->account($role, ['dashboard']);
        $this->actingAs($this->account('superadmin'), 'superadmin')
            ->put('/superadmin/system-users/permissions', [
                'role_key' => $role, 'id' => $user->id, 'permissions' => ['dashboard', 'system_users'],
            ])->assertSessionHasErrors('permissions.1');
        $this->assertSame(['dashboard'], $user->fresh()->permissions);
    }

    #[DataProvider('roles')]
    public function test_disabling_all_modules_has_a_logout_page_and_blocks_dashboard_data(string $role): void
    {
        $user = $this->account($role, []);
        $this->actingAs($user, $role);
        $dashboard = ModuleAccess::catalog($role)['dashboard']['route'];
        $this->get(route($dashboard))->assertRedirect(route($role.'.access'));
        $this->get(route($role.'.access'))->assertOk()->assertSee('No modules assigned')->assertSee('Logout')
            ->assertSee('Are you sure you want to log out?');
        $this->getJson(route($dashboard))->assertForbidden();
        $this->post('/logout')->assertRedirect('/');
    }

    public function test_staff_navigation_and_direct_requests_follow_permissions(): void
    {
        $this->actingAs($this->account('staff', ['inventory']), 'staff');
        $this->get('/dashboardstaff')->assertRedirect('/staff/inventory');
        $this->get('/staff/inventory')->assertOk()
            ->assertSee('href="'.route('staff.inventory').'"', false)
            ->assertDontSee('href="'.route('pos').'"', false)
            ->assertDontSee('href="'.route('orders').'"', false)
            ->assertDontSee('href="'.route('customers').'"', false);
        foreach (['/pos', '/newsales', '/transactions', '/orders', '/customers', '/staff/catalog'] as $path) {
            $this->get($path)->assertForbidden();
        }
        $this->postJson('/pos/checkout', [])->assertForbidden();
        $this->post('/staff/customers', ['name' => 'Unauthorized Customer'])->assertForbidden();
        $this->post(route('staff.customers.accounts.store'), ['username' => 'unauthorized.customer'])->assertForbidden();
        $this->assertDatabaseMissing('customers', ['name' => 'Unauthorized Customer']);
        $this->assertDatabaseMissing('customers', ['username' => 'unauthorized.customer']);
    }

    public function test_live_inventory_alerts_use_the_staff_dashboard_permission(): void
    {
        $url = route('staff.dashboard.inventory-alerts');
        $this->getJson($url)->assertUnauthorized();

        $this->actingAs($this->account('staff', ['inventory']), 'staff');
        $this->getJson($url)->assertForbidden();

        $this->actingAs($this->account('staff', ['dashboard']), 'staff');
        $this->get(route('dashboardstaff'))->assertOk()->assertSee('data-inventory-alerts-url=', false);
        $this->getJson($url)->assertOk()->assertJsonPath('html', fn ($html) =>
            str_contains($html, 'Inventory Alerts') && ! str_contains($html, 'View inventory'));
    }

    public function test_delivery_confirmation_alerts_use_the_staff_orders_permission(): void
    {
        $url = route('staff.orders.delivery-confirmations');
        $this->getJson($url)->assertUnauthorized();

        $this->actingAs($this->account('staff', ['dashboard']), 'staff');
        $this->get(route('dashboardstaff'))->assertOk()->assertDontSee('data-delivery-confirmations-url=', false);
        $this->getJson($url)->assertForbidden();

        $this->actingAs($this->account('staff', ['orders']), 'staff');
        $this->get(route('orders'))->assertOk()->assertSee('data-delivery-confirmations-url=', false);
        $this->getJson($url)->assertOk()->assertJsonPath('count', 0);
    }

    public function test_staff_customer_account_creation_uses_the_customers_module(): void
    {
        $this->actingAs($this->account('staff', ['customers']), 'staff');
        $this->get(route('customers'))->assertOk()->assertSee('Create Customer Account');
        $this->post(route('staff.customers.accounts.store'), [
            'full_name' => 'New Customer', 'username' => 'allowed.customer',
            'contact_number' => '09171234567', 'password' => 'customer-password',
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('customers', ['username' => 'allowed.customer']);
    }

    public function test_admin_navigation_and_write_routes_follow_permissions(): void
    {
        $this->actingAs($this->account('admin', ['reports']), 'admin');
        $this->get('/dashboard')->assertRedirect('/reports');
        $this->get('/reports')->assertOk()->assertSee('href="'.route('reports').'"', false)
            ->assertDontSee('href="'.route('sales').'"', false)
            ->assertDontSee('href="'.route('add.account').'"', false)
            ->assertDontSee('href="'.route('settings').'"', false);
        foreach (['/sales', '/product-management', '/inventory', '/inventory-management', '/purchase-order', '/add-account', '/users/create', '/settings'] as $path) {
            $this->get($path)->assertForbidden();
        }
        foreach (['/products/store', '/products/import', '/sales/store', '/sales/store-multiple', '/inventory-management/receive-stock', '/inventory-management/warehouse-transfer', '/purchase-order/store', '/users'] as $path) {
            $this->postJson($path, [])->assertForbidden();
        }
    }

    public function test_permission_changes_apply_to_an_already_logged_in_account(): void
    {
        $staff = $this->account('staff', ['dashboard', 'pos']);
        $this->postLogin('/login/staff/process', ['username' => $staff->username, 'password' => 'password123']);
        $this->get('/pos')->assertOk();
        $this->actingAs($this->account('superadmin'), 'superadmin')
            ->put('/superadmin/system-users/permissions', ['role_key' => 'staff', 'id' => $staff->id, 'permissions' => ['inventory']])
            ->assertSessionHasNoErrors();
        Auth::forgetGuards();
        $this->get('/pos')->assertForbidden();
        $this->get('/staff/inventory')->assertOk();
    }

    public function test_transactions_permission_allows_receipts_without_order_mutations(): void
    {
        $staff = $this->account('staff', ['transactions']);
        $order = Order::create(['number' => 'PERM-1', 'request_key' => (string) Str::uuid(),
            'staff_name' => 'Customer order', 'type' => 'Delivery', 'status' => 'Pending', 'subtotal' => 100,
            'total_amount' => 100, 'scheduled_at' => today()->addDay(), 'delivery_details_pending' => true]);
        $this->actingAs($staff, 'staff')->get(route('staff.orders.show', $order))->assertOk()
            ->assertDontSee('Record Payment')->assertDontSee('Mark Processing')->assertDontSee('Cancel Order')->assertDontSee('Save delivery details');
        $this->patch(route('staff.orders.status', $order), ['status' => 'Cancelled', 'version' => 1])->assertForbidden();
        $this->patch(route('staff.orders.delivery-details', $order), [])->assertForbidden();
        $this->patch(route('staff.orders.discounts', $order), [])->assertForbidden();
        $this->post(route('staff.orders.payment', $order), [])->assertForbidden();
        $this->assertSame('Pending', $order->fresh()->status);
    }

    public function test_every_protected_route_is_mapped_and_other_role_routes_remain_inaccessible(): void
    {
        foreach (['admin', 'staff', 'customer'] as $role) {
            $this->actingAs($this->account($role), $role);
            foreach (Route::getRoutes() as $route) {
                if (in_array('auth:'.$role, $route->gatherMiddleware(), true) && $route->getName() !== $role.'.access') {
                    $this->assertContains('module.access:'.$role, $route->gatherMiddleware(), $route->uri());
                    $this->assertNotNull($route->getName(), 'Module routes must be named: '.$route->uri());
                    $this->assertTrue(ModuleAccess::allowsRoute($role, $route->getName()), $route->getName());
                }
            }
        }
        $this->assertFalse(ModuleAccess::allowsRoute('staff', 'superadmin.system.users'));
        $this->assertFalse(ModuleAccess::allowsRoute('customer', 'pos'));
        $this->assertFalse(ModuleAccess::allowsRoute('admin', 'unknown.route'));
    }

    public function test_catalog_entries_have_real_protected_landing_routes(): void
    {
        foreach (['admin', 'staff', 'customer'] as $role) {
            foreach (ModuleAccess::catalog($role) as $module => $definition) {
                $route = Route::getRoutes()->getByName($definition['route']);
                $this->assertNotNull($route, $role.'.'.$module.' has no landing route.');
                $this->assertContains('GET', $route->methods());
                $this->assertContains('auth:'.$role, $route->gatherMiddleware());
                $this->assertContains('module.access:'.$role, $route->gatherMiddleware());
                $this->assertTrue(Str::is($definition['routes'], $definition['route']));
            }
        }
    }

    public function test_staff_legacy_sales_permission_maps_to_pos_and_transactions(): void
    {
        $staff = $this->account('staff', ['sales']);
        $this->assertSame(['pos', 'transactions'], ModuleAccess::permissions($staff, 'staff'));
    }

    public static function customerStoreModules(): array
    {
        return array_map(fn ($module) => [$module], ['home', 'order', 'more', 'cart', 'checkout']);
    }

    #[DataProvider('customerStoreModules')]
    public function test_customer_store_permissions_can_be_saved_and_enforced(string $module): void
    {
        $customer = $this->account('customer', ['dashboard']);
        $this->actingAs($this->account('superadmin'), 'superadmin')
            ->put('/superadmin/system-users/permissions', [
                'role_key' => 'customer', 'id' => $customer->id, 'permissions' => [$module],
            ])->assertSessionHasNoErrors();
        $this->assertSame([$module], $customer->fresh()->permissions);

        $this->actingAs($customer->fresh(), 'customer');
        $this->get('/customer/dashboard')->assertRedirect(route('customer.'.$module));
        $response = $this->get(route('customer.'.$module))->assertOk()
            ->assertViewIs('customer.'.$module);
        // Cart and checkout use the existing action buttons, not sidebar links.
        if (! in_array($module, ['cart', 'checkout'])) {
            $response->assertSee('href="'.route('customer.'.$module).'"', false);
        }

        foreach (['home', 'order', 'more', 'cart', 'checkout'] as $other) {
            if ($other !== $module) {
                $response->assertDontSee('href="'.route('customer.'.$other).'"', false);
                $this->get(route('customer.'.$other))->assertForbidden();
            }
        }
    }

    public function test_new_modules_do_not_expand_explicit_account_permissions(): void
    {
        $customer = $this->account('customer', ['dashboard']);
        $this->assertSame(['dashboard'], ModuleAccess::permissions($customer, 'customer'));
        $this->actingAs($customer, 'customer');
        $this->get('/customer/dashboard')->assertOk()->assertViewIs('customer.dashboard');
        foreach (['home', 'order', 'more', 'cart', 'checkout'] as $module) {
            $this->get(route('customer.'.$module))->assertForbidden();
        }
    }

    public function test_customer_backend_routes_follow_their_existing_modules(): void
    {
        foreach (['order', 'cart', 'checkout'] as $module) {
            $customer = $this->account('customer', [$module]);
            $this->actingAs($customer, 'customer');
            foreach (['order' => '/customer/order/cart', 'cart' => '/customer/cart'] as $owner => $path) {
                $response = $this->putJson($path, ['version' => 1, 'items' => []]);
                $owner === $module ? $response->assertOk() : $response->assertForbidden();
            }
            $response = $this->postJson('/customer/checkout', []);
            $module === 'checkout' ? $response->assertUnprocessable() : $response->assertForbidden();
            $lookup = $this->postJson(route('customer.checkout.address-suggestions'), []);
            $module === 'checkout' ? $lookup->assertUnprocessable() : $lookup->assertForbidden();
            $this->assertSame([$module], $customer->fresh()->permissions);
        }
    }

    public function test_customer_sidebar_renders_existing_menu_with_all_modules_enabled(): void
    {
        $this->actingAs($this->account('customer'), 'customer');
        foreach (['home', 'order', 'more', 'cart', 'checkout'] as $module) {
            $response = $this->get(route('customer.'.$module))->assertOk();
            foreach (['home', 'order', 'more'] as $navigation) {
                $response->assertSee('href="'.route('customer.'.$navigation).'"', false);
            }
            $response->assertSee('href="'.route('customer.checkout.orders').'"', false);
            $response->assertSee('data-open-order-notifications', false);
        }
    }

    public function test_customer_order_history_uses_the_checkout_permission(): void
    {
        $customer = $this->account('customer', ['order']);
        $order = Order::create(['number' => 'ORDER-HISTORY-PERM', 'request_key' => (string) Str::uuid(),
            'customer_id' => $customer->id, 'staff_name' => 'Customer order', 'type' => 'Delivery', 'status' => 'Pending',
            'subtotal' => 100, 'total_amount' => 100, 'placed_at' => now(), 'scheduled_at' => now()->addDay(),
            'delivery_details_pending' => true]);
        $history = route('customer.checkout.orders');
        $status = route('customer.checkout.order-status', ['number' => $order->number]);
        $liveHistory = route('customer.checkout.order-updates');
        $liveStatus = route('customer.checkout.order-updates', ['number' => $order->number]);
        $reference = route('customer.checkout.payment-reference', ['number' => $order->number]);
        $screenshot = route('customer.checkout.payment-screenshot', ['number' => $order->number]);
        $cancel = route('customer.checkout.cancel', ['number' => $order->number]);
        $received = route('customer.checkout.received', ['number' => $order->number]);
        $notifications = route('customer.checkout.notifications');
        $markNotifications = route('customer.checkout.notifications.read');
        $clearNotifications = route('customer.checkout.notifications.clear');

        $this->getJson($notifications)->assertUnauthorized();
        $this->postJson($markNotifications, ['through' => 1])->assertUnauthorized();
        $this->postJson($clearNotifications, ['through' => 1])->assertUnauthorized();
        $this->actingAs($customer, 'customer')->get(route('customer.order'))->assertOk()->assertDontSee($history)
            ->assertDontSee('data-open-order-notifications', false);
        $this->get($history)->assertForbidden();
        $this->get($status)->assertForbidden();
        $this->getJson($liveHistory)->assertForbidden();
        $this->getJson($liveStatus)->assertForbidden();
        $this->postJson($reference, ['reference' => 'REF123'])->assertForbidden();
        $this->get($screenshot)->assertForbidden();
        $this->postJson($cancel)->assertForbidden();
        $this->postJson($received)->assertForbidden();
        $this->getJson($notifications)->assertForbidden();
        $this->postJson($markNotifications, ['through' => 1])->assertForbidden();
        $this->postJson($clearNotifications, ['through' => 1])->assertForbidden();

        $customer->update(['permissions' => ['checkout']]);
        $this->get(route('customer.checkout'))->assertOk()->assertSee($history);
        $this->get($history)->assertOk()->assertSee($order->number);
        $this->get($status)->assertOk()->assertSee($order->number)
            ->assertSee('Tentative delivery date')
            ->assertDontSee('href="'.route('customer.more').'#contact"', false);
        $this->getJson($liveHistory)->assertOk()->assertSee($order->number);
        $this->getJson($liveStatus)->assertOk()->assertSee('Pending');
        $this->getJson($notifications)->assertOk()->assertJsonPath('unread', 0);
        $this->postJson($markNotifications, ['through' => 1])->assertOk();
        $this->postJson($clearNotifications, ['through' => 1])->assertOk();
        $this->postJson($reference, [])->assertUnprocessable()->assertJsonValidationErrors('reference');
        $order->update(['status' => 'Out for Delivery', 'delivery_details_pending' => false]);
        $this->get($status)->assertOk()->assertSee('action="'.$received.'"', false);
        $this->post($received)->assertRedirect($status);
    }

    public function test_customer_dashboard_redirects_to_home_when_menu_is_allowed(): void
    {
        $this->actingAs($this->account('customer', ['dashboard', 'home']), 'customer');
        $this->get('/customer/dashboard')->assertRedirect(route('customer.home'));
        $this->get('/customer/home')->assertOk()->assertViewIs('customer.home');
    }

    #[DataProvider('roles')]
    public function test_new_accounts_save_the_selected_role_modules(string $role): void
    {
        $permissions = array_keys(ModuleAccess::catalog($role));
        $this->actingAs($this->account('superadmin'), 'superadmin')->post('/superadmin/system-users', [
            'role' => ucfirst($role), 'name' => 'New Account', 'username' => 'new.'.$role,
            'email' => 'new@example.test', 'password' => 'password123', 'password_confirmation' => 'password123',
            'permissions' => $permissions,
        ])->assertSessionHasNoErrors();
        $user = Auth::guard($role)->getProvider()->retrieveByCredentials(['username' => 'new.'.$role]);
        $this->assertSame($permissions, $user->permissions);
    }

    public function test_creation_cannot_assign_another_roles_modules(): void
    {
        $this->actingAs($this->account('superadmin'), 'superadmin')->post('/superadmin/system-users', [
            'role' => 'Customer', 'name' => 'Invalid Account', 'username' => 'invalid.customer',
            'email' => 'invalid@example.test', 'password' => 'password123', 'password_confirmation' => 'password123',
            'permissions' => ['dashboard', 'pos'],
        ])->assertSessionHasErrors('permissions.1');
        $this->assertDatabaseMissing('customers', ['username' => 'invalid.customer']);
    }
}
