<?php

// Render the customer catalog and exercise choosing several variants at once.
// Usage: php tests/Browser/customer-product-variants.php <output.html> [--guest]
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
    (require $path)->up();
}

$guestStorefront = ($argv[2] ?? null) === '--guest';
if (! $guestStorefront) {
    $customer = App\Models\Customer::create([
        'name' => 'Variant Test', 'username' => 'variant.test',
        'email' => 'variant@example.test', 'password' => 'password123',
        'phone' => '09170000000', 'is_active' => true,
    ]);
    Illuminate\Support\Facades\Auth::guard('customer')->setUser($customer);
}

foreach ([
    ['Steel Bar 10mm', 'Hardware', 100, 8],
    ['Steel Bar 12mm', 'Hardware', 120, 5],
    ['Hollow Block #4', 'Building Materials', 30, 20],
    ['Hollow Block #6', 'Construction Materials', 190, 15],
    ['Boysen 1L', 'Paint', 250, 10],
    ['Boysen 4L', 'Paint', 900, 0],
    ['Sold Out Fastener', 'Hardware', 50, 0],
    ['Awaiting Price', 'Hardware', 0, 8, true],
] as $fixtureProduct) {
    [$name, $category, $price, $stock, $pricePending] = array_pad($fixtureProduct, 5, false);
    App\Models\Product::create([
        'name' => $name, 'category' => $category, 'price' => $price,
        'price_pending' => $pricePending,
        'stock' => $stock, 'stock_unit' => 'piece', 'status' => 'Available',
    ]);
}

