<!DOCTYPE html>

<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cart - TMTA Construction Supply</title>
    @include('customer.partials.assets')
</head>

<body class="dashboard-theme customer-theme">

<div class="app">

<!-- SIDEBAR -->

@include('customer.partials.sidebar')

<!-- MAIN CONTENT -->

<main class="main-content cart-content">

<!-- CART PAGE -->
<section class="cart-page">

    <div class="cart-page-header">

        <div>
            <h1>Shopping Cart</h1>
            <p id="cartItemCount">
                0 items
            </p>
        </div>

        <button
            class="continue-shopping"
            @disabled(!\App\Support\ModuleAccess::allows('customer', 'order')) data-continue-shopping>

            ← Continue Shopping

        </button>

    </div>


    @if(session('guest_cart_notice'))
        <p class="cart-import-notice" role="status">{{ session('guest_cart_notice') }}</p>
    @endif
    @if(session('guest_cart_imported'))
        <script nonce="{{ Vite::cspNonce() }}">
            try {
                if (sessionStorage.getItem('tmta:guest-cart-id') === {{ \Illuminate\Support\Js::from(session('guest_cart_imported')) }}) {
                    sessionStorage.removeItem('tmta:guest-cart');
                    sessionStorage.removeItem('tmta:guest-cart-id');
                }
            } catch {}
        </script>
    @endif

    <!-- CART CONTENT -->
    <div class="cart-layout">

        <!-- ITEMS -->
        <div class="cart-items-section">

            <div
                class="cart-items"
                id="cartItems">
            </div>

            <div
                class="empty-cart"
                id="emptyCart">

                <div class="empty-cart-icon">
                    🛒
                </div>

                <h2>Your cart is empty</h2>

                <p>
                    Add some products to your cart to continue.
                </p>

                <button
                    @disabled(!\App\Support\ModuleAccess::allows('customer', 'order')) data-continue-shopping>

                    Browse Products

                </button>

            </div>

        </div>


        <!-- SUMMARY -->
        <aside class="cart-summary">

            <h2>Order Summary</h2>

            <div class="summary-row">

                <span>Items</span>

                <span id="summaryItems">
                    0
                </span>

            </div>


            <div class="summary-row">

                <span>Subtotal</span>

                <span id="summarySubtotal">
                    ₱0.00
                </span>

            </div>


            <div class="summary-divider"></div>


            <div class="summary-total">

                <span>Total</span>

                <strong id="summaryTotal">
                    ₱0.00
                </strong>

            </div>


            <button
                class="cart-checkout-button"
                id="checkoutButton"
                @disabled(!\App\Support\ModuleAccess::allows('customer', 'checkout')) data-cart-checkout>

                Proceed To Checkout →

            </button>

        </aside>

    </div>

</section>
</main>

</div>

@include('customer.partials.backend')
<script nonce="{{ Vite::cspNonce() }}">

/* =====================================
   LOAD SAVED CART
===================================== */

let cart = customerCart.items;
let savingCart = false;

/* =====================================
   ELEMENTS
===================================== */

const cartItems =
    document.getElementById("cartItems");

const emptyCart =
    document.getElementById("emptyCart");

const cartItemCount =
    document.getElementById("cartItemCount");

const summaryItems =
    document.getElementById("summaryItems");

const summarySubtotal =
    document.getElementById("summarySubtotal");

const summaryTotal =
    document.getElementById("summaryTotal");

const checkoutButton =
    document.getElementById("checkoutButton");


/* =====================================
   DISPLAY CART
===================================== */

function displayCart() {

    cartItems.innerHTML = "";

    if (cart.length === 0) {

        cartItems.style.display = "none";
        emptyCart.style.display = "flex";

        cartItemCount.textContent =
            "0 items";

        summaryItems.textContent =
            "0";

        summarySubtotal.textContent =
            "₱0.00";

        summaryTotal.textContent =
            "₱0.00";

        checkoutButton.disabled = true;

        return;
    }


    cartItems.style.display = "flex";
    emptyCart.style.display = "none";

    checkoutButton.disabled = {{ \Illuminate\Support\Js::from(!\App\Support\ModuleAccess::allows('customer', 'checkout')) }};


    let total = 0;
    let itemCount = 0;


    cart.forEach((item, index) => {

        const subtotal =
            item.price * item.quantity;

        total += subtotal;

        itemCount += 1;


        const cartItem =
            document.createElement("div");

        cartItem.className =
            "cart-item";


        cartItem.innerHTML = `

            <div class="cart-item-image">
                <span class="product-photo-placeholder" aria-hidden="true"></span>
            </div>


            <div class="cart-item-info">

                <span class="cart-item-category">
                    ${CustomerWorkspace.escape(item.category)}
                </span>

                <h3>
                    ${CustomerWorkspace.escape(item.name)}
                </h3>

                <p>
                    ₱${item.price.toFixed(2)}
                    / ${CustomerWorkspace.escape(item.unit)}
                </p>

                <span class="cart-stock">
                    ${item.stock === null ? 'Stock checked visually' : `${item.stock} ${CustomerWorkspace.escape(item.unit)} available`}
                </span>

            </div>


            <div class="cart-item-quantity">
                <button type="button" aria-label="Decrease quantity" data-decrease-cart-quantity>−</button>
                <input type="number" aria-describedby="cart-quantity-feedback-${index}" value="${item.quantity}"
                    min="${isWholeCartUnit(item) ? 1 : 0.001}" step="${isWholeCartUnit(item) ? 1 : 0.001}"
                    inputmode="${isWholeCartUnit(item) ? 'numeric' : 'decimal'}" data-cart-quantity="${index}">
                <button type="button" aria-label="Increase quantity" data-increase-cart-quantity>+</button>
                <small class="cart-quantity-feedback" id="cart-quantity-feedback-${index}" role="status">${item.stock > 0 && item.quantity >= item.stock ? cartStockMessage(item) : ''}</small>
            </div>


            <div class="cart-item-subtotal">

                <strong>
                    ₱${subtotal.toFixed(2)}
                </strong>

                <button
                    class="remove-cart-item"
                    data-remove-cart-item>

                    Remove

                </button>

            </div>

        `;


        CustomerWorkspace.setProductImage(cartItem.querySelector('.cart-item-image'), item);
        cartItem.querySelector('[data-decrease-cart-quantity]').addEventListener('click', () => decreaseCartQuantity(index));
        cartItem.querySelector('[data-increase-cart-quantity]').addEventListener('click', () => increaseCartQuantity(index));
        cartItem.querySelector('[data-remove-cart-item]').addEventListener('click', () => removeFromCart(index));
        const quantityInput = cartItem.querySelector('[data-cart-quantity]');
        quantityInput.setAttribute('aria-label', `Quantity for ${item.name}`);
        quantityInput.addEventListener('change', () => enterCartQuantity(index, quantityInput));
        quantityInput.addEventListener('keydown', event => {
            if (event.key === 'Enter') quantityInput.blur();
        });
        cartItems.appendChild(cartItem);

    });


    cartItemCount.textContent =
        itemCount +
        (itemCount === 1 ? " item" : " items");


    summaryItems.textContent =
        itemCount;


    summarySubtotal.textContent =
        "₱" + total.toFixed(2);


    summaryTotal.textContent =
        "₱" + total.toFixed(2);

}


