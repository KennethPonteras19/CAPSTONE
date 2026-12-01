<nav class="navigation" aria-label="Customer pages">

    @php
        $guestStorefront = $guestStorefront ?? false;
        $customerModules = \App\Support\ModuleAccess::catalog('customer');
        $publicRoutes = ['home' => 'home', 'order' => 'storefront.order', 'more' => 'storefront.more'];
    @endphp

    @foreach($customerModules as $module => $definition)

        @if(in_array($module, ['dashboard', 'cart', 'checkout']))
            @continue
        @endif

        @if($module === 'more' && isset($customerModules['cart']))
            @if($guestStorefront || \App\Support\ModuleAccess::allows('customer', 'cart'))
                <a href="{{ route($guestStorefront ? 'login' : $customerModules['cart']['route']) }}"
                   title="{{ $customerModules['cart']['label'] }}" aria-label="{{ $customerModules['cart']['label'] }}"
                   class="nav-item {{ request()->routeIs($customerModules['cart']['route']) ? 'active' : '' }}"
                   @if(request()->routeIs($customerModules['cart']['route'])) aria-current="page" @endif>
                    @include('customer.partials.icon', ['icon' => 'cart'])
                    <span>{{ $customerModules['cart']['label'] }}</span>
                </a>
            @endif
        @endif

        @if(($guestStorefront && isset($publicRoutes[$module])) || \App\Support\ModuleAccess::allows('customer', $module))
            @php
                $destination = $guestStorefront ? $publicRoutes[$module] : $definition['route'];
                $isCurrentPage = request()->routeIs($destination) || ($module === 'home' && request()->routeIs('home'));
            @endphp
            <a href="{{ route($destination) }}"
               title="{{ $definition['label'] }}" aria-label="{{ $definition['label'] }}"
               class="nav-item {{ $isCurrentPage ? 'active' : '' }}"
               @if($isCurrentPage) aria-current="page" @endif
            >
                @include('customer.partials.icon', ['icon' => $module])
                <span>{{ $definition['label'] }}</span>
            </a>
        @endif

    @endforeach

    @if($guestStorefront || \App\Support\ModuleAccess::allowsRoute('customer', 'customer.checkout.orders'))
        <a href="{{ route($guestStorefront ? 'login' : 'customer.checkout.orders') }}"
           class="nav-item {{ request()->routeIs('customer.checkout.*') ? 'active' : '' }}"
           @if(request()->routeIs('customer.checkout.orders')) aria-current="page" @endif>
            @include('customer.partials.icon', ['icon' => 'orders'])
            <span>My Orders</span>
        </a>
    @endif

</nav>

<div class="customer-account">
    <x-workspace-account :account="Auth::guard('customer')->user()" label="Customer" layout="storefront" :login-url="$guestStorefront ? route('login') : null">
        <x-slot:afterThemeToggle>
            @moduleRoute('customer', 'customer.checkout.notifications')
                @include('customer.partials.order-notifications')
            @endmoduleRoute
        </x-slot:afterThemeToggle>
    </x-workspace-account>
</div>