$service = app(App\Services\CustomerOrderService::class);
$sand = App\Models\Consumable::create([
    'name' => 'Sand', 'category' => 'Consumables', 'unit' => 'ft3', 'price' => 150,
    'stock' => 250, 'truck_load_price' => 8500, 'truck_load_quantity' => 100, 'is_active' => true,
]);
$products = $service->catalog(App\Models\Product::orderBy('name')->get(), collect([$sand]));
$customerCart = $guestStorefront ? ['items' => []] : $service->snapshot($service->cart($customer));
$html = view('customer.order', compact('products', 'customerCart', 'guestStorefront'))->render();
$html = str_replace(['for="storefrontSearch"', 'id="storefrontSearch"'], ['for="searchInput"', 'id="searchInput"'], $html);
$html = preg_replace_callback('~<link\b[^>]*href="([^"]+)"[^>]*>~', function ($match) {
    $path = parse_url(html_entity_decode($match[1]), PHP_URL_PATH);
    if (!str_starts_with($path ?? '', '/css/')) return '';
    $file = public_path(str_replace('/', DIRECTORY_SEPARATOR, ltrim($path, '/')));
    return is_file($file) ? '<style>'.file_get_contents($file).'</style>' : '';
}, $html);
$html = preg_replace_callback('~<script\b[^>]*src="([^"]+)"[^>]*>\s*</script>~', function ($match) {
    $path = parse_url(html_entity_decode($match[1]), PHP_URL_PATH);
    $script = basename($path ?? '');
    if (!in_array($script, ['customer-workspace.js', 'product-search.js'], true)) return '';
    return '<script>'.file_get_contents(public_path('js/'.$script)).'</script>';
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
        const product = window.fixtureProducts.find(candidate => candidate.id === item.item_id && candidate.item_type === item.item_type);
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
        assert(cards.length === 6, 'Size families, the consumable and unavailable items are initially shown');
        const sort = document.getElementById('catalogSort');
        const setSort = value => {
            sort.value = value;
            sort.dispatchEvent(new Event('change', {bubbles: true}));
        };
        const cardNames = () => [...document.querySelectorAll('.product-card h3')].map(heading => heading.textContent.trim()).join(', ');
        setSort('stock_desc');
        assert(cardNames() === 'Sand, Hollow Block, Steel Bar, Boysen, Awaiting Price, Sold Out Fastener', 'Highest stock sorts combined variant quantities before pagination');
        assert(document.querySelectorAll('.product-stock')[1].textContent.trim() === '35 in stock across options', 'Variant groups display the quantity used for sorting');
        assert(new URLSearchParams(location.search).get('sort') === 'stock_desc', 'The selected stock sort is stored in the URL');
        setSort('stock_asc');
        assert(cardNames() === 'Awaiting Price, Sold Out Fastener, Boysen, Steel Bar, Hollow Block, Sand', 'Lowest stock lists unavailable items first');
        setSort('price_asc');
        assert(cardNames() === 'Hollow Block, Sold Out Fastener, Steel Bar, Sand, Boysen, Awaiting Price', 'Lowest price uses the displayed starting price and places unpriced items last');
        assert(new URLSearchParams(location.search).get('sort') === 'price_asc', 'Price sort is stored in the URL');
        assert(document.querySelector('.product-stock').textContent.trim() === '2 of 2 options available', 'Price sort keeps the normal option summary');
        setSort('price_desc');
        assert(cardNames() === 'Boysen, Sand, Steel Bar, Sold Out Fastener, Hollow Block, Awaiting Price', 'Highest price reverses priced items and keeps unpriced items last');
        setSort('stock_asc');
        const inStock = document.getElementById('inStockOnly');
        inStock.click();
        assert(inStock.getAttribute('aria-pressed') === 'true', 'In-stock filter is selected');
        assert(document.querySelectorAll('.product-card').length === 4, 'Out-of-stock product is hidden');
        assert(cardNames() === 'Boysen 1L, Steel Bar, Hollow Block, Sand', 'In-stock filtering preserves the stock sort');
        setSort('');
        const paintCategory = document.querySelector('[data-category="Paint"]');
        paintCategory.click();
        assert(paintCategory.getAttribute('aria-pressed') === 'true', 'Paint category is selected');
        assert(document.querySelector('.product-card h3')?.textContent.trim() === 'Boysen 1L', 'Only the available paint size is shown');
        const search = document.getElementById('searchInput');
        search.value = '4L';
        search.dispatchEvent(new Event('input', {bubbles: true}));
        assert(document.querySelectorAll('.product-card').length === 0, 'A sold-out size does not match while the filter is active');
        inStock.click();
        assert(inStock.getAttribute('aria-pressed') === 'false', 'In-stock filter is cleared');
        assert(document.querySelector('.product-card h3')?.textContent.trim() === 'Boysen', 'The sold-out size is searchable again');
        document.querySelector('[data-category=""]').click();
        search.value = '12mm   st';
        search.dispatchEvent(new Event('input', {bubbles: true}));
        assert(cardNames() === 'Steel Bar', 'Reversed partial keywords find the matching size family');
        search.value = '10mm 12mm';
        search.dispatchEvent(new Event('input', {bubbles: true}));
        assert(cardNames() === '', 'Search terms must match the same variant');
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
        const guestDialog = document.getElementById('checkoutLoginDialog');
        if (guestDialog) {
            assert(!cartPayload, 'Guest selections never call the account cart API');
            assert(readGuestCart().length === 2, 'Guest selections are recoverable in this tab');
            assert(document.getElementById('cartTotal').textContent === '₱320.00', 'Guest cart displays both selected quantities');
            const sandCard = [...document.querySelectorAll('.product-card')].find(card => card.querySelector('h3').textContent.trim() === 'Sand');
            sandCard.querySelector('.add-product').click();
            const saleUnit = document.getElementById('saleUnitSelect');
            saleUnit.value = 'truck_load';
            saleUnit.dispatchEvent(new Event('change', {bubbles: true}));
            document.getElementById('quantity').value = '2';
            document.getElementById('addToCartButton').click();
            const truckloads = readGuestCart().find(item => item.sale_unit === 'truck_load');
            assert(truckloads?.quantity === 2 && truckloads.price === 8500, 'The guest cart retains truckload quantities and prices');
            assert(document.getElementById('cartTotal').textContent === '₱17320.00', 'Guest cart totals truckloads at the configured price');
            assert(availableQuantityFor(truckloads) === 50, 'Truckload and unit selections share the same guest stock limit');
            document.querySelector('#cartBar .checkout-button').click();
            assert(guestDialog.open, 'Proceed to Checkout opens the guest login dialog');
            const bounds = guestDialog.getBoundingClientRect();
            const centerX = bounds.left + bounds.width / 2;
            const centerY = bounds.top + bounds.height / 2;
            const {clientWidth, clientHeight} = document.documentElement;
            assert(Math.abs(centerX - clientWidth / 2) < 2 && Math.abs(centerY - clientHeight / 2) < 2,
                `Checkout dialog is centered (center ${centerX}, ${centerY}, viewport ${clientWidth} x ${clientHeight})`);
            assert(guestDialog.textContent.includes('visit our physical store'), 'The dialog directs new customers to the store');
            const signInLink = guestDialog.querySelector('a');
            assert(signInLink.pathname === '/login', 'The dialog links to account login');
            for (const theme of ['light', 'dark']) {
                document.documentElement.dataset.theme = theme;
                const {color, backgroundColor} = getComputedStyle(signInLink);
                assert(color === 'rgb(255, 255, 255)' && backgroundColor === 'rgb(0, 83, 166)',
                    `Checkout login has white text on blue in ${theme} mode (got ${color} on ${backgroundColor})`);
            }
            guestDialog.querySelector('button').click();
            assert(!guestDialog.open, 'Guests can close the dialog and keep shopping');
        } else {
            assert(cartPayload.items.length === 2, 'One add sends both selected SKUs');
            assert(cartPayload.items[0].quantity === 2 && cartPayload.items[1].quantity === 1, 'Selected quantities are retained');
        }

        inStock.click();
        paintCategory.click();
        document.querySelector('.product-card .add-product').click();
        const quantity = document.getElementById('quantity');
        quantity.value = '5';
        document.getElementById('addToCartButton').click();
        await new Promise(resolve => setTimeout(resolve, 20));
        assert(cart.find(item => item.name === 'Boysen 1L')?.quantity === 5, 'The first product is added at the selected quantity');

        document.querySelector('[data-category=""]').click();
        const nextCard = [...document.querySelectorAll('.product-card')].find(card => card.querySelector('h3').textContent.trim() === 'Sand');
        nextCard.querySelector('.add-product').click();
        assert(quantity.value === '1', 'The next product starts at quantity 1');
        assert(document.getElementById('modalSubtotal').textContent === '₱150.00', 'The next product subtotal starts at its unit price');

        assert(!failures.length, failures.join('; '));
        document.body.innerHTML = guestDialog
            ? '<pre id="result">PASS: guest selection, temporary cart and centered checkout login</pre>'
            : '<pre id="result">PASS: stock filter, grouping, variant selection, prices and cart payload</pre>';
    } catch (error) {
        document.body.innerHTML = '<pre id="result">FAIL: ' + error.message + '</pre>';
    }
})();
JS;
$fixture = str_replace('__PRODUCTS__', (string) Illuminate\Support\Js::from(
    array_merge(...array_map(fn ($entry) => $entry['variants'], $products))
), $fixture);
file_put_contents($argv[1], str_replace('</body>', '<script>'.$fixture.'</script></body>', $html));
