// Explicit fallback for client-side checks without Composer/PHP 8.2.
// Preserves POS HTML and local CSS. Does not test Blade rendering or permissions.
module.exports = read => {
    let pos = read('resources/views/staff/pos.blade.php').split("@section('content')")[1].split('@endsection')[0];
    pos = pos.replace(/@foreach\(\\App\\Models\\Order::POS_PAYMENT_METHODS as \$method\)[\s\S]*?@endforeach/,
        '<option value="Cash">Cash</option><option value="Online">Online</option><option value="Charge">Charge (Pay Later)</option>')
        .replace(/@foreach[\s\S]*?@endforeach/g, '<option value="1">Buyer</option>')
        .replace(/@moduleRoute\([^\n]*?\)/g, '').replace(/@endmoduleRoute/g, '')
        .replace(/<x-back-link[^>]*\/>/g, '<a class="ui-back" href="#">Back to Orders</a>')
        .replace(/@selected\([^\n]*?\)\)/g, '')
        .replace(/^\s*@php.*$/gm, '')
        .replace(/@include\('partials\.delivery-address-suggestions', \[[\s\S]*?\]\)/,
            read('resources/views/partials/delivery-address-suggestions.blade.php')
                .replace('{{ $addressSuggestionsUrl }}', '/address-suggestions')
                .replaceAll('{{ $addressHelpClass }}', 'delivery-address-help'))
        .replace(/{{[\s\S]*?}}/g, '');
    const styles = ['staff/staff-dashboard.css', 'staff/staff-workspace.css', 'staff/pos-workflow.css', 'admin-sidebar.css', 'app.css', 'workspace-shell.css', 'product-suggestions.css', 'delivery-address-suggestions.css']
        .map(file => '<style>' + read('public/css/' + file) + '</style>').join('');
    const sidebar = '<aside class="admin-sidebar" aria-label="Staff navigation"><div class="admin-sidebar-brand">TMTA POS</div><ul class="admin-sidebar-menu">' +
        Array.from({length: 16}, (_, i) => '<li><a href="#">Module ' + (i + 1) + '</a></li>').join('') +
        '</ul><div class="admin-sidebar-logout"><button>Logout</button></div></aside>';
    return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="fixture">' + styles +
        '</head><body class="admin-workspace dashboard-theme"><div class="dashboard-layout">' + sidebar +
        '<main class="workspace-main"><header class="workspace-topbar">Clock</header><div class="workspace-heading"><div><h1>Point of Sale</h1><p>Select products and create an order.</p></div><div class="no-print"><a class="button secondary">Receipt Templates</a><a class="button secondary">Held Orders</a></div></div>' + pos + '</main></div></body></html>';
};
