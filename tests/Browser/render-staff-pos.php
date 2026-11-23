<?php

// Render the real POS for browser regression tests using isolated data.
// Usage: php tests/Browser/render-staff-pos.php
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
// Match AuthenticationTestCase: legacy purchase-item migrations lack a create migration.
foreach (glob(database_path('migrations/*.php')) as $path) {
    if (!str_contains(basename($path), 'purchase_order_items')) (require $path)->up();
}
Illuminate\Support\Facades\Auth::guard('staff')->setUser(new App\Models\Staff([
    'name' => 'Delivery Test', 'role' => 'Staff', 'permissions' => array_keys(config('modules.staff')),
]));
$html = view('staff.pos', [
    'errors' => new Illuminate\Support\ViewErrorBag,
    'products' => collect([['id' => 1, 'name' => 'Cement', 'category' => 'Materials', 'price' => 100, 'stock' => 10]]),
    'customers' => collect([(object) ['id' => 1, 'name' => 'Buyer', 'phone' => '', 'address' => 'Silang, Cavite']]),
    'draft' => null,
])->render();
$html = preg_replace_callback('~<link\b[^>]*href="([^"]+)"[^>]*>~', function ($match) {
    $path = parse_url(html_entity_decode($match[1]), PHP_URL_PATH);
    return str_starts_with($path ?? '', '/css/') && is_file(public_path(ltrim($path, '/')))
        ? '<style>'.file_get_contents(public_path(ltrim($path, '/'))).'</style>' : '';
}, $html);
$html = preg_replace('~<script\b[^>]*\bsrc=[^>]*>.*?</script>|<img\b[^>]*>~s', '', $html);
echo $html;
