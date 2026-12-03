@extends('staff.layout')
@section('title', $order->isDraft() ? $order->status : 'Order & Receipt')
@section('subtitle', $order->display_number)
@section('actions')
@moduleRoute('staff', 'orders')<a class="button secondary" href="{{ route('orders') }}">All Orders</a>@endmoduleRoute
@moduleRoute('staff', 'staff.receipts.print')<a class="button" href="{{ route('staff.receipts.print', $order) }}" data-receipt-modal data-receipt-label="{{ \App\Support\ReceiptTemplates::all()[\App\Support\ReceiptTemplates::defaultForOrder($order)]['label'] }}">Print Receipt</a>@endmoduleRoute
@endsection
@section('content')
@php
    $customerDelivery = $order->isPlacedOnline() && $order->type === 'Delivery';
    $canEditDelivery = $order->canEditDeliveryDetails() && \App\Support\ModuleAccess::allowsRoute('staff', 'staff.orders.delivery-details');
    $canEditFee = $canEditDelivery && $order->canEditDeliveryFee();
    $canEditDiscounts = $order->canEditItemDiscounts() && $order->items->isNotEmpty()
        && \App\Support\ModuleAccess::allowsRoute('staff', 'staff.orders.discounts');
    $legacyDeliveryNote = $customerDelivery && preg_match('/^Customer scheduled delivery for \d{4}-\d{2}-\d{2} at \d{2}:\d{2}\.$/D', $order->notes ?? '');
