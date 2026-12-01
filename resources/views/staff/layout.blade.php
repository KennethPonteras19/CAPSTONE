<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · TMTA POS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('css/staff/staff-dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('css/staff/staff-workspace.css') }}?v={{ filemtime(public_path('css/staff/staff-workspace.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/staff/receipt-modal.css') }}?v={{ filemtime(public_path('css/staff/receipt-modal.css')) }}">
    @stack('styles')
    @include('partials.workspace.assets')
</head>
<body class="admin-workspace dashboard-theme staff-workspace @yield('workspace-theme')">
<div class="dashboard-layout">
    @include('staff.partials.sidebar')
    <main class="workspace-main">
        <header class="workspace-topbar no-print">
            <time id="dateTime" class="workspace-clock">{{ now('Asia/Manila')->format('n/j/Y | g:i:s A') }}</time>
        </header>
        <div class="workspace-heading"><div><h1>@yield('title')</h1><p>@yield('subtitle')</p></div><div class="no-print">@yield('actions')</div></div>
        @if(session('success'))<div class="notice success" role="status" data-auto-dismiss="3600"><span>{{ session('success') }}</span><button type="button" class="notice-dismiss" aria-label="Dismiss notification">×</button></div>@endif
        @if($errors->any())<div class="notice error" role="alert" data-auto-dismiss="6000"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul><button type="button" class="notice-dismiss" aria-label="Dismiss notification">×</button></div>@endif
        @moduleRoute('staff', 'staff.orders.delivery-confirmations')
            <div class="no-print" aria-live="polite" data-delivery-confirmations-url="{{ route('staff.orders.delivery-confirmations') }}">
                <div class="notice success delivery-confirmations-notice" @if(!$deliveryConfirmationCount) hidden @endif>
                    <span>Customer delivery confirmations awaiting completion (<span data-delivery-confirmation-count>{{ $deliveryConfirmationCount }}</span>)</span>
                    <a href="{{ route('orders', ['confirmed_deliveries' => 1]) }}">View confirmed deliveries</a>
                </div>
            </div>
        @endmoduleRoute
        @yield('content')
    </main>
</div>
<dialog class="staff-receipt-dialog" id="staffReceiptDialog" aria-labelledby="staffReceiptTitle">
    <header class="staff-receipt-dialog__header">
        <div><p class="staff-receipt-dialog__eyebrow">POS CHECKOUT</p><h2 id="staffReceiptTitle">Receipt preview</h2></div>
        <button type="button" class="secondary staff-receipt-dialog__close" data-receipt-close aria-label="Close receipt preview">×</button>
    </header>
    <label class="staff-receipt-dialog__type" for="staffReceiptType">Receipt type<select id="staffReceiptType" data-receipt-type hidden></select></label>
    <p class="staff-receipt-dialog__status" data-receipt-status role="status" aria-live="polite">Loading receipt preview…</p>
    <iframe class="staff-receipt-dialog__preview" data-receipt-frame title="Receipt preview" src="about:blank"></iframe>
    <footer class="staff-receipt-dialog__actions">
        <button type="button" class="secondary" data-receipt-close>Cancel</button>
        <button type="button" class="primary" data-receipt-print disabled>Print selected receipt</button>
        <button type="button" class="primary" data-receipt-finish hidden>Return to POS</button>
    </footer>
</dialog>
<script nonce="{{ Vite::cspNonce() }}" src="{{ asset('js/staff-workspace.js') }}?v={{ filemtime(public_path('js/staff-workspace.js')) }}" defer></script>
<script nonce="{{ Vite::cspNonce() }}" src="{{ asset('js/staff-receipt-modal.js') }}?v={{ filemtime(public_path('js/staff-receipt-modal.js')) }}" defer></script>
@stack('scripts')
</body>
</html>