/* =====================================
   INCREASE QUANTITY
===================================== */

function isWholeCartUnit(item) {
    return item.item_type !== 'consumable' || Boolean(item.is_bulk);
}

function cartStockMessage(item) {
    if (item.stock === null) return 'Maximum order quantity: 1000000.';
    return `Maximum available stock: ${item.stock}.`;
}

function quantityFeedback(index, message) {
    document.getElementById(`cart-quantity-feedback-${index}`).textContent = message;
}

function enterCartQuantity(index, input) {
    const item = cart[index];
    const value = input.valueAsNumber;
    const whole = isWholeCartUnit(item);
    if (!Number.isFinite(value) || value < (whole ? 1 : 0.001) || (whole ? !Number.isInteger(value) : Number(value.toFixed(3)) !== value)) {
        input.value = item.quantity;
        quantityFeedback(index, whole ? 'Enter a whole quantity of at least 1.' : 'Enter a quantity with up to 3 decimal places.');
    } else if (value > item.quantity && value > (item.stock ?? 1000000)) {
        input.value = item.quantity;
        quantityFeedback(index, cartStockMessage(item));
    } else if (value !== item.quantity) {
        saveQuantity(index, value);
    }
}

function increaseCartQuantity(index) {
    const item = cart[index];
    if (item.quantity < (item.stock ?? 1000000)) saveQuantity(index, Math.min(item.stock ?? 1000000, Number((item.quantity + 1).toFixed(3))));
    else quantityFeedback(index, cartStockMessage(item));
}


/* =====================================
   DECREASE QUANTITY
===================================== */

function decreaseCartQuantity(index) {
    const item = cart[index];
    const wholeUnits = isWholeCartUnit(item);
    const minimum = wholeUnits ? 1 : 0.001;
    const amount = !wholeUnits && item.quantity <= 1 ? 0.001 : 1;
    const quantity = Math.max(minimum, Number((item.quantity - amount).toFixed(3)));
    if (quantity !== item.quantity) saveQuantity(index, quantity);
}


/* =====================================
   REMOVE ITEM
===================================== */

function removeFromCart(index) {
    saveQuantity(index, 0);
}

async function saveQuantity(index, quantity) {
    if (savingCart) return;
    const items = cart.map((item, position) => ({
        item_type: item.item_type, item_id: item.id, quantity: position === index ? quantity : item.quantity,
        sale_unit: item.sale_unit || 'unit', custom_measurements: item.custom_measurements || null
    }))
        .filter(item => item.quantity > 0);
    savingCart = true;
    try {
        customerCart = await CustomerWorkspace.request("{{ route('customer.cart.update') }}", 'PUT', {
            version: customerCart.version, items
        });
        cart = customerCart.items;
        displayCart();
    } catch (error) {
        cartItems.querySelector(`[data-cart-quantity="${index}"]`).value = cart[index].quantity;
        quantityFeedback(index, error.message);
    } finally {
        savingCart = false;
    }
}


/* =====================================
   CONTINUE SHOPPING
===================================== */

function continueShopping() {

    window.location.href =
        "{{ route('customer.order') }}";

}


/* =====================================
   CHECKOUT
===================================== */

function proceedToCheckout() {
    if (cart.length && !savingCart) window.location.href = "{{ route('customer.checkout') }}";
}


/* =====================================
   INITIAL LOAD
===================================== */

displayCart();

document.querySelectorAll('[data-continue-shopping]').forEach(button => button.addEventListener('click', continueShopping));
document.querySelector('[data-cart-checkout]')?.addEventListener('click', proceedToCheckout);
</script>

</body>
</html>

