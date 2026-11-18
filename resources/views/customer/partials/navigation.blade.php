<nav class="navigation" aria-label="Customer pages">

    @php($customerModules = \App\Support\ModuleAccess::catalog('customer'))

    @foreach($customerModules as $module => $definition)

        @if(in_array($module, ['dashboard', 'cart', 'checkout']))
            @continue
        @endif

        @if($module === 'more' && isset($customerModules['cart']))
            @module('customer', 'cart')
                <a href="{{ route($customerModules['cart']['route']) }}"
                   title="{{ $customerModules['cart']['label'] }}" aria-label="{{ $customerModules['cart']['label'] }}"
                   class="nav-item {{ request()->routeIs($customerModules['cart']['route']) ? 'active' : '' }}"
                   @if(request()->routeIs($customerModules['cart']['route'])) aria-current="page" @endif>
                    @include('customer.partials.icon', ['icon' => 'cart'])
                    <span>{{ $customerModules['cart']['label'] }}</span>
                </a>
            @endmodule
        @endif

        @module('customer', $module)
            <a href="{{ route($definition['route']) }}"
               title="{{ $definition['label'] }}" aria-label="{{ $definition['label'] }}"
               class="nav-item {{ request()->routeIs($definition['route']) ? 'active' : '' }}"
               @if(request()->routeIs($definition['route'])) aria-current="page" @endif
            >
                @include('customer.partials.icon', ['icon' => $module])
                <span>{{ $definition['label'] }}</span>
            </a>
        @endmodule

    @endforeach

</nav>

<div class="customer-account"><x-workspace-account :account="Auth::guard('customer')->user()" label="Customer" layout="storefront" /></div>
