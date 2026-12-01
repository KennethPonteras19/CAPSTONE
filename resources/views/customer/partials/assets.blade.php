@include('partials.favicon')
@include('partials.logout-confirmation-assets')
@include('partials.product-suggestion-assets')
<link rel="stylesheet" href="{{ asset('css/costumerkiosk_css/main.css') }}">
<link rel="stylesheet" href="{{ asset('css/customer-workspace.css') . '?v=' . filemtime(public_path('css/customer-workspace.css')) }}">
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
<link rel="stylesheet" href="{{ asset('css/workspace-shell.css') }}?v={{ filemtime(public_path('css/workspace-shell.css')) }}">
<script nonce="{{ Vite::cspNonce() }}" src="{{ asset('js/workspace-shell.js') }}?v={{ filemtime(public_path('js/workspace-shell.js')) }}"></script>
<link rel="stylesheet" href="{{ asset('css/customer-storefront.css') }}?v={{ filemtime(public_path('css/customer-storefront.css')) }}">
<link rel="stylesheet" href="{{ asset('css/customer-motion.css') }}?v={{ filemtime(public_path('css/customer-motion.css')) }}">
<script nonce="{{ Vite::cspNonce() }}" src="{{ asset('js/customer-motion.js') }}?v={{ filemtime(public_path('js/customer-motion.js')) }}" defer></script>
@moduleRoute('customer', 'customer.checkout.notifications')
<script nonce="{{ Vite::cspNonce() }}" src="{{ asset('js/customer-order-notifications.js') }}?v={{ filemtime(public_path('js/customer-order-notifications.js')) }}" defer></script>
@endmoduleRoute
@if(request()->routeIs('home', 'customer.home'))
<link rel="stylesheet" href="{{ asset('css/customer-home.css') }}?v={{ filemtime(public_path('css/customer-home.css')) }}">
@endif
<link rel="stylesheet" href="{{ asset('css/customer-brand.css') }}?v={{ filemtime(public_path('css/customer-brand.css')) }}">
