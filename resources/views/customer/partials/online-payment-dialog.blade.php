<dialog id="online-payment-dialog" class="service-info-dialog online-payment-dialog" aria-labelledby="online-payment-title" data-online-payment-dialog>
    <header class="service-dialog-header">
        <h2 id="online-payment-title">Online payment</h2>
        <form method="dialog">
            <button type="submit" class="service-dialog-close" aria-label="Close payment details" autofocus>&times;</button>
        </form>
    </header>
    <div class="service-dialog-content">
        <dl class="online-payment-summary">
            <div><dt>Order number</dt><dd>{{ $order->display_number }}</dd></div>
            <div><dt>Balance due</dt><dd data-dialog-balance>₱{{ number_format($order->balance, 2) }}</dd></div>
        </dl>
        <p>Scan the GCash or BDO code in your payment app.</p>
        @php($paymentImagePath = 'images/customer-payment/online-payment-qr.jpg')
        @php($paymentImage = asset($paymentImagePath).'?v='.filemtime(public_path($paymentImagePath)))
        <a class="online-payment-image" href="{{ $paymentImage }}" target="_blank" rel="noopener"
            aria-label="Open full-size GCash and BDO payment QR codes">
            <span>Open full-size GCash and BDO payment QR codes</span>
            <img src="{{ $paymentImage }}" width="1410" height="2000" alt="TMTA Hardware's GCash and BDO payment QR codes and account details">
        </a>

        @php($awaitingReference = $order->isAwaitingPaymentReference())
        @if($awaitingReference || $order->canAttachPaymentReferenceScreenshot())
            <div class="online-payment-reference" data-payment-reference-panel>
                @if($awaitingReference)
                <p>Time left to submit your reference <time role="timer" datetime="{{ $order->payment_reference_due_at->toIso8601String() }}" data-reference-deadline="{{ $order->payment_reference_due_at->getTimestampMs() }}"></time></p>
                <p>Enter the reference number after transferring payment. The order cancels automatically if the timer runs out.</p>
                @endif
                <form method="POST" enctype="multipart/form-data" action="{{ route('customer.checkout.payment-reference', ['number' => $order->display_number]) }}" @if($awaitingReference) data-payment-reference-form @else data-payment-screenshot-form @endif>
                    @csrf
                    @if($awaitingReference)
                        <label for="customerPaymentReference">Online payment reference number</label>
                        <input id="customerPaymentReference" name="reference" type="text" maxlength="100" required autocomplete="off" spellcheck="false" aria-describedby="paymentReferenceFeedback">
                    @else
                        <input type="hidden" name="reference" value="{{ $order->customer_payment_reference }}">
                    @endif
                    <label for="customerPaymentScreenshot">Payment screenshot{{ $awaitingReference ? ' (optional)' : '' }}</label>
                    <input id="customerPaymentScreenshot" name="screenshot" type="file" accept="image/jpeg,image/png,image/webp" aria-describedby="paymentScreenshotHelp paymentReferenceFeedback" @required(!$awaitingReference)>
                    <small id="paymentScreenshotHelp">JPG, PNG or WebP, up to 5 MB.</small>
                    <button type="submit" class="dashboard-page">{{ $awaitingReference ? 'Submit reference' : 'Upload screenshot' }}</button>
                    <p id="paymentReferenceFeedback" role="status" data-payment-reference-feedback>{{ $errors->first('screenshot') ?: $errors->first('reference') }}</p>
                </form>
            </div>
        @endif
        @if($order->payment_reference_due_at)
            <p data-payment-reference-received @if($order->customer_payment_reference === null) hidden @endif>Payment reference submitted. Staff will verify your payment.</p>
        @else
            <p>Send your payment confirmation and order number to the store for staff verification.</p>
        @endif
    </div>
</dialog>
