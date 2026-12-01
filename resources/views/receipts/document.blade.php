<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $definition['label'] }} · {{ $order->display_number }}</title>
    <link rel="stylesheet" href="{{ asset('css/receipts.css') }}?v={{ filemtime(public_path('css/receipts.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body class="receipt-preview">
    <nav class="print-toolbar no-print">
        <x-back-link :fallback="$backUrl ?? route($prefix.'.index', ['order' => $order->id])" :label="isset($backUrl) ? 'Back' : 'Back to Receipt Templates'" />
        <button type="button" id="print-receipt">Print / Save PDF</button>
    </nav>
    <article class="receipt-paper">
        <header class="receipt-header">
            <h1 class="receipt-store-name">TMTA Hardware and Construction Supplies</h1>
            <h2>{{ $definition['title'] }}</h2>
            <p>INTERNAL RECORD</p>
            <p>NOT A BIR TAX INVOICE</p>

        </header>
        <dl class="receipt-meta">
            @if($legacy ?? false)<div><dt>Payment method</dt><dd>Not recorded</dd></div>@endif
            <div class="strong"><dt>Reference No.</dt><dd>{{ $template === 'payment' ? 'PAY-'.$payment->id : ($template === 'invoice-preview' ? 'PREVIEW-'.$order->display_number : $order->display_number) }}</dd></div>
            @if($template === 'delivery')
                <div><dt>Sales reference</dt><dd>{{ $order->display_number }}</dd></div>
                <div><dt>Delivery date</dt><dd>{{ $order->completed_at?->format('d M Y') ?? 'Not recorded' }}</dd></div>
                <div><dt>Customer</dt><dd>{{ $order->customer_name }}</dd></div>
                <div><dt>Address</dt><dd>{{ $order->address ?? 'Not recorded' }}</dd></div>
                @if($order->delivery_landmark)<div><dt>Landmarks / directions</dt><dd>{{ $order->delivery_landmark }}</dd></div>@endif
                @if($order->delivery_zone)<div><dt>Delivery zone</dt><dd>{{ $order->delivery_zone }}</dd></div>@endif
                <div><dt>Delivery status</dt><dd>{{ $order->status === 'Completed' ? 'Delivered' : $order->status }}</dd></div>
            @elseif($template === 'quotation')
                <div><dt>Prepared</dt><dd>{{ $order->created_at->format('d M Y') }}</dd></div>
                <div><dt>Valid until</dt><dd>Not specified</dd></div>
                <div><dt>Customer</dt><dd>{{ $order->customer_name }}</dd></div>
                <div><dt>Prepared by</dt><dd>{{ $order->staff_name }}</dd></div>
            @else
                @if($template === 'invoice-preview')
                    <div><dt>Prototype</dt><dd>NOT VALID FOR ISSUANCE</dd></div>
                    <div><dt>Sales reference</dt><dd>{{ $order->display_number }}</dd></div>
                    <div><dt>Order status</dt><dd>{{ $order->status }}</dd></div>
                @endif
                <div><dt>Date / Time</dt><dd>{{ ($payment?->created_at ?? $order->placed_at ?? $order->created_at)->format('d M Y h:i A') }}</dd></div>
                @if($template === 'cash-sale')
                    <div><dt>Cashier</dt><dd>{{ $order->staff_name }}</dd></div>
                    <div><dt>Payment</dt><dd>Cash</dd></div>
                @else
                    <div><dt>Customer</dt><dd>{{ $order->customer_name }}</dd></div>
                @endif
                @if($template === 'charge-sale')
                    <div><dt>Due date</dt><dd>Not specified</dd></div>
                    <div><dt>Status</dt><dd>{{ strtoupper($order->payment_status) }}</dd></div>
                @elseif($template === 'payment')
                    <div><dt>Sales reference</dt><dd>{{ $order->display_number }}</dd></div>
                    <div><dt>Payment method</dt><dd>{{ $payment->method }}</dd></div>
                    <div><dt>Received by</dt><dd>{{ $payment->staff_name }}</dd></div>
                    @if($payment->reference)<div><dt>Payment reference</dt><dd>{{ $payment->reference }}</dd></div>@endif
                @endif
            @endif
        </dl>
        <section class="receipt-items">
            <h3>{{ $template === 'delivery' ? 'ITEM / QUANTITY' : 'ITEM / QTY / UNIT PRICE' }}</h3>
            @if($template === 'payment')
                <div class="receipt-item"><strong>Payment toward {{ $order->display_number }}</strong><div class="receipt-line"><span>1 × —</span><span>₱{{ number_format($payment->amount, 2) }}</span></div></div>
            @else
                @foreach($order->items as $item)
                    <div class="receipt-item"><strong>{{ $item->name }}</strong>
                        @if($template === 'delivery')<div class="receipt-line"><span>Quantity</span><span>{{ (float) $item->quantity }} {{ $item->unit }}</span></div>
                        @else<div class="receipt-line"><span>{{ (float) $item->quantity }} {{ $item->unit }} × {{ $item->unit_price === null ? 'Not recorded' : '₱'.number_format($item->unit_price, 2) }}</span><span>₱{{ number_format($item->total_amount, 2) }}</span></div>
                            @if($item->discount_amount > 0)<div class="receipt-line"><span>Item discount (included)</span><span>−₱{{ number_format($item->discount_amount, 2) }}</span></div>@endif
                        @endif
                    </div>
                @endforeach
            @endif
        </section>
        <dl class="receipt-totals">
            @if($template === 'delivery')
                @foreach(['Driver', 'Received by', 'Signature', 'Date / Time'] as $label)<div><dt>{{ $label }}</dt><dd>________________</dd></div>@endforeach
            @elseif($template === 'payment')
                <div><dt>Previous balance</dt><dd>₱{{ number_format($previousBalance, 2) }}</dd></div>
                <div><dt>Amount received</dt><dd>₱{{ number_format($payment->amount, 2) }}</dd></div>
                <div class="strong"><dt>BALANCE REMAINING</dt><dd>₱{{ number_format($remainingBalance, 2) }}</dd></div>
                <div><dt>Tendered</dt><dd>₱{{ number_format($payment->tendered, 2) }}</dd></div>
                <div><dt>Change</dt><dd>₱{{ number_format(max(0, $payment->tendered - $payment->amount), 2) }}</dd></div>
            @else
                <div><dt>Subtotal</dt><dd>₱{{ number_format($order->subtotal, 2) }}</dd></div>
                @if($order->discount_amount > 0)<div><dt>Discount</dt><dd>−₱{{ number_format($order->discount_amount, 2) }}</dd></div>@endif
                @if($order->delivery_fee > 0)<div><dt>Delivery fee</dt><dd>₱{{ number_format($order->delivery_fee, 2) }}</dd></div>@endif
                <div class="strong"><dt>{{ $template === 'quotation' ? 'ESTIMATED TOTAL' : ($template === 'invoice-preview' ? 'TRANSACTION TOTAL' : 'TOTAL') }}</dt><dd>₱{{ number_format($order->total_amount, 2) }}</dd></div>
                @if($template === 'cash-sale')
                    <div><dt>Cash tendered</dt><dd>₱{{ number_format($order->payments->sum('tendered'), 2) }}</dd></div>
                    <div><dt>Change</dt><dd>₱{{ number_format(max(0, $order->payments->sum('tendered') - $order->payments->sum('amount')), 2) }}</dd></div>
                @elseif($template === 'charge-sale')
                    <div><dt>Payments received</dt><dd>₱{{ number_format($order->paid_amount, 2) }}</dd></div>
                    <div class="strong"><dt>BALANCE DUE</dt><dd>₱{{ number_format($order->balance, 2) }}</dd></div>
                @endif
            @endif
        </dl>
        <footer class="receipt-footer"><p>{{ $definition['note'] }}</p><p>Generated for TMTA capstone demonstration</p></footer>
    </article>
    <script nonce="{{ Vite::cspNonce() }}">
        document.getElementById('print-receipt').addEventListener('click', () => window.print());
    </script>
    @if($autoPrint ?? false)<script nonce="{{ Vite::cspNonce() }}" src="{{ asset('js/receipt-print.js') }}" defer></script>@endif
</body>
</html>
