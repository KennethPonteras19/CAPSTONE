@php
    $delivery = $order->type === 'Delivery';
    $paymentMethods = $order->payments->pluck('method')->unique()->implode(' / ');
    $message = match ($order->status) {
        'Pending' => 'The store received your order.',
        'Processing' => 'The store is preparing your items.',
        'Ready' => $delivery ? 'Your order is ready for dispatch.' : 'Your order is ready for pickup. Show your order number at the store.',
        'Out for Delivery' => 'Your order is on its way.',
        'Completed' => 'Your order has been completed.',
        'Cancelled' => $order->payment_reference_expired_at
            ? 'Your order was cancelled because the payment reference deadline passed. If you already transferred payment, contact the store with your order and reference numbers.'
            : 'Your order has been cancelled.',
        default => null,
    };
@endphp
<section class="checkout-card customer-order-summary">
    <h2 tabindex="-1" data-order-status>{{ $order->status }}</h2>
    @if($message)<p>{{ $message }}</p>@endif
    @if($delivery)
        <p class="customer-delivery-contact">
            For the delivery date please call and inquire the main store.
            @moduleRoute('customer', 'customer.more')
                <a href="{{ route('customer.more') }}#contact" aria-label="Click Here for store contact information">Click Here</a>
            @endmoduleRoute
        </p>
    @endif
    <dl>
        @unless($delivery)
            <div class="checkout-summary-line"><dt>Pickup date</dt><dd>{{ $order->scheduled_at->format('M j, Y') }}</dd></div>
        @endunless
        <div class="checkout-summary-line"><dt>Payment</dt><dd data-order-payment>{{ $paymentMethods ?: $order->payment_method }} · {{ $order->payment_status }}</dd></div>
        <div class="checkout-summary-line"><dt>Subtotal</dt><dd>₱{{ number_format($order->subtotal, 2) }}</dd></div>
        @if($delivery)
            <div class="checkout-summary-line"><dt>Delivery fee</dt><dd>₱{{ number_format($order->delivery_fee, 2) }}</dd></div>
        @endif
        <div class="checkout-summary-line"><dt>Total</dt><dd><strong>₱{{ number_format($order->total_amount, 2) }}</strong></dd></div>
        @if($order->status !== 'Cancelled')
            <div class="checkout-summary-line"><dt>Balance due</dt><dd data-order-balance>₱{{ number_format($order->balance, 2) }}</dd></div>
        @endif
    </dl>
    @if($order->isAwaitingPaymentReference())
        <p data-payment-reference-required>Submit your payment reference by {{ $order->payment_reference_due_at->format('M j, g:i:s A') }}.</p>
    @elseif($order->customer_payment_reference && $order->status !== 'Cancelled')
        <p data-payment-reference-submitted>Payment reference {{ $order->customer_payment_reference }} submitted.</p>
        @if($order->customer_payment_reference_screenshot)
            <p><a href="{{ route('customer.checkout.payment-screenshot', ['number' => $order->number]) }}">Download payment screenshot</a></p>
        @elseif($order->canAttachPaymentReferenceScreenshot())
            <span hidden data-payment-screenshot-available></span>
        @endif
    @endif
    <div class="customer-order-actions">
        @if($order->hasOnlinePaymentBalance())
            <button type="button" class="dashboard-page" aria-haspopup="dialog" aria-controls="online-payment-dialog" data-show-online-payment>Online payment details</button>
        @endif
        @if($order->canBeCancelledByCustomer())
            <form method="POST" action="{{ route('customer.checkout.cancel', ['number' => $order->number]) }}" onsubmit="return confirm('Cancel this order? If you have already transferred payment, contact the store instead.');">
                @csrf
                <button type="submit" class="dashboard-page" data-cancel-order>Cancel order</button>
            </form>
        @endif
    </div>
</section>
