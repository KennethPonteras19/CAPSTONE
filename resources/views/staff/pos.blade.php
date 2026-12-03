
@extends('staff.layout')

@section('title', 'Point of Sale')
@section('subtitle', $draft ? 'Resuming '.$draft->display_number : 'Select items and create an order.')

@section('actions')
    @moduleRoute('staff', 'staff.receipts.index')<a class="button secondary" href="{{ route('staff.receipts.index') }}">Receipt Templates</a>@endmoduleRoute
    @moduleRoute('staff', 'orders')
        <a class="button secondary" href="{{ route('orders', ['status' => 'Held']) }}">Held Orders</a>
    @endmoduleRoute
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/staff/pos-workflow.css') }}?v={{ filemtime(public_path('css/staff/pos-workflow.css')) }}">
@include('partials.delivery-address-suggestion-assets')
@endpush

@section('content')
@moduleRoute('staff', 'orders')<x-back-link :fallback="route('orders')" label="Back to Orders" />@endmoduleRoute
<div id="posError" class="notice error" role="alert" hidden></div>

<div class="pos-workspace"
     id="posApp"
     data-checkout="{{ route('pos.checkout') }}"
     data-catalog="{{ route('staff.catalog') }}"
     data-key="{{ (string) \Illuminate\Support\Str::uuid() }}">

    <div class="pos-mobile-tools">
        <button type="button" class="secondary" id="openPosNavigation" aria-haspopup="dialog" aria-controls="posNavigationDialog">☰ Menu</button>
        <button type="button" class="primary" id="openPosCart" aria-haspopup="dialog" aria-controls="posCartDialog">Cart (<span id="mobileItemCount">0</span>) &amp; Summary</button>
    </div>
    <nav class="pos-tabs" role="tablist" aria-label="Transaction steps">
        <button type="button" id="tab-order" role="tab" aria-selected="true" aria-controls="step-order" data-step="0"><span class="step-number">1</span> Order Details<span class="step-check" hidden aria-label="Completed">✓</span></button>
        <button type="button" id="tab-customer" role="tab" aria-selected="false" aria-controls="step-customer" tabindex="-1" data-step="1"><span class="step-number">2</span> Customer &amp; Delivery Details<span class="step-check" hidden aria-label="Completed">✓</span></button>
        <button type="button" id="tab-payment" role="tab" aria-selected="false" aria-controls="step-payment" tabindex="-1" data-step="2"><span class="step-number">3</span> Payment &amp; Checkout</button>
    </nav>
    <div class="pos-stage">
        <div class="pos-panels">
            <section id="step-order" class="pos-step" role="tabpanel" aria-labelledby="tab-order">
                <div class="pos-order-grid">
                    <section class="pos-catalog" aria-label="Product and consumables catalog">        <div class="workspace-toolbar">
            <input id="productSearch" placeholder="Search products and consumables…" aria-label="Search catalog" maxlength="255"
                   autocomplete="off" data-product-suggestions="{{ route('pos.product-suggestions') }}">

            <select id="categoryFilter" aria-label="Category">
                <option value="">All categories</option>
                @foreach($products->pluck('category')->unique()->sort() as $category)
                    <option>{{ $category }}</option>
                @endforeach
            </select>

            <button type="button" class="secondary" id="refreshCatalog">Refresh</button>
        </div>

        <p class="sync-note" id="catalogStatus">Catalog refreshes every 30 seconds.</p>
        <div class="catalog-grid" id="productGrid" tabindex="0" aria-label="Products and consumables"></div>

        <noscript>
            <p class="notice error">Enable JavaScript to use Point of Sale.</p>
        </noscript>
