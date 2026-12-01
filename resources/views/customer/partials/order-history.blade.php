<section class="checkout-card" aria-label="Online order history">
    @if($orders->isEmpty())
        <p>{{ $orders->total() ? 'No orders on this page.' : ($filters ? 'No orders match these filters.' : 'You haven’t placed an online order yet.') }}</p>
    @else
        <table class="customer-order-table" aria-label="Online orders">
            <thead>
                <tr>
                    <th scope="col">Order number</th>
                    <th scope="col">Placed</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="order-number-cell">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach($orders as $order)
                    <tr>
                        <th scope="row"><a href="{{ route('customer.checkout.order-status', ['number' => $order->display_number]) }}">{{ $order->display_number }}</a></th>
                        <td>{{ $order->placed_at?->format('M j, Y') }}</td>
                        <td>
                            {{ $order->status === 'Out for Delivery' && $order->customer_received_at ? 'Delivered' : $order->status }}
                            <small class="customer-order-payment-state">{{ $order->payment_reference_expired_at ? 'Payment reference deadline missed' : 'Payment · '.$order->payment_status }}</small>
                        </td>
                        <td class="order-number-cell">₱{{ number_format($order->total_amount, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>

@include('partials.dashboard-pagination', ['paginator' => $orders, 'label' => 'Order pages'])
