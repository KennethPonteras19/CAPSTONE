<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Checkout - TMTA Construction Supply</title>

    @include('customer.partials.assets')
    <link rel="stylesheet" href="{{ asset('css/costumerkiosk_css/checkout.css') . '?v=' . filemtime(public_path('css/costumerkiosk_css/checkout.css')) }}">
</head>

<body class="dashboard-theme customer-theme">

    <!-- =========================
         SIDEBAR
    ========================== -->

    @include('customer.partials.sidebar')



    <!-- =========================
         MAIN CONTENT
    ========================== -->

    <main class="main-content">




        <!-- =========================
             CHECKOUT
        ========================== -->

        <section class="checkout-page">


            <div class="checkout-header">

                <div>

                    <h1>
                        Checkout
                    </h1>

                    <p>
                        Choose how you would like to receive your order.
                    </p>

                </div>


                <button
                    type="button"
                    class="back-cart-button"
                    @disabled(!\App\Support\ModuleAccess::allows('customer', 'cart')) onclick="goBackToCart()">

                    ← Back to Cart

                </button>

            </div>



            <div class="checkout-layout">


                <!-- =========================
                     LEFT SIDE
                ========================== -->

                <div class="checkout-form">


                    <!-- ORDER METHOD -->

                    <div class="checkout-card">

                        <h2>
                            Order Method
                        </h2>


                        <p class="schedule-description">

                            Select whether you want to pick up your order
                            or have it delivered.

                        </p>



                        <div class="fulfillment-options">


                            <!-- PICK UP -->

                            <div
                                class="fulfillment-option selected"
                                id="pickupOption"
                                onclick="changeFulfillment('pickup')">

                                <div class="fulfillment-icon">
                                    🛍
                                </div>


                                <div>

                                    <strong>
                                        Pick Up
                                    </strong>

                                    <span>
                                        Pick up your order at the store
                                    </span>

                                </div>

                            </div>



                            <!-- DELIVERY -->

                            <div
                                class="fulfillment-option"
                                id="deliveryOption"
                                onclick="changeFulfillment('delivery')">

                                <div class="fulfillment-icon">
                                    🚚
                                </div>


                                <div>

                                    <strong>
                                        Delivery
                                    </strong>

                                    <span>
                                        Have your order delivered
                                    </span>

                                </div>

                            </div>


                        </div>

                    </div>



                    <!-- =========================
                         DELIVERY ADDRESS
                    ========================== -->

                    <div class="checkout-card" id="checkoutDeliveryAddressCard" style="display: none;">

                        <h2>Delivery Address &amp; Landmarks</h2>

                        <div class="schedule-fields">
                            <div class="checkout-field" id="deliveryAddressField">
                                <label for="address">Exact delivery address</label>
                                <textarea id="address" rows="3" maxlength="2000" minlength="8" required
                                    aria-describedby="deliveryAddressHelp" autocomplete="shipping street-address"
                                    aria-controls="deliveryAddressSuggestions">{{ $customer->address }}</textarea>
                                <ul id="deliveryAddressSuggestions" class="checkout-address-suggestions" aria-label="Matching delivery addresses"
                                    data-url="{{ route('customer.checkout.address-suggestions') }}" hidden></ul>
                                <small id="deliveryAddressSearchStatus" class="address-help checkout-address-status" role="status"></small>
                                <small id="deliveryAddressSource" class="address-help" hidden>Address data © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap contributors</a></small>
                                <small class="address-help" id="deliveryAddressHelp">Type a street, barangay, or city to search. Include the house or building number in the final address.</small>
                            </div>
                            <div class="checkout-field">
                                <label for="deliveryLandmarks">Landmarks and directions (optional)</label>
                                <textarea id="deliveryLandmarks" rows="3" maxlength="1000"
                                    placeholder="Nearby landmark, gate color, or other helpful directions"></textarea>
                            </div>
                        </div>

                    </div>



                    <!-- =========================
                         PICKUP SCHEDULE
                    ========================== -->

                    <div
                        class="checkout-card"
                        id="pickupSchedule">

                        <h2>
                            Pickup Schedule
                        </h2>


                        <p class="schedule-description">

                            Select your preferred pickup date.

                        </p>



                        <div class="schedule-fields">


                            <!-- PICKUP DATE -->

                            <div class="checkout-field">

                                <label for="pickupDate">

                                    Pickup Date

                                </label>


                                <input
                                    type="date"
                                    id="pickupDate"
                                    required>

                            </div>



                        </div>

                    </div>



                    <!-- =========================
                         DELIVERY SCHEDULE
                    ========================== -->

                    <div
                        class="checkout-card"
                        id="deliverySchedule"
                        style="display: none;">

                        <h2>
                            Delivery Schedule
                        </h2>


                        <p class="schedule-description">

                            Select your preferred delivery date.

                        </p>



                        <div class="schedule-fields">


                            <!-- DELIVERY DATE -->

                            <div class="checkout-field">

                                <label for="deliveryDate">

                                    Delivery Date

                                </label>


                                <input
                                    type="date"
                                    id="deliveryDate">

                            </div>





                        </div>

                    </div>



                    <!-- =========================
                         CUSTOMER INFORMATION
                    ========================== -->

                    <div class="checkout-card">

                        <h2>
                            Customer Information
                        </h2>



                        <div class="customer-fields">


                            <div class="checkout-field">

                                <label for="customerName">

                                    Full Name

                                </label>


                                <input
                                    type="text"
                                    id="customerName" value="{{ $customer->name }}" maxlength="255"
                                    placeholder="Enter your full name"
                                    required>

                            </div>



                            <div class="checkout-field">

                                <label for="customerContact">

                                    Contact Number

                                </label>


                                <input
                                    type="tel"
                                    id="customerContact" value="{{ $customer->phone }}" maxlength="40"
                                    placeholder="Enter your contact number"
                                    required>

                            </div>


                        </div>

                    </div>


                    <div class="checkout-card">
                        <h2>Payment</h2>
                        <div class="checkout-field">
                            <label for="customerPaymentMethod">Payment method</label>
                            <select id="customerPaymentMethod" required aria-describedby="paymentHelp">
                                <option value="" selected disabled>Choose a payment method</option>
                                @foreach ($paymentMethods as $method)
                                    <option value="{{ $method }}">{{ $method }}</option>
                                @endforeach
                            </select>
                            <small class="payment-help" id="paymentHelp">Online orders give you {{ config('customer.payment_reference_minutes') }} minutes after checkout to submit your payment reference. Staff verify the payment.</small>
                        </div>
                    </div>

                </div>

                <!-- =========================
                     ORDER SUMMARY
                ========================== -->

                <aside class="checkout-summary">

                    <div class="checkout-card">

                        <h2>
                            Order Summary
                        </h2>


                        <div
                            class="checkout-items"
                            id="checkoutItems">
                        </div>



                        <div class="checkout-divider">
                        </div>



                        <div class="checkout-summary-line">

                            <span>
                                Subtotal
                            </span>

                            <strong id="checkoutSubtotal">
                                ₱0.00
                            </strong>

                        </div>



                        <div class="checkout-summary-line">

                            <span>
                                Delivery Fee
                            </span>

                            <strong id="deliveryFee">
                                ₱0.00
                            </strong>

                        </div>



                        <div class="checkout-divider">
                        </div>



                        <div class="checkout-total">

                            <span>
                                Total
                            </span>

                            <strong id="checkoutTotal">
                                ₱0.00
                            </strong>

                        </div>



                        <label class="checkout-privacy-notice" for="checkoutPrivacyAcknowledgment">
                            <input type="checkbox" id="checkoutPrivacyAcknowledgment" name="privacy_acknowledged" required>
                            <span>I acknowledge that TMTA uses my name and contact number to process this order.</span>
                        </label>

                        <button
                            type="button"
                            class="place-order-button"
                            onclick="placeOrder()">

                            Place Order

                        </button>

                    </div>

                </aside>


            </div>

        </section>

    </main>



    @include('customer.partials.backend')
    <script>

        let cart = customerCart.items;
        let placingOrder = false;

        let fulfillmentMethod = "pickup";



        /* =========================================
           LOAD CART
        ========================================= */

        function loadCart() {
            displayCart();
        }



        /* =========================================
           DISPLAY CART
        ========================================= */

        function displayCart() {

            const container =
                document.getElementById(
                    "checkoutItems"
                );


            const subtotalElement =
                document.getElementById(
                    "checkoutSubtotal"
                );


            const deliveryFeeElement =
                document.getElementById(
                    "deliveryFee"
                );


            const totalElement =
                document.getElementById(
                    "checkoutTotal"
                );


            container.innerHTML = "";


            if (
                !cart ||
                cart.length === 0
            ) {

                container.innerHTML = `

                    <div class="empty-cart-message">

                        <p>
                            Your cart is empty.
                        </p>

                    </div>

                `;


                subtotalElement.textContent =
                    "₱0.00";


                deliveryFeeElement.textContent =
                    "₱0.00";


                totalElement.textContent =
                    "₱0.00";


                return;

            }



            let subtotal = 0;



            cart.forEach(function(item) {

                const name =
                    item.name || "Product";


                const quantity =
                    Number(item.quantity) || 1;


                const price =
                    Number(item.price) || 0;


                const itemTotal =
                    quantity * price;


                subtotal += itemTotal;



                const itemElement =
                    document.createElement("div");


                itemElement.className =
                    "checkout-item";


                itemElement.innerHTML = `

                    <div class="checkout-item-info">

                        <strong>
                            ${CustomerWorkspace.escape(name)}
                        </strong>

                        <span>
                            ${quantity} ${CustomerWorkspace.escape(item.unit)} × ₱${price.toFixed(2)}
                        </span>

                    </div>


                    <strong>
                        ₱${itemTotal.toFixed(2)}
                    </strong>

                `;


                container.appendChild(
                    itemElement
                );

            });



            let deliveryFee = 0;



            if (
                fulfillmentMethod ===
                "delivery"
            ) {

                deliveryFee = {{ \Illuminate\Support\Js::from($deliveryFee) }};

            }



            const total =
                subtotal + deliveryFee;



            subtotalElement.textContent =
                "₱" +
                subtotal.toFixed(2);


            deliveryFeeElement.textContent =
                "₱" +
                deliveryFee.toFixed(2);


            totalElement.textContent =
                "₱" +
                total.toFixed(2);

        }



        /* =========================================
           CHANGE FULFILLMENT
        ========================================= */

        function changeFulfillment(method) {

            fulfillmentMethod =
                method;



            const pickupOption =
                document.getElementById(
                    "pickupOption"
                );


            const deliveryOption =
                document.getElementById(
                    "deliveryOption"
                );


            const pickupSchedule =
                document.getElementById(
                    "pickupSchedule"
                );


            const deliverySchedule =
                document.getElementById(
                    "deliverySchedule"
                );


            const deliveryAddressCard =
                document.getElementById(
                    "checkoutDeliveryAddressCard"
                );



            if (
                method === "pickup"
            ) {

                pickupOption.classList.add(
                    "selected"
                );


                deliveryOption.classList.remove(
                    "selected"
                );



                pickupSchedule.style.display =
                    "block";


                deliverySchedule.style.display =
                    "none";


                deliveryAddressCard.style.display =
                    "none";

            }

            else {

                pickupOption.classList.remove(
                    "selected"
                );


                deliveryOption.classList.add(
                    "selected"
                );



                pickupSchedule.style.display =
                    "none";


                deliverySchedule.style.display =
                    "block";


                deliveryAddressCard.style.display =
                    "block";

            }



            displayCart();

        }



        /* =========================================
           GET TOMORROW
        ========================================= */

        function getTomorrow() {
            return {{ \Illuminate\Support\Js::from($minimumDate) }};
        }



        /* =========================================
           SET MINIMUM DATES
        ========================================= */

        function setMinimumDates() {

            const tomorrow =
                getTomorrow();


            const pickupDate =
                document.getElementById(
                    "pickupDate"
                );


            const deliveryDate =
                document.getElementById(
                    "deliveryDate"
                );


            pickupDate.min =
                tomorrow;


            deliveryDate.min =
                tomorrow;

        }



        /* =========================================
           VALIDATE DATE
        ========================================= */

        function isValidDate(dateValue) {
            return Boolean(dateValue) && dateValue >= getTomorrow();
        }



        /* =========================================
           BACK TO CART
        ========================================= */

        function goBackToCart() {
            if (!placingOrder) window.location.href = "{{ route('customer.cart') }}";
        }



        /* =========================================
           PLACE ORDER
        ========================================= */

        async function placeOrder() {
            if (placingOrder) return;


            /* =====================================
               CART
            ====================================== */

            if (
                !cart ||
                cart.length === 0
            ) {

                alert(
                    "Your cart is empty."
                );

                return;

            }



            /*
             * CUSTOMER
             */

            const customerName =
                document.getElementById(
                    "customerName"
                ).value.trim();


            const customerContact =
                document.getElementById(
                    "customerContact"
                ).value.trim();



            if (!customerName) {

                alert(
                    "Please enter your full name."
                );


                document.getElementById(
                    "customerName"
                ).focus();


                return;

            }



            if (!customerContact) {

                alert(
                    "Please enter your contact number."
                );


                document.getElementById(
                    "customerContact"
                ).focus();


                return;

            }



            /* =====================================
               PICKUP
            ====================================== */

            if (
                fulfillmentMethod ===
                "pickup"
            ) {

                const pickupDate =
                    document.getElementById(
                        "pickupDate"
                    ).value;


                /*
                 * DATE
                 */

                if (!pickupDate) {

                    alert(
                        "Please select a pickup date."
                    );

                    return;

                }



                if (
                    !isValidDate(
                        pickupDate
                    )
                ) {

                    alert(
                        "Pickup must be scheduled for tomorrow or a later date."
                    );

                    return;

                }



            }



            /* =====================================
               DELIVERY
            ====================================== */

            if (
                fulfillmentMethod ===
                "delivery"
            ) {

                const deliveryDate =
                    document.getElementById(
                        "deliveryDate"
                    ).value;


                const address =
                    document.getElementById(
                        "address"
                    ).value.trim();



                /*
                 * DATE
                 */

                if (!deliveryDate) {

                    alert(
                        "Please select a delivery date."
                    );

                    return;

                }



                if (
                    !isValidDate(
                        deliveryDate
                    )
                ) {

                    alert(
                        "Delivery must be scheduled for tomorrow or a later date."
                    );

                    return;

                }



                /*
                 * ADDRESS
                 */

                if (address.length < 8) {

                    alert("Enter the full delivery address, including street or house number and city.");

                    document.getElementById("address").scrollIntoView({
                        behavior: "smooth",
                        block: "center"
                    });

                    return;

                }

            }



            /* =====================================
               ORDER SUCCESS
            ====================================== */

            const paymentMethod = document.getElementById('customerPaymentMethod');
            if (!paymentMethod.reportValidity()) return;

            const privacyAcknowledgment = document.getElementById('checkoutPrivacyAcknowledgment');
            if (!privacyAcknowledgment.reportValidity()) return;

            placingOrder = true;
            const button = document.querySelector('.place-order-button');
            button.disabled = true;
            try {
                const result = await CustomerWorkspace.request("{{ route('customer.checkout.store') }}", 'POST', {
                    request_key: customerCart.checkout_key,
                    version: customerCart.version,
                    fulfillment: fulfillmentMethod,
                    payment_method: paymentMethod.value,
                    privacy_acknowledged: privacyAcknowledgment.checked,
                    name: customerName,
                    phone: customerContact,
                    address: fulfillmentMethod === 'delivery' ? document.getElementById('address').value.trim() : null,
                    delivery_landmark: fulfillmentMethod === 'delivery' ? document.getElementById('deliveryLandmarks').value.trim() : null,
                    date: document.getElementById(fulfillmentMethod + 'Date').value,
                    time: '08:00',
                    items: cart.map(item => ({
                        item_type: item.item_type, item_id: item.id, quantity: item.quantity,
                        sale_unit: item.sale_unit || 'unit', expected_price: item.price
                    }))
                });
                window.location.href = result.redirect;
            } catch (error) {
                alert(error.message);
                placingOrder = false;
                button.disabled = false;
            }
        }



        function initializeAddressSuggestions() {
            const suggestions = document.getElementById('deliveryAddressSuggestions');
            const field = document.getElementById('deliveryAddressField');
            const address = document.getElementById('address');
            const status = document.getElementById('deliveryAddressSearchStatus');
            const source = document.getElementById('deliveryAddressSource');
            let timer;
            let search;

            function dismissSuggestions() {
                window.clearTimeout(timer);
                search?.abort();
                suggestions.hidden = true;
                source.hidden = true;
                status.textContent = '';
            }

            async function findAddresses(query) {
                const requestSearch = new AbortController();
                search = requestSearch;
                status.textContent = 'Searching addresses…';

                try {
                    const result = await CustomerWorkspace.request(suggestions.dataset.url, 'POST', {query}, requestSearch.signal);
                    if (requestSearch.signal.aborted) return;

                    suggestions.replaceChildren(...result.addresses.map(label => {
                        const item = document.createElement('li');
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.textContent = label;
                        item.append(button);
                        return item;
                    }));
                    suggestions.hidden = result.addresses.length === 0;
                    source.hidden = suggestions.hidden;
                    status.textContent = suggestions.hidden ? 'No matching addresses. You can enter your address manually.' : '';
                } catch {
                    if (!requestSearch.signal.aborted) status.textContent = 'Address suggestions are unavailable. You can enter your address manually.';
                }
            }

            function queueAddressSearch(event) {
                dismissSuggestions();
                const query = address.value.replace(/\s+/g, ' ').trim();
                if (event.isComposing || query.length < 3 || query.length > 200) return;

                timer = window.setTimeout(() => findAddresses(query), 325);
            }

            address.addEventListener('input', queueAddressSearch);
            address.addEventListener('compositionend', queueAddressSearch);
            field.addEventListener('focusout', event => {
                if (!field.contains(event.relatedTarget)) dismissSuggestions();
            });
            field.addEventListener('keydown', event => {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    address.focus();
                    dismissSuggestions();
                } else if (!suggestions.hidden && event.key === 'ArrowDown' && event.target === address
                    && address.selectionEnd === address.value.length) {
                    event.preventDefault();
                    suggestions.querySelector('button')?.focus();
                }
            });
            suggestions.addEventListener('pointerdown', event => {
                if (event.target.closest('button')) event.preventDefault();
            });
            suggestions.addEventListener('click', event => {
                const choice = event.target.closest('button');
                if (!choice) return;

                address.value = choice.textContent;
                address.focus();
                dismissSuggestions();
            });
        }

        /* =========================================
           PAGE LOAD
        ========================================= */

        document.addEventListener(
            "DOMContentLoaded",
            function() {

                setMinimumDates();

                loadCart();

                initializeAddressSuggestions();

                changeFulfillment(
                    "pickup"
                );

            }
        );

    </script>

</body>
</html>