</section>
                </div>
                <footer class="pos-step-actions"><button type="button" class="primary" data-step="1">Continue to Customer Details</button></footer>
            </section>
            <section id="step-customer" class="pos-step" role="tabpanel" aria-labelledby="tab-customer" hidden>
                <div class="panel pos-scroll" tabindex="0" aria-label="Customer and delivery information"><h2>Customer &amp; Delivery Details</h2>        <div class="form-grid">

            
        <label class="full" for="customerType">
            Customer Type
            <select id="customerType">
                <option value="walkin" @selected(!$draft?->customer_id)>New Customer</option>
                <option value="existing" @selected((bool) $draft?->customer_id)>Existing Customer</option>
            </select>
        </label>

        @php($selectedCustomer = $customers->firstWhere('id', $draft?->customer_id))
        <label class="full" for="existingCustomerSearch" id="existingCustomerField" @if(!$draft?->customer_id) hidden @endif>
            Select Existing Customer
            <input id="existingCustomerSearch" type="text" autocomplete="off" maxlength="255"
                placeholder="Search by name or contact number" value="{{ $selectedCustomer?->name }}">
        </label>
        <input type="hidden" id="customerId" value="{{ $selectedCustomer?->id }}">

        <label for="customerName">
            Customer Name
            <input
                id="customerName"
                name="customer_name"
                type="text"
                maxlength="255"
                placeholder="Type or select a customer"
                list="customerOptions"
                value="{{ in_array($draft?->customer_name, ['Walk-in', 'POS Customer'], true) ? '' : $draft?->customer_name }}"
            >
            <datalist id="customerOptions">
                @foreach($customers as $customer)
                    <option value="{{ $customer->name }}"></option>
                @endforeach
            </datalist>
        </label>

        <label for="customerPhone">
            Contact Number
            <input
                id="customerPhone"
                name="customer_phone"
                type="tel"
                maxlength="40"
                placeholder="Enter contact number (optional)"
                value="{{ $draft?->phone }}"
            >
        </label>

        <p class="sync-note full" id="customerHelpText">
            Type a customer name to add a new customer automatically, or choose one from the list.
        </p>


            <label class="full" for="orderType">Order Type
                <select id="orderType" name="type" required>
                    <option value="Pickup" @selected(in_array($draft?->type, [null, 'Walk-in', 'Pickup'], true))>Pickup</option>
                    <option value="Delivery" @selected(($draft?->type ?? '') === 'Delivery')>Delivery</option>
                </select>
            </label>

            <!-- DELIVERY LOCATION -->
            <div class="full delivery-location" id="deliveryDetails" hidden>
                <div data-delivery-address-field>
                    <label for="deliveryAddress">Exact Delivery Address
                        <textarea id="deliveryAddress" maxlength="2000" minlength="8" rows="3" autocomplete="off"
                            aria-describedby="deliveryAddressHelp" aria-controls="deliveryAddressSuggestions">{{ $draft?->address }}</textarea>
                    </label>
                    @include('partials.delivery-address-suggestions', [
                        'addressSuggestionsUrl' => route('pos.address-suggestions'),
                        'addressHelpClass' => 'delivery-address-help',
                    ])
                    <p id="deliveryAddressHelp" class="delivery-address-help">Type a street, barangay, or city to search. Include the house or building number in the final address.</p>
                </div>
                <label for="deliveryLandmark">Landmarks and Directions (optional)
                    <textarea id="deliveryLandmark" maxlength="1000" rows="3" placeholder="Nearby landmark, gate color, or other helpful directions">{{ $draft?->delivery_landmark }}</textarea>
                </label>
                <label for="deliveryFee">Delivery Fee
                    <input id="deliveryFee" type="number" min="0" max="1000000" step="0.01"
                        value="{{ $draft?->delivery_fee ?? 0 }}" required>
                </label>
            </div>

