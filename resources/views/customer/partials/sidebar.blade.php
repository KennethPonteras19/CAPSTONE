<header class="storefront-header">
    <div class="storefront-announcement"><span>YOUR NEXT PROJECT STARTS HERE</span><span>TMTA Hardware &amp; Construction Supply</span></div>
    <div class="brand">
        <img class="customer-brand-logo"
             src="{{ $storeSetting?->logo ? asset('storage/'.$storeSetting->logo) : asset('images/logo.png') }}"
             alt="Store logo">
        <div>
            <h2>{{ $storeSetting?->brand_name ?? 'TMTA Construction Supply' }}</h2>
            <p>Supplies for every project.</p>
        </div>
    </div>
    @module('customer', 'order')
        <form class="storefront-search" action="{{ route('customer.order') }}" method="GET" role="search">
            <label class="storefront-sr-only" for="{{ request()->is('customer/order') ? 'searchInput' : 'storefrontSearch' }}">Search products</label>
            <input id="{{ request()->is('customer/order') ? 'searchInput' : 'storefrontSearch' }}" name="search" type="search" value="{{ is_string(request('search')) ? request('search') : '' }}" placeholder="What do you need for your next project?" maxlength="255" autocomplete="off">
            <button type="submit" aria-label="Search products">@include('customer.partials.icon', ['icon' => 'search'])</button>
        </form>
    @endmodule
    @include('customer.partials.navigation')
</header>