@endphp
@moduleRoute('staff', 'orders')<x-back-link :fallback="route('orders')" label="Back to Orders" />@endmoduleRoute
<section class="panel order-detail-panel">
    <h2>TMTA POS <span class="badge">{{ $order->status }}</span></h2>
    <div class="order-content-grid">
    <div class="order-items">
    <dl class="detail-grid">
        <div><dt>Customer</dt><dd>{{ $order->customer_name }}</dd></div><div><dt>Cashier</dt><dd>{{ $order->staff_name }}</dd></div>
        <div><dt>Order Type</dt><dd>{{ $order->type }}</dd></div><div><dt>Created</dt><dd>{{ $order->created_at->format('M d, Y h:i A') }}</dd></div>
        <div><dt>Phone</dt><dd>{{ $order->phone ?? '—' }}</dd></div><div><dt>Address</dt><dd>{{ $order->address ?? '—' }}</dd></div>
        @if($order->delivery_landmark)<div><dt>Landmarks / Directions</dt><dd>{{ $order->delivery_landmark }}</dd></div>@endif
        @if($order->delivery_zone)<div><dt>Delivery Zone</dt><dd>{{ $order->delivery_zone }}</dd></div>@endif
        @if($order->customer_received_at)
        <div><dt>Received by customer</dt><dd>{{ $order->customer_received_at->format('M d, Y h:i A') }}</dd></div>
        @endif
        @if($order->isPlacedOnline() && filled($order->payment_method))
        <div><dt>Customer's Payment Choice</dt><dd>{{ $order->payment_method }}</dd></div>
        @endif
        @if($order->customer_payment_reference)
        <div><dt>Customer payment reference</dt><dd>{{ $order->customer_payment_reference }}</dd></div>
        <div><dt>Reference submitted</dt><dd>{{ $order->payment_reference_submitted_at?->format('M d, Y h:i A') }}</dd></div>
        @if($order->customer_payment_reference_screenshot)
            @moduleRoute('staff', 'staff.orders.payment-screenshot')
                <div><dt>Payment screenshot</dt><dd><a href="{{ route('staff.orders.payment-screenshot', $order) }}">Download screenshot</a></dd></div>
            @endmoduleRoute
        @endif
        @elseif($order->payment_reference_expired_at)
        <div><dt>Cancellation reason</dt><dd>Payment reference deadline missed</dd></div>
        @elseif($order->isAwaitingPaymentReference())
        <div><dt>Payment reference due</dt><dd>{{ $order->payment_reference_due_at->format('M d, Y h:i A') }}</dd></div>
        @endif
    </dl>
    <div class="table-scroll"><table class="workspace-table"><thead><tr><th>Item</th><th>Qty / Unit</th><th>Unit Price</th><th>Discount (₱)</th><th>Total</th></tr></thead><tbody>
    @foreach($order->items as $item)
        <tr>
            <td>{{ $item->name }}</td>
            <td>{{ (float) $item->quantity }} {{ $item->unit }}</td>
            <td>₱{{ number_format($item->unit_price, 2) }}</td>
            <td>
                @if($canEditDiscounts)
                    <label class="sr-only no-print" for="itemDiscount{{ $item->id }}">Discount for {{ $item->name }} (pesos)</label>
                    <input id="itemDiscount{{ $item->id }}" class="order-item-discount no-print" name="discounts[{{ $item->id }}]"
                        type="text" inputmode="decimal" enterkeyhint="done" maxlength="11" form="staffOrderDiscounts" required
                        data-discount-on-enter aria-describedby="staffDiscountHint"
                        value="{{ old('discounts.'.$item->id, number_format($item->discount_amount, 2, '.', '')) }}">
                    <span class="order-detail-print">₱{{ number_format($item->discount_amount, 2) }}</span>
                @else
                    ₱{{ number_format($item->discount_amount, 2) }}
                @endif
            </td>
            <td>₱{{ number_format($item->total_amount, 2) }}</td>
        </tr>
    @endforeach
    </tbody></table></div>
    @if($canEditDiscounts)
        <form id="staffOrderDiscounts" class="no-print" method="POST" action="{{ route('staff.orders.discounts', $order) }}" data-preserve-scroll>
            @csrf @method('PATCH')
            <input type="hidden" name="version" value="{{ $order->version }}">
            <p id="staffDiscountHint" class="muted order-discount-hint">Press Enter to save discounts.</p>
        </form>
    @endif
    </div>
    <div class="summary-list order-summary">
        <div><span>Subtotal</span><strong>₱{{ number_format($order->subtotal, 2) }}</strong></div>
        <div><strong>Total Discount</strong><strong>{{ $order->discount_amount > 0 ? '−' : '' }}₱{{ number_format($order->discount_amount, 2) }}</strong></div>
        <div class="order-delivery-fee">
            @if($canEditFee)
                <label for="staffDeliveryFee">Delivery Fee</label>
                <input id="staffDeliveryFee" name="delivery_fee" type="text" inputmode="decimal" maxlength="10" required
                    form="staffDeliveryDetails" value="{{ old('delivery_fee', $order->delivery_fee) }}" class="no-print">
                <strong class="order-detail-print">₱{{ number_format($order->delivery_fee, 2) }}</strong>
            @else
                <span>Delivery Fee</span><strong>₱{{ number_format($order->delivery_fee, 2) }}</strong>
            @endif
        </div>
        <div class="grand-total"><span>Total</span><strong>₱{{ number_format($order->total_amount, 2) }}</strong></div>
        @if(!$order->isDraft() && $order->status !== 'Cancelled')
        <div><span>Amount Paid · {{ $order->payment_status }}</span><strong>₱{{ number_format($order->paid_amount, 2) }}</strong></div>
        <div class="order-balance-due"><span>Balance Due</span><strong>₱{{ number_format($order->balance, 2) }}</strong></div>
        @endif
    </div>
    </div>
    @if($customerDelivery)
        <section class="order-delivery-schedule" aria-labelledby="staffDeliveryHeading">
            <h3 id="staffDeliveryHeading">{{ $order->delivery_details_pending ? 'Customer requested delivery date' : 'Scheduled delivery date' }}</h3>
            @if($canEditDelivery)
                <form id="staffDeliveryDetails" class="no-print" method="POST" action="{{ route('staff.orders.delivery-details', $order) }}" data-preserve-scroll>
                    @csrf @method('PATCH')
                    <input type="hidden" name="version" value="{{ $order->version }}">
                    <label for="staffDeliveryDate" class="sr-only">Delivery date</label>
                    <input id="staffDeliveryDate" name="delivery_date" type="date" required min="{{ today()->toDateString() }}"
                        value="{{ old('delivery_date', $order->scheduled_at->toDateString()) }}">
                    <button type="submit">Save delivery details</button>
                </form>
                <strong class="order-detail-print">{{ $order->scheduled_at->format('M j, Y') }}</strong>
            @else
                <strong>{{ $order->scheduled_at->format('M j, Y') }}</strong>
            @endif
        </section>
    @endif
    @if($order->notes && !$legacyDeliveryNote)<p class="preserve-lines order-notes">{{ $order->notes }}</p>@endif
    @if($order->isDraft())<p class="muted">This {{ strtolower($order->status) }} order has not reserved stock. Prices and availability are checked again at checkout.</p>@endif
