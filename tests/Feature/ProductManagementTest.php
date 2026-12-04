<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Staff;
use App\Services\CustomerOrderService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AuthenticationTestCase;

class ProductManagementTest extends AuthenticationTestCase
{
    private function enableCsrfValidation(): void
    {
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    private function productFormToken(): string
    {
        $response = $this->get(route('product.management'))->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());

        return (new \DOMXPath($document))->query('//form[@id="productForm"]//input[@name="_token"]')
            ->item(0)->getAttribute('value');
    }

    public function test_product_form_can_save_with_csrf_validation_enabled(): void
    {
        $this->enableCsrfValidation();
        $token = $this->productFormToken();

        $this->post(route('products.store'), $this->productData([
            '_token' => $token, 'image' => $this->image('hammer.png'),
        ]))->assertSessionHasNoErrors()->assertRedirect(route('product.management'));

        $this->assertDatabaseCount('products', 1);
        Storage::disk('public')->assertExists(Product::firstOrFail()->image_path);
    }

    public function test_expired_product_form_preserves_details_and_requires_a_fresh_submission(): void
    {
        $this->enableCsrfValidation();
        $expiredToken = $this->productFormToken();
        $this->app['session.store']->regenerateToken();

        $this->post(route('products.store'), $this->productData([
            '_token' => $expiredToken, 'image' => $this->image('hammer.png'),
        ]))->assertRedirect(route('product.management'))->assertSessionHasErrors('session')
            ->assertSessionHasInput('name', 'Hammer');
        $this->assertDatabaseCount('products', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertArrayNotHasKey('_token', session()->getOldInput());

        $freshToken = $this->productFormToken();
        $this->assertNotSame($expiredToken, $freshToken);
        $this->post(route('products.store'), $this->productData(['_token' => $freshToken]))
            ->assertRedirect(route('product.management'))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('products', 1);
    }

    public function test_expired_edit_form_does_not_modify_a_product(): void
    {
        $this->enableCsrfValidation();
        $product = Product::create($this->productData());

        $this->post(route('products.store'), $this->productData([
            'id' => $product->id, 'name' => 'Unsaved edit', '_token' => 'stale-token',
        ]))->assertRedirect(route('product.management'))->assertSessionHasErrors('session')
            ->assertSessionHasInput('id', $product->id)->assertSessionHasInput('name', 'Unsaved edit');
        $this->assertSame('Hammer', $product->fresh()->name);
        $this->get(route('product.management'))->assertOk()->assertSee('Unsaved edit')->assertSee('This form expired.');
    }

    public function test_json_product_requests_still_reject_invalid_csrf_tokens(): void
    {
        $this->enableCsrfValidation();

        $this->postJson(route('products.store'), $this->productData(['_token' => 'stale-token']))->assertStatus(419);
        $this->assertDatabaseCount('products', 0);
    }

    private function image(string $name): File
    {
        // A real 1x1 PNG, so upload tests do not require the optional GD extension.
        return UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
    }

    private function productData(array $overrides = []): array
    {
        return array_merge(['name' => 'Hammer', 'category' => 'Tools', 'brand' => 'Acme',
            'stock' => 12, 'stock_unit' => 'piece', 'price' => 125], $overrides);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->actingAs(Admin::create(['name' => 'Product Admin', 'username' => 'product.admin',
            'email' => 'admin@example.test', 'password' => 'password123', 'is_active' => true,
            'permissions' => ['products']]), 'admin');
    }

    public function test_edit_button_contains_intact_product_data_with_quotes_and_html(): void
    {
        $product = Product::create($this->productData(['name' => '12" Builder\'s <Hammer> & Tools', 'brand' => 'A "B" & C']));
        $response = $this->get(route('product.management'))->assertOk()
            ->assertSee('Insert Image')->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('up to 10 MB')->assertSee('data-max-size="10485760"', false);
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $button = (new \DOMXPath($document))->query('//button[@data-product]')->item(0);
        $this->assertNotNull($button);
        $payload = json_decode($button->getAttribute('data-product'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($product->name, $payload['name']);
        $this->assertSame($product->brand, $payload['brand']);
        $this->assertSame($product->id, $payload['id']);
        $this->assertFalse($button->hasAttribute('onclick'));
    }

    public function test_product_form_shows_consumable_category_only_with_inventory_access(): void
    {
        $this->get(route('product.management'))
            ->assertOk()
            ->assertDontSee('value="Consumables"', false);

        $this->actingAs(Admin::create([
            'name' => 'Inventory Product Admin',
            'username' => 'inventory.product.admin',
            'email' => 'inventory.product.admin@example.test',
            'password' => 'password123',
            'is_active' => true,
            'permissions' => ['products', 'inventory'],
        ]), 'admin')
            ->get(route('product.management'))
            ->assertOk()
            ->assertSee('value="Consumables"', false)
            ->assertSee('id="minimum_stock"', false)
            ->assertSee('id="truck_load_quantity"', false)
            ->assertSee('id="truckLoadQuantityLabel"', false)
            ->assertSee("document.getElementById('stock_unit').addEventListener('input', updateUnitLabels)", false)
            ->assertSee("event.target.value === 'Consumables'", false)
            ->assertDontSee('id="entry_type"', false);
    }

    public function test_admin_can_leave_consumable_stock_blank_and_later_enter_zero(): void
    {
        $this->actingAs(Admin::create([
            'name' => 'Inventory Admin', 'username' => 'stock.admin',
            'email' => 'stock@example.test', 'password' => 'password123',
            'is_active' => true, 'permissions' => ['inventory'],
        ]), 'admin');
        $data = ['name' => 'Loose sand', 'unit_entries' => [['unit' => 'm3', 'price' => 2166]]];
        $this->post(route('consumables.store'), $data)->assertSessionHasNoErrors();
        $item = \App\Models\Consumable::where('name', 'Loose sand')->firstOrFail();
        $this->assertNull($item->stock);
        $data['unit_entries'][0]['stock'] = '0';
        $this->put(route('consumables.update', $item), $data)->assertSessionHasNoErrors();
        $this->assertSame('0.000', $item->fresh()->stock);
    }

    public function test_product_form_consumable_unit_data_uses_the_inventory_endpoint(): void
    {
        $this->actingAs(Admin::create([
            'name' => 'Inventory Product Admin',
            'username' => 'inventory.product.admin',
            'email' => 'inventory.product.admin@example.test',
            'password' => 'password123',
            'is_active' => true,
            'permissions' => ['products', 'inventory'],
        ]), 'admin');

        $this->get(route('product.management'))->assertOk();
        $this->post(route('consumables.store'), [
            'name' => 'Incomplete Sand', 'category' => 'Consumables', 'unit' => 'ft3',
            'stock' => 12.5, 'minimum_stock' => 2, 'price' => 150, 'truck_load_price' => 8500,
        ])->assertSessionHasErrors('truck_load_quantity');
        $this->post(route('consumables.store'), [
            'name' => 'Incomplete Sand', 'category' => 'Consumables', 'unit' => 'ft3',
            'stock' => 12.5, 'minimum_stock' => 2, 'price' => 150, 'truck_load_quantity' => 100,
        ])->assertSessionHasErrors('truck_load_price');
        $this->post(route('consumables.store'), [
            'name' => 'Sand',
            'category' => 'Consumables',
            'unit' => 'ft3',
            'stock' => 12.5,
            'minimum_stock' => 2,
            'price' => 150,
            'truck_load_price' => 8500,
            'truck_load_quantity' => 100,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('consumables', [
            'name' => 'Sand',
            'category' => 'Consumables',
            'unit' => 'ft3',
            'stock' => 12.5,
            'minimum_stock' => 2,
            'truck_load_price' => 8500,
            'truck_load_quantity' => 100,
        ]);
        $this->assertDatabaseCount('products', 0);
    }

    public function test_admin_can_create_and_edit_a_product_with_an_image(): void
    {
        $this->post(route('products.store'), $this->productData([
            'image' => $this->image('hammer.png')->size(10240),
        ]))->assertSessionHasNoErrors()->assertRedirect();
        $product = Product::firstOrFail();
        $originalImage = $product->image_path;
        Storage::disk('public')->assertExists($originalImage);

        $this->post(route('products.store'), $this->productData([
            'id' => $product->id, 'name' => 'Updated Hammer', 'image' => $this->image('new.jpg'),
        ]))->assertSessionHasNoErrors()->assertRedirect();
        $product->refresh();
        $this->assertSame('Updated Hammer', $product->name);
        $this->assertNotSame($originalImage, $product->image_path);
        Storage::disk('public')->assertExists($product->image_path);
        Storage::disk('public')->assertMissing($originalImage);
        $this->assertDatabaseCount('products', 1);
    }

    public function test_editing_without_an_upload_preserves_the_image(): void
    {
        Storage::disk('public')->put('products/existing.png', 'existing photo');
        $product = Product::create($this->productData(['image_path' => 'products/existing.png']));
        $this->post(route('products.store'), $this->productData(['id' => $product->id, 'price' => 150]))
            ->assertSessionHasNoErrors();
        $this->assertSame('products/existing.png', $product->fresh()->image_path);
        $this->assertEquals(150, $product->fresh()->price);
        Storage::disk('public')->assertExists('products/existing.png');
    }

    public function test_box_stock_edits_preserve_open_box_weight_and_reject_stale_changes(): void
    {
        $product = Product::create($this->productData([
            'name' => 'Common Nails 2"', 'stock' => 499, 'stock_unit' => 'kg', 'units_per_box' => 25,
        ]));
        $data = $this->productData([
            'id' => $product->id, 'name' => $product->name, 'stock' => null,
            'stock_unit' => 'kg', 'stock_boxes' => 21, 'original_stock_boxes' => 20,
        ]);

        $this->post(route('products.store'), $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('21 boxes (524 kg)', $product->fresh()->boxStockLabel());
        $this->post(route('products.store'), $data)->assertSessionHasNoErrors();
        $this->assertSame(524, $product->fresh()->stock);

        $product->update(['stock' => 500]);
        $this->post(route('products.store'), [
            ...$data, 'original_stock_boxes' => 21,
        ])->assertSessionHasNoErrors();
        $this->assertSame(500, $product->fresh()->stock);

        $this->from(route('product.management'))->post(route('products.store'), [
            ...$data, 'stock_boxes' => 22, 'original_stock_boxes' => 21,
        ])->assertSessionHasErrors('original_stock_boxes');
        $this->assertSame(500, $product->fresh()->stock);

        $this->post(route('products.store'), [
            ...$data, 'stock_boxes' => 1.5,
        ])->assertSessionHasErrors('stock_boxes');
        $this->post(route('products.store'), [
            ...$data, 'stock_boxes' => 0,
        ])->assertSessionHasNoErrors();
        $this->assertSame('0 boxes (0 kg)', $product->fresh()->boxStockLabel());
        $this->assertSame('Out of Stock', $product->fresh()->status);
    }

    public function test_expired_box_stock_form_keeps_entered_box_count(): void
    {
        $this->enableCsrfValidation();
        $product = Product::create($this->productData(['stock' => 499, 'stock_unit' => 'kg', 'units_per_box' => 25]));

        $this->post(route('products.store'), $this->productData([
            'id' => $product->id, 'stock' => null, 'stock_unit' => 'kg',
            'stock_boxes' => 21, 'original_stock_boxes' => 20, '_token' => 'stale-token',
        ]))->assertSessionHasErrors('session')->assertSessionHasInput('stock_boxes', 21)
            ->assertSessionHasInput('original_stock_boxes', 20);

        $this->assertSame(499, $product->fresh()->stock);
        $this->get(route('product.management'))->assertOk()->assertSee('This form expired.');
    }

    public function test_invalid_and_oversized_uploads_do_not_change_the_product(): void
    {
        $product = Product::create($this->productData());
        foreach ([UploadedFile::fake()->create('document.txt', 10, 'text/plain'),
            $this->image('large.png')->size(10241)] as $image) {
            $this->from(route('product.management'))->post(route('products.store'), $this->productData([
                'id' => $product->id, 'name' => 'Unsaved name', 'image' => $image,
            ]))->assertSessionHasErrors('image')->assertRedirect(route('product.management'));
            $this->get(route('product.management'))->assertOk()->assertSee('Unsaved name');
            $this->assertSame('Hammer', $product->fresh()->name);
            $this->assertNull($product->fresh()->image_path);
        }
        $this->assertSame([], Storage::disk('public')->allFiles('products'));
    }

    public function test_a_missing_product_id_cannot_create_an_accidental_duplicate(): void
    {
        $this->post(route('products.store'), $this->productData(['id' => 99999]))->assertSessionHasErrors('id');
        $this->assertDatabaseCount('products', 0);
    }

    public function test_uploaded_image_is_shared_with_staff_and_customer_catalogs_and_cart(): void
    {
        $this->post(route('products.store'), $this->productData(['image' => $this->image('hammer.png')]))
            ->assertSessionHasNoErrors();
        $product = Product::firstOrFail();
        $url = $product->image_url;
        $staff = Staff::create(['name' => 'Staff', 'username' => 'image.staff', 'role' => 'Staff',
            'password' => 'password123', 'is_active' => true, 'permissions' => ['pos', 'inventory']]);
        $this->actingAs($staff, 'staff');
        $this->get(route('pos'))->assertOk()->assertViewHas('products', fn ($products) => $products->first()['image_url'] === $url);
        $this->getJson(route('staff.catalog'))->assertOk()->assertJsonPath('0.image_url', $url);
        $this->get(route('staff.inventory'))->assertOk()->assertSee('src="'.$url.'"', false);

        $customer = Customer::create(['name' => 'Customer', 'username' => 'image.customer',
            'email' => 'customer@example.test', 'password' => 'password123', 'is_active' => true,
            'permissions' => ['order', 'cart']]);
        $this->actingAs($customer, 'customer');
        $this->get(route('customer.order'))->assertOk()->assertViewHas('products', fn ($products) => $products->first()['variants'][0]['image_url'] === $url);
        $this->putJson('/customer/order/cart', ['version' => 1, 'items' => [['product_id' => $product->id, 'quantity' => 1]]])
            ->assertOk();
        $this->get(route('customer.cart'))->assertOk()->assertViewHas('customerCart', fn ($cart) => $cart['items'][0]['image_url'] === $url);
    }

    public function test_imported_products_show_a_placeholder_until_an_image_is_uploaded(): void
    {
        $file = UploadedFile::fake()->createWithContent('products.csv', "name,category,stock,stock_unit,price\nImported hammer,Tools,8,pc,125\n");
        $this->post(route('products.import'), ['file' => $file])->assertSessionHasNoErrors();
        $product = Product::sole();

        $this->assertNull($product->image_url);
        $this->get(route('product.management'))->assertOk()->assertSee('product-thumbnail product-photo-placeholder');
        $this->get(route('home'))->assertOk()->assertSee('class="product-photo-placeholder"', false);
        $this->assertNull(app(CustomerOrderService::class)->product($product)['image_url']);

        $this->post(route('products.store'), $this->productData([
            'id' => $product->id, 'name' => $product->name, 'image' => $this->image('hammer.png'),
        ]))->assertSessionHasNoErrors();
        $url = $product->fresh()->image_url;
        $this->get(route('product.management'))->assertOk()->assertSee('src="'.$url.'"', false)
            ->assertDontSee('product-thumbnail product-photo-placeholder');
        $this->get(route('home'))->assertOk()->assertSee('src="'.$url.'"', false)
            ->assertDontSee('class="product-photo-placeholder"', false);
    }

    public function test_product_management_paginates_filtered_results_and_keeps_filters_in_page_links(): void
    {
        foreach (range(1, 17) as $number) {
            Product::create($this->productData(['name' => "Hammer {$number}"]));
        }

        $this->get(route('product.management', ['search' => 'Hammer', 'category' => 'Tools']))
            ->assertOk()
            ->assertSee('Showing 15 of 17 matching products')
            ->assertSee('page=2')
            ->assertViewHas('products', fn ($products) => $products->count() === 15
                && $products->total() === 17
                && str_contains($products->url(2), 'search=Hammer')
                && str_contains($products->url(2), 'category=Tools'));
    }

    public static function importFormats(): array
    {
        return [['csv'], ['xlsx'], ['xls']];
    }

    #[DataProvider('importFormats')]
    public function test_product_import_opens_recently_added_results_for_csv_and_excel(string $format): void
    {
        $path = tempnam(sys_get_temp_dir(), 'product-import-');
        try {
            if ($format === 'csv') {
                file_put_contents($path, "\xEF\xBB\xBFname,category,stock,stock_unit,price,brand,reorder_threshold\nImported hammer,Tools,8,pc,125.50,,\n");
            } else {
                $workbook = new Spreadsheet;
                $workbook->getActiveSheet()->fromArray([
                    ['Name', 'Category', 'Stock', 'Stock Unit', 'Price', 'Brand', 'Reorder Threshold'],
                    ['Imported hammer', 'Tools', 8, 'pc', '=125+0.5'],
                ]);
                $workbook->createSheet()->setCellValue('A1', 'Notes');
                $workbook->setActiveSheetIndex(1);
                IOFactory::createWriter($workbook, ucfirst($format))->save($path);
                $workbook->disconnectWorksheets();
            }

            $response = $this->post(route('products.import'), ['file' => new UploadedFile($path, 'products.'.$format, null, null, true)]);
            $response->assertSessionHasNoErrors()->assertRedirect(route('product.management', ['added' => 'recent']));
            $this->assertDatabaseHas('products', ['name' => 'Imported hammer', 'category' => 'Tools', 'stock' => 8,
                'stock_unit' => 'pc', 'price' => 125.50, 'brand' => null, 'reorder_threshold' => 5, 'status' => 'Available']);
        } finally {
            unlink($path);
        }
    }

    public function test_recently_added_uses_creation_date_and_orders_newest_first(): void
    {
        $old = Product::create($this->productData(['name' => 'Older hammer']));
        $old->forceFill(['created_at' => now()->subDays(8)])->save();
        $first = Product::create($this->productData(['name' => 'Alpha hammer']));
        $second = Product::create($this->productData(['name' => 'Zulu hammer']));
        Product::create($this->productData(['name' => 'Other category', 'category' => 'Paint']));

        $this->get(route('product.management', ['added' => 'recent', 'category' => 'Tools']))->assertOk()
            ->assertSee('Added in the last 7 days')
            ->assertViewHas('products', fn ($products) => $products->pluck('id')->all() === [$second->id, $first->id]);
    }

    public function test_invalid_import_shows_a_row_error_without_creating_products(): void
    {
        $file = UploadedFile::fake()->createWithContent('products.csv', "name,category,stock,stock_unit,price\nImported hammer,Tools,8,pc,125\nInvalid stock,Tools,-1,pc,80\n");
        $page = route('product.management');
        $this->from($page)->post(route('products.import'), ['file' => $file])->assertRedirect($page)
            ->assertSessionHasErrorsIn('productImport', 'file');
        $this->get($page)->assertOk()->assertSee('Row 3 has an invalid category');
        $this->assertDatabaseCount('products', 0);
    }

    public function test_product_search_matches_partial_terms_in_any_order_across_product_fields(): void
    {
        $paint = Product::create($this->productData([
            'name' => 'Boysen Flatwall Enamel White B-800', 'brand' => 'Boysen', 'category' => 'Paint',
        ]));
        Product::create($this->productData(['name' => 'Boysen Epoxy Reducer B-55', 'brand' => 'Boysen', 'category' => 'Paint']));
        Product::create($this->productData(['name' => 'Wall Primer B-800', 'category' => 'Sealants']));

        foreach (['Boysen B-800', 'b-800   boys', 'pain B-800'] as $search) {
            $this->get(route('product.management', ['search' => $search]))->assertOk()
                ->assertViewHas('products', fn ($products) => $products->pluck('id')->all() === [$paint->id]);
        }

        $admin = Admin::firstOrFail();
        $admin->update(['permissions' => ['products', 'inventory']]);
        $this->actingAs($admin, 'admin');
        foreach (['inventory', 'inventory.management'] as $route) {
            $this->get(route($route, ['search' => 'b-800   boys']))->assertOk()
                ->assertViewHas('products', fn ($products) => $products->pluck('id')->all() === [$paint->id]);
        }
    }

    public function test_inventory_categories_include_custom_categories_even_when_products_are_filtered(): void
    {
        Product::create($this->productData(['category' => 'Building Materials']));
        $this->post(route('products.store'), $this->productData(['name' => 'G.I. wire #16', 'category' => 'Wire']))
            ->assertSessionHasNoErrors()->assertRedirect(route('product.management'));
        $response = $this->get(route('product.management', ['search' => 'No match']))->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        foreach (['Building Materials', 'Wire'] as $category) {
            $this->assertSame(1, $xpath->query('//select[@id="category"]/option[@value="'.$category.'"]')->length);
            $this->assertSame(1, $xpath->query('//select[@id="categoryFilter"]/option[@value="'.$category.'"]')->length);
        }
        $this->assertSame(0, $xpath->query('//select[@id="categoryFilter"]/option[@value="Paint"]')->length);
        $this->assertSame(1, $xpath->query('//select[@id="category"]/option[@data-new-category]')->length);
    }

    public function test_product_categories_enforce_valid_subcategories_and_required_sizes(): void
    {
        $productData = $this->productData([
            'name' => 'Deformed Steel Bar', 'category_group' => 'Construction Materials', 'category' => 'Steel',
        ]);

        $this->postJson(route('products.store'), $productData)->assertUnprocessable()->assertJsonValidationErrors('size');
        $this->postJson(route('products.store'), array_replace($productData, ['category' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors('category');
        $this->postJson(route('products.store'), array_replace($productData, ['category' => 'Pipes', 'size' => '10 mm']))
            ->assertUnprocessable()->assertJsonValidationErrors('category');
        $this->assertDatabaseCount('products', 0);

        $this->post(route('products.store'), array_replace($productData, ['name' => 'Deformed Steel Bar 10mm', 'size' => '10 mm']))
            ->assertSessionHasNoErrors()->assertRedirect(route('product.management'));
        $first = Product::sole();
        $this->assertSame('Deformed Steel Bar 10 mm', $first->name);

        $this->post(route('products.store'), $productData + ['id' => $first->id, 'size' => '12 mm'])
            ->assertSessionHasNoErrors();
        $this->post(route('products.store'), $productData + ['size' => '10 mm'])->assertSessionHasNoErrors();
        $this->post(route('products.store'), array_replace($productData, ['name' => 'Washed Sand', 'category' => 'Aggregates']))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('products', ['id' => $first->id, 'name' => 'Deformed Steel Bar 12 mm', 'size' => '12 mm',
            'category_group' => 'Construction Materials', 'category' => 'Steel']);
        $this->assertDatabaseHas('products', ['name' => 'Washed Sand', 'size' => null, 'category' => 'Aggregates']);

        $this->get(route('product.management', ['category' => 'Construction Materials']))->assertOk()
            ->assertViewHas('products', fn ($products) => $products->total() === 3);
        $this->get(route('product.management', ['category' => 'Steel']))->assertOk()
            ->assertViewHas('products', fn ($products) => $products->total() === 2);

        $catalog = $this->get(route('storefront.order'))->assertOk()->viewData('products')->firstWhere('name', 'Deformed Steel Bar');
        $this->assertSame('Construction Materials', $catalog['category']);
        $this->assertSame(['Steel', 'Steel'], array_column($catalog['variants'], 'subcategory'));
        $this->assertSame(['10 mm', '12 mm'], array_column($catalog['variants'], 'variant_label'));
    }

    public function test_product_import_uses_the_same_category_and_size_rules(): void
    {
        $header = "name,category,stock,stock_unit,price,category_group,size\n";
        $row = 'Deformed Steel Bar,Steel,14,pc,125,Construction Materials,';
        $invalid = UploadedFile::fake()->createWithContent('products.csv', $header.$row."\n");
        $this->post(route('products.import'), ['file' => $invalid])->assertSessionHasErrorsIn('productImport', 'file');
        $this->assertDatabaseCount('products', 0);

        $valid = UploadedFile::fake()->createWithContent('products.csv', $header.$row."10 mm\n");
        $this->post(route('products.import'), ['file' => $valid])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('products', ['name' => 'Deformed Steel Bar 10 mm', 'size' => '10 mm', 'category' => 'Steel',
            'category_group' => 'Construction Materials']);
    }

    public function test_deleting_a_product_removes_its_image(): void
    {
        $this->post(route('products.store'), $this->productData(['image' => $this->image('hammer.png')]));
        $product = Product::firstOrFail();
        $this->delete(route('products.delete', $product))->assertRedirect();
        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        Storage::disk('public')->assertMissing($product->image_path);
    }

    public function test_an_inventory_item_awaiting_its_price_becomes_sellable_when_priced(): void
    {
        $product = Product::create($this->productData(['name' => 'Price pending wire', 'price' => 0, 'price_pending' => true]));
        $this->get(route('product.management', ['status' => 'Price pending']))->assertOk()
            ->assertViewHas('products', fn ($products) => $products->sole()->id === $product->id)
            ->assertSee('Price pending');
        $variant = $this->get(route('storefront.order'))->assertOk()
            ->viewData('products')->sole()['variants'][0];
        $this->assertSame($product->id, $variant['id']);
        $this->assertTrue($variant['price_pending']);
        $this->assertSame(0.0, $variant['price']);
        $this->assertSame(0, $variant['stock']);
        $this->getJson(route('storefront.product-suggestions', ['search' => 'pending wire']))
            ->assertOk()->assertJsonPath('items.0.name', $product->name);

        $this->post(route('products.store'), $this->productData(['id' => $product->id, 'name' => $product->name, 'price' => 55]))
            ->assertSessionHasNoErrors()->assertRedirect(route('product.management'));
        $this->getJson(route('storefront.product-suggestions', ['search' => 'pending wire']))
            ->assertOk()->assertJsonPath('items.0.name', $product->name);
        $this->assertSame(12, $product->refresh()->availableStock());
    }
}
