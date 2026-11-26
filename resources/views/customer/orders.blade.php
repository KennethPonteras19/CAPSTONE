<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Orders - TMTA Construction Supply</title>
    @include('customer.partials.assets')
    <script src="{{ asset('js/customer-orders.js') }}?v={{ filemtime(public_path('js/customer-orders.js')) }}" defer></script>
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

        <p class="storefront-sr-only" role="status" data-order-update-message></p>
        <div data-order-updates="{{ route('customer.checkout.order-updates', ['page' => $orders->currentPage()]) }}">
            @include('customer.partials.order-history')
        </div>
    </main>
</body>
</html>
