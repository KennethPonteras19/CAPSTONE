<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Status - TMTA Construction Supply</title>
    @include('customer.partials.assets')
    <script src="{{ asset('js/customer-orders.js') }}?v={{ filemtime(public_path('js/customer-orders.js')) }}" defer></script>
</head>
<body class="dashboard-theme customer-theme">
    @include('customer.partials.sidebar')

    <main class="main-content customer-orders">
        <header class="customer-page-heading customer-orders-heading">
            <div>
                <h1>Order Status</h1>
                <p>{{ $order->number }}</p>
            </div>
        </header>

        @if($errors->has('order'))
            <p class="quantity-error" role="alert">{{ $errors->first('order') }}</p>
        @endif
        <p class="storefront-sr-only" role="status" data-order-update-message></p>
        <div class="customer-order-tracking" data-order-tracking>
            @include('customer.partials.order-tracking')
        </div>
        <div class="checkout-layout">
            <section class="checkout-card">
                <h2>Order items</h2>
                <table class="customer-order-table" aria-label="Order items">
                    <thead>
                        <tr>
                            <th scope="col">Item</th>
                            <th scope="col" class="order-number-cell">Quantity</th>
                            <th scope="col" class="order-number-cell">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($order->items as $item)
                            <tr>
                                <th scope="row">{{ $item->name }}</th>
                                <td class="order-number-cell">{{ (float) $item->quantity }} {{ $item->unit }}</td>
                                <td class="order-number-cell">₱{{ number_format($item->total_amount, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if($order->type === 'Delivery')
                    <div class="customer-order-address">
                        <h3>Delivery address</h3>
                        <p>{{ $order->address }}</p>
                        @if($order->delivery_landmark)<p>{{ $order->delivery_landmark }}</p>@endif
                    </div>
                @endif
            </section>

            <div data-order-updates="{{ route('customer.checkout.order-updates', ['number' => $order->number]) }}" data-server-time="{{ now()->getTimestampMs() }}">
                @include('customer.partials.order-summary')
            </div>
        </div>
    </main>
    @if($order->hasOnlinePaymentBalance())
        @include('customer.partials.online-payment-dialog')
    @endif
</body>
</html>
