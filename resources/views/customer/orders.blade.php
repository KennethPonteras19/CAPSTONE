<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Orders - TMTA Construction Supply</title>
    @include('customer.partials.assets')
    <script nonce="{{ Vite::cspNonce() }}" src="{{ asset('js/customer-orders.js') }}?v={{ filemtime(public_path('js/customer-orders.js')) }}" defer></script>
</head>
<body class="dashboard-theme customer-theme">
    @include('customer.partials.sidebar')

    <main class="main-content customer-orders">
        <header class="customer-page-heading customer-orders-heading">
            <div>
                <h1>My Orders</h1>
                <p>Check the payment and fulfillment status of your online orders.</p>
            </div>
            @moduleRoute('customer', 'customer.order')
                <a class="dashboard-page" href="{{ route('customer.order') }}">Continue Shopping</a>
            @endmoduleRoute
        </header>

        <form class="checkout-card customer-order-filters" method="GET" action="{{ route('customer.checkout.orders') }}" aria-label="Filter orders">
            <label class="customer-order-filter-search">Order number
                <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="e.g. ORD-20261128-01" maxlength="64">
            </label>
            <label>Order status
                <select name="status">
                    <option value="">All statuses</option>
                    @foreach($orderStatuses as $status)
                        <option @selected(($filters['status'] ?? null) === $status)>{{ $status }}</option>
                    @endforeach
                </select>
            </label>
            <label>Payment status
                <select name="payment_status">
                    <option value="">All payments</option>
                    @foreach($paymentStatuses as $status)
                        <option @selected(($filters['payment_status'] ?? null) === $status)>{{ $status }}</option>
                    @endforeach
                </select>
            </label>
            <label>Placed from<input type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
            <label>Placed to<input type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
            <div class="customer-order-filter-actions">
                <button type="submit" class="dashboard-page">Apply filters</button>
                @if($filters)
                    <a class="dashboard-page" href="{{ route('customer.checkout.orders') }}">Reset</a>
                @endif
            </div>
            @if($errors->hasAny(['search', 'status', 'payment_status', 'from', 'to']))
                <p class="customer-order-filter-error" role="alert">{{ $errors->first(['search', 'status', 'payment_status', 'from', 'to']) }}</p>
            @endif
        </form>

        <p class="storefront-sr-only" role="status" data-order-update-message></p>
        <div data-order-updates="{{ route('customer.checkout.order-updates', $filters + ['page' => $orders->currentPage()]) }}">
            @include('customer.partials.order-history')
        </div>
    </main>
</body>
</html>
