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
        <div class="checkout-layout customer-order-layout">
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
                    <dl class="customer-order-address">
                        <div><dt>Delivery address</dt><dd>{{ $order->address }}</dd></div>
                        @if($order->delivery_landmark)
                            <div><dt>Landmark / directions</dt><dd>{{ $order->delivery_landmark }}</dd></div>
                        @endif
                    </dl>
                @endif
            </section>

            <div data-order-updates="{{ route('customer.checkout.order-updates', ['number' => $order->number]) }}" data-server-time="{{ now()->getTimestampMs() }}">
                @include('customer.partials.order-summary')
            </div>
        </div>
    </main>
    @if($order->canBeCancelledByCustomer())
        <dialog id="cancel-order-dialog" class="service-info-dialog order-cancel-dialog" aria-labelledby="cancel-order-title" aria-describedby="cancel-order-message" data-cancel-order-dialog>
            <header class="service-dialog-header"><h2 id="cancel-order-title">Cancel this order?</h2></header>
            <form class="service-dialog-content" method="POST" action="{{ route('customer.checkout.cancel', ['number' => $order->number]) }}">
                @csrf
                <p id="cancel-order-message">If you have already transferred payment, contact the store instead.</p>
                <div class="order-cancel-actions">
                    <button type="submit" formmethod="dialog" class="dashboard-page" autofocus>Keep order</button>
                    <button type="submit" class="dashboard-page order-cancel-confirm">Cancel order</button>
                </div>
            </form>
        </dialog>
    @endif
    @if($order->hasOnlinePaymentBalance())
        @include('customer.partials.online-payment-dialog')
    @endif
</body>
</html>
