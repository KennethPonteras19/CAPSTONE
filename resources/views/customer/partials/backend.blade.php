<meta name="csrf-token" content="{{ csrf_token() }}">
<script nonce="{{ Vite::cspNonce() }}" src="{{ asset('js/customer-workspace.js') }}?v={{ filemtime(public_path('js/customer-workspace.js')) }}"></script>
<script nonce="{{ Vite::cspNonce() }}">
    let customerCart = {{ \Illuminate\Support\Js::from($customerCart) }};
</script>
