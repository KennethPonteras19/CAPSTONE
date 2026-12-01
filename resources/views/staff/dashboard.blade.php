@extends('staff.layout')
@section('title', 'Staff Dashboard')
@section('subtitle', 'Today’s store activity, orders, and inventory.')
@section('content')
<div data-auto-refresh>
    @include('staff.partials.metrics')
    <div class="two-columns">
        <section class="panel"><h2>Top Sellers · Last 30 Days</h2>
            <ul class="simple-list">@forelse($topProducts as $product)<li><span>{{ $product->item_name }}</span><strong>{{ rtrim(rtrim(number_format((float) $product->quantity, 3), '0'), '.') }} sold</strong></li>
            @empty<li>No sales recorded in the last 30 days.</li>@endforelse</ul>
        </section>
        <section class="panel inventory-alerts-panel" id="inventory-alerts" tabindex="-1" aria-labelledby="inventory-alerts-heading"
            data-inventory-alerts-url="{{ route('staff.dashboard.inventory-alerts', ['stock_alerts_page' => $lowStock->currentPage(), ...request()->only('recent_orders_page')]) }}">
            <div data-inventory-alerts-content>@include('staff.partials.inventory-alerts')</div>
            <p class="muted" data-inventory-alerts-status role="status" hidden></p>
        </section>
    </div>
    <section class="panel staff-recent-orders"><h2>Recent Orders</h2>@include('staff.partials.order-table', ['orders' => $recentOrders])
        @include('staff.partials.pagination', ['paginator' => $recentOrders])
    </section>
    <p class="muted">Verify customer details before processing charge and delivery orders. This dashboard refreshes every minute.</p>
</div>
@endsection

@push('scripts')
    <script nonce="{{ Vite::cspNonce() }}" src="{{ asset('js/staff-inventory-alerts.js') }}?v={{ filemtime(public_path('js/staff-inventory-alerts.js')) }}" defer></script>
@endpush
