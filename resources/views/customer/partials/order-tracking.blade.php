@if($order->customer_payment_reference && $order->status !== 'Cancelled')
    <div class="customer-order-confirmation" role="status" tabindex="-1" data-payment-reference-confirmation>
        <span class="customer-order-confirmation-icon" aria-hidden="true">✓</span>
        <div>
            <strong>Order received</strong>
            <p>{{ $order->payment_status === 'Paid'
                ? 'The store confirmed your payment.'
                : 'The store received your payment reference and is verifying your payment.' }}</p>
        </div>
    </div>
@endif

@php
    $delivery = $order->type === 'Delivery';
    $currentStep = match ($order->status) {
        'Pending' => 0,
        'Processing' => 1,
        'Ready' => $delivery ? 1 : 2,
        'Out for Delivery' => $order->customer_received_at ? 3 : 2,
        'Completed' => 3,
        default => null,
    };
    $steps = $delivery
        ? ['Order placed', 'Preparing for delivery', 'In transit', 'Delivered']
        : ['Order placed', 'Preparing order', 'Ready for pickup', 'Picked up'];
@endphp
@if($currentStep !== null)
    <ol class="customer-order-progress" role="list" aria-label="Fulfillment progress for {{ $order->display_number }}">
        @foreach($steps as $index => $step)
            <li @class(['is-complete' => $index < $currentStep]) @if($index === $currentStep) aria-current="step" @endif>
                <span class="customer-order-progress-marker" aria-hidden="true">{{ $index < $currentStep ? '✓' : '' }}</span>
                {{ $step }}
                @if($index < $currentStep)<span class="storefront-sr-only">, complete</span>@endif
            </li>
        @endforeach
    </ol>
@endif
