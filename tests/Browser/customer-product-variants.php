<?php

// Render the customer catalog and exercise choosing several variants at once.
// Usage: php tests/Browser/customer-product-variants.php <output.html>
require dirname(__DIR__, 2).'/vendor/autoload.php';
putenv('APP_ENV=testing');
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
putenv('DB_URL=');
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
    throw new RuntimeException('Browser fixtures must use the isolated SQLite :memory: database.');
}
foreach (glob(database_path('migrations/*.php')) as $path) {
    if (!str_contains(basename($path), 'purchase_order_items')) (require $path)->up();
}

$customer = App\Models\Customer::create([
    'name' => 'Variant Test', 'username' => 'variant.test',
    'email' => 'variant@example.test', 'password' => 'password123',
    'phone' => '09170000000', 'is_active' => true,
]);
Illuminate\Support\Facades\Auth::guard('customer')->setUser($customer);

foreach ([
    ['Steel Bar 10mm', 'Hardware', 100, 8],
    ['Steel Bar 12mm', 'Hardware', 120, 5],
    ['Hollow Block #4', 'Building Materials', 30, 20],
    ['Hollow Block #6', 'Construction Materials', 40, 15],
    ['Boysen 1L', 'Paint', 250, 10],
    ['Boysen 4L', 'Paint', 900, 6],
] as [$name, $category, $price, $stock]) {
    App\Models\Product::create([
        'name' => $name, 'category' => $category, 'price' => $price,
        'stock' => $stock, 'stock_unit' => 'piece', 'status' => 'Available',
    ]);
}

$service = app(App\Services\CustomerOrderService::class);
$products = $service->catalog(App\Models\Product::orderBy('name')->get());
$cart = $service->snapshot($service->cart($customer));
$html = view('customer.order', compact('products') + ['customerCart' => $cart])->render();
$html = str_replace(['for="storefrontSearch"', 'id="storefrontSearch"'], ['for="searchInput"', 'id="searchInput"'], $html);
$html = preg_replace_callback('~<link\b[^>]*href="([^"]+)"[^>]*>~', function ($match) {
    $path = parse_url(html_entity_decode($match[1]), PHP_URL_PATH);
    if (!str_starts_with($path ?? '', '/css/')) return '';
    $file = public_path(str_replace('/', DIRECTORY_SEPARATOR, ltrim($path, '/')));
    return is_file($file) ? '<style>'.file_get_contents($file).'</style>' : '';
}, $html);
$html = preg_replace_callback('~<script\b[^>]*src="([^"]+)"[^>]*>\s*</script>~', function ($match) {
    $path = parse_url(html_entity_decode($match[1]), PHP_URL_PATH);
    if (basename($path ?? '') !== 'customer-workspace.js') return '';
    return '<script>'.file_get_contents(public_path('js/customer-workspace.js')).'</script>';
}, $html);

$fixture = <<<'JS'
window.fixtureProducts = __PRODUCTS__;
const failures = [];
window.addEventListener('error', event => failures.push(event.message));
let cartPayload;
window.fetch = async (url, options = {}) => {
    if (!String(url).includes('/customer/order/cart')) {
        throw new Error('Unexpected request: ' + url);
    }
    cartPayload = JSON.parse(options.body);
    const items = cartPayload.items.map(item => {
        const product = window.fixtureProducts.find(candidate => candidate.id === item.product_id);
        return {...product, quantity: item.quantity};
    });
    return new Response(JSON.stringify({items, version: 2, checkout_key: 'next-key'}), {
        headers: {'Content-Type': 'application/json'}
    });
};
(async () => {
    const assert = (condition, message) => { if (!condition) throw new Error(message); };
    try {
        const cards = [...document.querySelectorAll('.product-card')];
        assert(cards.length === 3, 'Size families should reduce six SKUs to three catalog cards');
        const paintCategory = document.querySelector('[data-category="Paint"]');
        paintCategory.click();
        assert(paintCategory.getAttribute('aria-pressed') === 'true', 'Paint category is selected');
        assert(document.querySelectorAll('.product-card').length === 1, 'Paint filter shows just the paint family');
        document.querySelector('[data-category=""]').click();
        const search = document.getElementById('searchInput');
        search.value = '12mm';
        search.dispatchEvent(new Event('input', {bubbles: true}));
        assert(document.querySelectorAll('.product-card').length === 1, 'Searching for a size finds its product family');
        search.value = '';
        search.dispatchEvent(new Event('input', {bubbles: true}));
        const steelCard = [...document.querySelectorAll('.product-card')].find(card => card.querySelector('h3').textContent.trim() === 'Steel Bar');
        assert(steelCard?.querySelector('.add-product').textContent.includes('Choose options'), 'Steel Bar offers variant choices');
        steelCard.querySelector('.add-product').click();
        const quantities = [...document.querySelectorAll('#variantOptions input')];
        assert(quantities.length === 2, 'Both steel sizes are selectable');
        quantities[0].value = '2';
        quantities[0].dispatchEvent(new Event('input', {bubbles: true}));
        quantities[1].value = '1';
        quantities[1].dispatchEvent(new Event('input', {bubbles: true}));
        assert(document.getElementById('modalSubtotal').textContent === '₱320.00', 'Subtotal uses each variant price and quantity');
        document.getElementById('addToCartButton').click();
        await new Promise(resolve => setTimeout(resolve, 20));
        assert(cartPayload.items.length === 2, 'One add sends both selected SKUs');
        assert(cartPayload.items[0].quantity === 2 && cartPayload.items[1].quantity === 1, 'Selected quantities are retained');
        assert(!failures.length, failures.join('; '));
        document.body.innerHTML = '<pre id="result">PASS: grouping, multiple variant selection, per-variant prices and cart payload</pre>';
    } catch (error) {
        document.body.innerHTML = '<pre id="result">FAIL: ' + error.message + '</pre>';
    }
})();
JS;
$fixture = str_replace('__PRODUCTS__', (string) Illuminate\Support\Js::from(
    array_merge(...array_map(fn ($entry) => $entry['variants'], $products))
), $fixture);
file_put_contents($argv[1], str_replace('</body>', '<script>'.$fixture.'</script></body>', $html));
