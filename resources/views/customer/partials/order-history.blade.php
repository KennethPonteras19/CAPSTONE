<section class="checkout-card" aria-label="Online order history">
    @if($orders->isEmpty())
        <p>{{ $orders->total() ? 'No orders on this page.' : 'You haven’t placed an online order yet.' }}</p>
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
                    @php
                        $delivery = $order->type === 'Delivery';
                        $currentStep = match ($order->status) {
                            'Pending' => 0,
                            'Processing' => 1,
                            'Ready' => $delivery ? 1 : 2,
                            'Out for Delivery' => 2,
                            'Completed' => 3,
                            default => null,
                        };
                        $steps = $delivery
                            ? ['Order placed', 'Preparing for delivery', 'In transit', 'Delivered']
                            : ['Order placed', 'Preparing order', 'Ready for pickup', 'Picked up'];
                    @endphp
                    <tr @class(['customer-order-with-progress' => $currentStep !== null])>
                        <th scope="row"><a href="{{ route('customer.checkout.order-status', ['number' => $order->number]) }}">{{ $order->number }}</a></th>
                        <td>{{ $order->placed_at?->format('M j, Y') }}</td>
                        <td>
                            {{ $order->status }}
                            <small class="customer-order-payment-state">{{ $order->payment_reference_expired_at ? 'Payment reference deadline missed' : 'Payment · '.$order->payment_status }}</small>
                        </td>
                        <td class="order-number-cell">₱{{ number_format($order->total_amount, 2) }}</td>
                    </tr>
                    @if($currentStep !== null)
                        <tr>
                            <td colspan="4">
                                <ol class="customer-order-progress" role="list" aria-label="Fulfillment progress for {{ $order->number }}">
                                    @foreach($steps as $index => $step)
                                        <li @class(['is-complete' => $index < $currentStep]) @if($index === $currentStep) aria-current="step" @endif>
                                            <span class="customer-order-progress-marker" aria-hidden="true">{{ $index < $currentStep ? '✓' : '' }}</span>
                                            {{ $step }}
                                            @if($index < $currentStep)<span class="storefront-sr-only">, complete</span>@endif
                                        </li>
                                    @endforeach
                                </ol>
                            </td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    @endif
</section>

@include('partials.dashboard-pagination', ['paginator' => $orders, 'label' => 'Order pages'])