</section>
@if($order->payments->isNotEmpty())
<section class="panel"><h2>Payments Received</h2><div class="table-scroll"><table class="workspace-table"><thead><tr><th>Date</th><th>Method</th><th>Reference</th><th>Received By</th><th>Applied</th><th>Tendered</th><th>Change</th><th class="no-print">Receipt</th></tr></thead><tbody>
@foreach($order->payments as $payment)<tr><td>{{ $payment->created_at->format('M d, Y h:i A') }}</td><td>{{ $payment->method }}</td><td>{{ $payment->reference ?? '—' }}</td><td>{{ $payment->staff_name }}</td><td>₱{{ number_format($payment->amount, 2) }}</td><td>₱{{ number_format($payment->tendered, 2) }}</td><td>₱{{ number_format($payment->tendered - $payment->amount, 2) }}</td><td class="no-print">
@if(isset(\App\Support\ReceiptTemplates::forOrder($order)['payment']))
@moduleRoute('staff', 'staff.receipts.show')<a href="{{ route('staff.receipts.show', ['order' => $order, 'template' => 'payment', 'payment' => $payment->id, 'print' => 1]) }}" data-receipt-modal data-receipt-label="Payment">Print Receipt</a>@endmoduleRoute
@endif
</td></tr>@endforeach
</tbody></table></div></section>
@endif
<div class="two-columns no-print order-management-grid">
    @if(!in_array($order->status, ['Completed', 'Cancelled']) && (\App\Support\ModuleAccess::allows('staff', 'orders') || ($order->isDraft() && \App\Support\ModuleAccess::allows('staff', 'pos'))))
    <section class="panel order-actions-panel"><h2>Order Actions <span class="order-current-status">{{ $order->status }}</span></h2>
        <div class="order-action-buttons">
        @if($order->isDraft())@moduleRoute('staff', 'pos')<a class="button" href="{{ route('pos', ['order' => $order->id]) }}">Resume in POS</a>@endmoduleRoute
        @else
            @php($next = match($order->status) { 'Pending' => 'Processing', 'Processing' => 'Ready', 'Ready' => $order->type === 'Delivery' ? 'Out for Delivery' : 'Completed', 'Out for Delivery' => 'Completed', default => null })
            @if($next && \App\Support\ModuleAccess::allows('staff', 'orders'))
                @if($order->delivery_details_pending)
                    <p class="muted order-completion-hint">Confirm the delivery date and fee before processing.</p>
                @elseif($order->isAwaitingPaymentReference())
                    <button type="button" disabled>Waiting for payment reference</button>
                @elseif($next === 'Completed' && $order->canConfirmDeliveryReceipt())
                    <p class="muted order-completion-hint">Waiting for the customer to confirm receipt.</p>
                @elseif($next === 'Completed' && $order->balance > 0)
                    <button type="button" disabled title="Record the remaining payment before completing this order">Payment required to complete</button>
                    <span class="muted order-completion-hint">Collect the remaining balance to enable completion.</span>
                @else
                    <form method="POST" action="{{ route('staff.orders.status', $order) }}" data-preserve-scroll>@csrf @method('PATCH')
                        <input type="hidden" name="version" value="{{ $order->version }}"><input type="hidden" name="status" value="{{ $next }}"><button>{{ $next === 'Completed' && $order->customer_received_at ? 'Complete Order' : 'Mark '.$next }}</button>
                    </form>
                @endif
            @endif
        @endif
        @if($order->paid_amount == 0 && $order->status !== 'Out for Delivery' && \App\Support\ModuleAccess::allows('staff', 'orders'))
        <form class="form-actions" method="POST" action="{{ route('staff.orders.status', $order) }}" data-confirm="Cancel this order? Any deducted stock will be restored." data-preserve-scroll>@csrf @method('PATCH')
            <input type="hidden" name="version" value="{{ $order->version }}"><input type="hidden" name="status" value="Cancelled"><button class="danger">Cancel Order</button>
        </form>
        @elseif($order->paid_amount > 0)<p class="muted">Orders with received payments need a refund arranged by an administrator before cancellation.</p>@endif
        </div>
    </section>
    @endif
    @if(!$order->isDraft() && !$order->delivery_details_pending && $order->status !== 'Cancelled' && $order->balance > 0 && \App\Support\ModuleAccess::allows('staff', 'orders'))
    @php($recordPaymentMethod = old('method', $order->isPlacedOnline() && $order->payment_method === 'Online' ? 'Online' : 'Cash'))
    @php($recordPaymentOnline = $recordPaymentMethod === 'Online')
    <section class="panel order-payment-panel"><h2>Record Payment <span class="order-balance">₱{{ number_format($order->balance, 2) }} due</span></h2><form method="POST" action="{{ route('staff.orders.payment', $order) }}" data-record-payment data-preserve-scroll>@csrf
        <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
        <div class="form-grid"><label>Method<select name="method">@foreach(\App\Models\Order::PAYMENT_METHODS as $method)<option @selected($recordPaymentMethod === $method)>{{ $method }}</option>@endforeach</select></label>
        <label>Amount Received<input name="amount" type="number" min="0.01" max="99999999" step="0.01" required value="{{ old('amount', $order->balance) }}"></label>
        <div class="full" data-payment-reference-field @if(!$recordPaymentOnline) hidden @endif>
            <label>Reference<input name="reference" maxlength="255" @required($recordPaymentOnline) @disabled(!$recordPaymentOnline)
                value="{{ old('reference', (float) $order->paid_amount === 0.0 ? $order->customer_payment_reference : null) }}"></label>
            @if($order->customer_payment_reference && (float) $order->paid_amount === 0.0)
                <p class="muted">Verify the customer’s reference against the transfer before recording payment.</p>
            @endif
        </div></div>
        <div class="form-actions"><button>Record Payment</button></div>
    </form></section>
    @endif
</div>
@endsection
