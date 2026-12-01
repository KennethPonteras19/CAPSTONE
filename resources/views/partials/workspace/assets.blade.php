@include('partials.favicon')
@include('partials.logout-confirmation-assets')
@include('partials.product-suggestion-assets')
<link rel="stylesheet" href="{{ asset('css/admin-sidebar.css') }}?v={{ filemtime(public_path('css/admin-sidebar.css')) }}">
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
<link rel="stylesheet" href="{{ asset('css/workspace-shell.css') }}?v={{ filemtime(public_path('css/workspace-shell.css')) }}">
<script nonce="{{ Vite::cspNonce() }}" src="{{ asset('js/workspace-shell.js') }}?v={{ filemtime(public_path('js/workspace-shell.js')) }}"></script>
