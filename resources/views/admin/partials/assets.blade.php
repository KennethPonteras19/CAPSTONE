@include('partials.workspace.assets')
<link rel="stylesheet" href="{{ asset('css/admin-workspace.css') }}?v={{ filemtime(public_path('css/admin-workspace.css')) }}">
<script nonce="{{ Vite::cspNonce() }}" src="{{ asset('js/admin-clock.js') }}?v={{ filemtime(public_path('js/admin-clock.js')) }}" defer></script>