</div>
                <footer class="pos-step-actions"><button type="button" class="secondary" data-step="0">Back to Order Details</button><button type="button" class="primary" data-step="2">Continue to Payment</button></footer>
            </section>
            <section id="step-payment" class="pos-step" role="tabpanel" aria-labelledby="tab-payment" hidden>
                <div class="panel pos-scroll" tabindex="0" aria-label="Payment information"><h2>Payment &amp; Checkout</h2>
                    <div class="form-grid">
            <label for="paymentMethod">Payment Method
                <select id="paymentMethod">
                    @foreach(\App\Models\Order::POS_PAYMENT_METHODS as $method)
                        <option value="{{ $method }}">{{ $method === 'Charge' ? 'Charge (Pay Later)' : $method }}</option>
                    @endforeach
                </select>
            </label>

            <label for="amountTendered">Amount Received
                <input id="amountTendered" type="number" min="0" max="99999999" step="0.01" value="0">
            </label>

            <label class="full" for="paymentReference">Payment Reference
                <input id="paymentReference" maxlength="255" placeholder="Required for Online">
            </label>

            <label class="full" for="orderNotes">Notes
                <textarea id="orderNotes" maxlength="2000">{{ $draft?->notes }}</textarea>
            </label>
        </div>

        <div class="summary-list">
            <div><span>Change</span><strong id="changeDue">₱0.00</strong></div>
            <div><span>Remaining Balance</span><strong id="balanceDue">₱0.00</strong></div>
        </div>

        <p class="sync-note">
            Use Charge for an unpaid order. Partial payments require a customer.
            Held orders and quotations do not reserve stock.
        </p>


                </div>
                <footer class="pos-step-actions"><button type="button" class="secondary" data-step="1">Back to Customer Details</button><button type="button" class="primary" data-save="checkout">Complete Transaction</button></footer>
            </section>
        </div>
        <div class="pos-order-rail">
            <section class="panel pos-cart"><header class="pos-cart-heading"><h2>Current Order <small id="cartLineCount">(0 items)</small></h2><button type="button" class="danger" id="clearCart">Clear Cart</button></header><div id="cartItems" class="pos-scroll" tabindex="0" aria-label="Cart items"></div></section>
        <aside class="panel pos-summary" tabindex="0" aria-label="Order summary">
            <h2>Order Summary</h2>
            <p id="summaryCustomer">Select a customer</p><p class="sync-note" id="summaryOrderType">Pickup</p>
            <details class="summary-products"><summary>Selected items</summary><div id="summaryItems" tabindex="0" aria-label="Selected items"></div></details>
                    <div class="summary-list">
            <div><span>Subtotal (<span id="itemCount">0</span> items)</span><strong id="subtotal">₱0.00</strong></div>
            <div><span>Discount</span><strong id="discountTotal">₱0.00</strong></div>
        </div>

<div class="summary-list"><div><span>Delivery fee</span><strong id="summaryDeliveryFee">₱0.00</strong></div></div>

        <div class="summary-list">
            <div class="grand-total">
                <span>Total</span>
                <strong id="grandTotal">₱0.00</strong>
            </div>
        </div>


            <p class="sync-note" id="summaryPayment"></p>
            <p id="orderReview" class="sync-note" aria-live="polite"></p>
                    <div class="checkout-actions">
            <button type="button" class="secondary" data-save="hold">Hold Order</button>
            <button type="button" class="secondary" data-save="quote">Save Quotation</button>
            @moduleRoute('staff', 'orders')<a class="ui-back" href="{{ route('orders') }}">Return to Orders</a>@endmoduleRoute
        </div>

        </aside>
        </div>
    </div>
    <dialog id="posCartDialog" class="pos-mobile-dialog" aria-labelledby="posCartTitle">
        <header><h2 id="posCartTitle">Cart &amp; Order Summary</h2><button type="button" class="secondary" id="closePosCart">Close</button></header>
        <div id="posCartContent"></div>
    </dialog>
    <dialog id="posNavigationDialog" class="pos-mobile-dialog" aria-labelledby="posNavigationTitle">
        <header><h2 id="posNavigationTitle">Navigation</h2><button type="button" class="secondary" id="closePosNavigation">Close</button></header>
        <div id="posNavigationContent"></div>
    </dialog>
</div>
@endsection

@push('scripts')
<script nonce="{{ Vite::cspNonce() }}">
    window.staffPosData = {
        products: {{ \Illuminate\Support\Js::from($products) }},
        customers: {{ \Illuminate\Support\Js::from($customers) }},
        draft: {{ \Illuminate\Support\Js::from($draft) }}
    };
</script>

@include('partials.product-search')
<script nonce="{{ Vite::cspNonce() }}" src="{{ asset('js/staff-pos.js') }}?v={{ filemtime(public_path('js/staff-pos.js')) }}" defer></script>
@endpush
