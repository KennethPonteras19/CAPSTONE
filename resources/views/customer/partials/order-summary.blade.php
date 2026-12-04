@php
    $delivery = $order->type === 'Delivery';
    $paymentMethods = $order->payments->pluck('method')->unique()->implode(' / ');
    $statusLabel = $order->status === 'Out for Delivery' && $order->customer_received_at
        ? 'Delivered'
        : $order->status;
    $message = match ($statusLabel) {
        'Pending' => 'The store received your order.',
        'Processing' => 'The store is preparing your items.',
        'Ready' => $delivery ? 'Your order is ready for dispatch.' : 'Your order is ready for pickup. Show your order number at the store.',
        'Out for Delivery' => 'Your order is on its way.',
        'Delivered' => 'You confirmed receipt. Staff will complete your order.',
        'Completed' => 'Your order has been completed.',
        'Cancelled' => $order->payment_reference_expired_at
            ? 'Your order was cancelled because the payment reference deadline passed. If you already transferred payment, contact the store with your order and reference numbers.'
            : 'Your order has been cancelled.',
        default => null,
    };
@endphp
<section class="checkout-card customer-order-summary">
    <h2 tabindex="-1" data-order-status>{{ $statusLabel }}</h2>
    @if($message)<p>{{ $message }}</p>@endif
    @if($delivery && $order->delivery_details_pending && $order->status !== 'Cancelled')
        <p class="customer-delivery-contact">
            The store will confirm your delivery date and fee. Your total will update once the details are saved.
            @if($order->payment_method === 'Online')
                The GCash and BDO payment QR codes will be available after confirmation.
            @endif
            @moduleRoute('customer', 'customer.more')
                <a href="{{ route('customer.more') }}#contact">Contact the store</a>
            @endmoduleRoute
        </p>
    @endif
    <dl>
        <div class="checkout-summary-line">
            <dt>{{ $delivery ? ($order->delivery_details_pending ? 'Tentative delivery date' : 'Delivery date') : 'Pickup date' }}</dt>
            <dd>{{ $order->scheduled_at->format('M j, Y') }}</dd>
        </div>
        <div class="checkout-summary-line"><dt>Payment</dt><dd data-order-payment>{{ $paymentMethods ?: $order->payment_method }} · {{ $order->payment_status }}</dd></div>
        <div class="checkout-summary-line"><dt>Subtotal</dt><dd>₱{{ number_format($order->subtotal, 2) }}</dd></div>
        @if($order->discount_amount > 0)
            <div class="checkout-summary-line"><dt>Total discount</dt><dd>−₱{{ number_format($order->discount_amount, 2) }}</dd></div>
        @endif
        @if($delivery)
            <div class="checkout-summary-line"><dt>Delivery fee</dt><dd>₱{{ number_format($order->delivery_fee, 2) }}</dd></div>
        @endif
        <div class="checkout-summary-line"><dt>Total</dt><dd><strong>₱{{ number_format($order->total_amount, 2) }}</strong></dd></div>
        @if($order->status !== 'Cancelled')
            <div class="checkout-summary-line"><dt>Balance due</dt><dd data-order-balance>₱{{ number_format($order->balance, 2) }}</dd></div>
        @endif
    </dl>
    @if($order->isAwaitingPaymentReference())
        <p data-payment-reference-required="{{ $order->payment_reference_due_at->getTimestampMs() }}">Submit your payment reference by {{ $order->payment_reference_due_at->format('M j, g:i:s A') }}.</p>
    @elseif($order->customer_payment_reference && $order->status !== 'Cancelled')
        <p data-payment-reference-submitted>Payment reference {{ $order->customer_payment_reference }} submitted.</p>
        @if($order->customer_payment_reference_screenshot)
            <p><a href="{{ route('customer.checkout.payment-screenshot', ['number' => $order->display_number]) }}">Download payment screenshot</a></p>
        @elseif($order->canAttachPaymentReferenceScreenshot())
            <span hidden data-payment-screenshot-available></span>
        @endif
    @endif
    @moduleRoute('customer', 'customer.checkout.received')
        @if($order->canConfirmDeliveryReceipt())
            <form class="customer-delivery-receipt" method="POST" action="{{ route('customer.checkout.received', ['number' => $order->display_number]) }}">
                @csrf
                <p id="delivery-receipt-instructions">Confirm receipt after all items have been unloaded.</p>
                <button type="submit" class="dashboard-page" aria-describedby="delivery-receipt-instructions" data-confirm-delivery-receipt>Received</button>
            </form>
        @endif
    @endmoduleRoute
    <div class="customer-order-actions">
        @if($order->hasOnlinePaymentBalance())
            <button type="button" class="dashboard-page" aria-haspopup="dialog" aria-controls="online-payment-dialog" data-show-online-payment>Online payment details</button>
        @endif
        @if($order->canBeCancelledByCustomer())
            <button type="button" class="dashboard-page" aria-haspopup="dialog" aria-controls="cancel-order-dialog" data-cancel-order>Cancel order</button>
        @endif
    </div>
</section>
