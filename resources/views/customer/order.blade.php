<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order - TMTA Construction Supply</title>
    @include('customer.partials.assets')
    <style>
        .customization-panel { margin:16px 0; padding:14px; border:1px solid #dce9df; border-radius:12px; background:#f8fcf9; }
        .customization-panel h3 { margin:0 0 4px; font-size:15px; }
        .customization-panel p { margin:0 0 12px; color:#637267; font-size:13px; }
        .customization-grid { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
        .customization-grid label { display:grid; gap:5px; font-size:12px; font-weight:600; }
        .customization-grid input { width:100%; box-sizing:border-box; padding:9px; border:1px solid #cbd8ce; border-radius:7px; }
        .customization-preview { display:block; margin-top:10px; color:#21733a; font-size:13px; font-weight:600; }
    </style>
</head>

<body class="dashboard-theme customer-theme">

@php($guestStorefront = $guestStorefront ?? false)

<div class="app">

    <!-- SIDEBAR -->
    @include('customer.partials.sidebar')

    <!-- MAIN CONTENT -->
    <main class="main-content order-content">

        <header class="customer-page-heading">
            <p class="storefront-eyebrow">TMTA / SHOP</p>
            <h1>Supplies for your next project.</h1>
            <p>Find your supplies, choose a quantity, and add them to your cart.</p>
        </header>

        <!-- CATEGORIES -->
        <nav class="order-categories" aria-label="Product filters">
            <button type="button" class="order-category" data-category="" aria-pressed="true">All categories</button>
            @foreach (collect($products)->pluck('category')->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE) as $category)
                <button type="button" class="order-category" data-category="{{ $category }}" aria-pressed="false">{{ $category }}</button>
            @endforeach
            <button type="button" class="order-category" id="inStockOnly" aria-pressed="false">In stock only</button>
        </nav>

        <!-- PRODUCT COUNT -->
        <div class="product-heading">

            <h2>Available Products &amp; Consumables</h2>

            <div class="catalog-controls">
                <span id="productCount"></span>
                <label class="catalog-sort" for="catalogSort">Sort by</label>
                <select id="catalogSort">
                    <option value="">Name (A–Z)</option>
                    <option value="stock_desc">Stock: Highest to lowest</option>
                    <option value="stock_asc">Stock: Lowest to highest</option>
                    <option value="price_desc">Price: Highest to lowest</option>
                    <option value="price_asc">Price: Lowest to highest</option>
                </select>
            </div>

        </div>

        <!-- PRODUCTS -->
        <section
            class="order-products"
            id="productContainer">
        </section>

        <nav class="dashboard-pagination" id="catalogPagination" aria-label="Product pages" hidden>
            <p id="catalogPageSummary" role="status" aria-live="polite"></p>
            <div class="dashboard-page-links">
                <button type="button" class="dashboard-page" id="catalogPrevious">Previous</button>
                <span class="dashboard-page-number" id="catalogPageNumber"></span>
                <button type="button" class="dashboard-page" id="catalogNext">Next</button>
            </div>
        </nav>

        <!-- NO PRODUCTS -->
        <div
            class="no-products"
            id="noProducts">

            No items found.

        </div>

    </main>

    <!-- =====================================
         ORDER MODAL
    ====================================== -->

    <div
        class="order-modal-overlay"
        id="orderModal">

        <div class="order-modal" role="dialog" aria-modal="true" aria-labelledby="modalProductName" tabindex="-1">

            <!-- CLOSE -->
            <button
                class="modal-close"
                type="button"
                aria-label="Close product details"
                data-close-order-modal>

                ×

            </button>

            <!-- PRODUCT INFORMATION -->
            <div class="modal-product">

                <div class="modal-product-image">
                    <span class="product-photo-placeholder" aria-hidden="true"></span>
                </div>

                <div class="modal-product-info">

                    <h2 id="modalProductName">
                        Product 1
                    </h2>

                    <p id="modalProductPrice">
                        ₱0.00
                    </p>

                </div>

            </div>

            <div class="sale-unit-section" id="saleUnitSection" hidden>
                <label for="saleUnitSelect">Order quantity by</label>
                <select id="saleUnitSelect" aria-describedby="saleUnitHint"></select>
                <p id="saleUnitHint" class="quantity-hint"></p>
            </div>

            <!-- QUANTITY -->
            <div class="quantity-section" id="quantitySection">

                <label for="quantity" id="quantityLabel">
                    Quantity
                </label>

                <div class="quantity-controls">

                    <button
                        class="quantity-button"
                        type="button"
                        aria-label="Decrease quantity"
                        data-decrease-quantity>

                        −

                    </button>

                    <input id="quantity" type="number" inputmode="numeric"
                           min="1" step="1" value="1" required
                           aria-describedby="quantityHint quantityError">

                    <button
                        class="quantity-button"
                        type="button"
                        aria-label="Increase quantity"
                        data-increase-quantity>

                        +

                    </button>

                </div>

                <p id="quantityHint" class="quantity-hint"></p>
                <p id="quantityError" class="quantity-error" role="status"></p>

            </div>

            <div id="customizationPanel" class="customization-panel" hidden>
                <h3>Customize measurements</h3>
                <p id="customizationHint">Enter the measurements for the amount you need.</p>
                <div id="customizationFields" class="customization-grid"></div>
                <span id="customizationPreview" class="customization-preview" role="status" aria-live="polite"></span>
            </div>

            <div id="variantOptions" class="variant-options" hidden></div>
            <p id="variantSelectionError" class="quantity-error" role="status"></p>

            <!-- SUBTOTAL -->
            <div class="subtotal-section">

                <span>
                    Subtotal
                </span>

                <strong id="modalSubtotal">
                    ₱0.00
                </strong>

            </div>

            <!-- ACTIONS -->
            <p id="cartError" class="quantity-error" role="alert"></p>
            <div class="modal-actions">

                <button
                    class="cancel-button"
                    data-close-order-modal>

                    Cancel

                </button>

                <button
                    class="cart-button"
                    id="addToCartButton"
                    type="button"
                    data-add-selected-to-cart>

                    Add to Cart

                </button>

            </div>

        </div>

    </div>

    <!-- =====================================
         CART BAR
    ====================================== -->

    <div
        class="cart-bar"
        id="cartBar">

        <div class="cart-total">

            <span>
                Total
            </span>

            <strong id="cartTotal">
                ₱0.00
            </strong>

        </div>

        <div class="cart-actions">

            @unless($guestStorefront)
                <button
                    class="view-cart-button"
                    @disabled(!\App\Support\ModuleAccess::allows('customer', 'cart')) data-view-cart>

                    View Cart

                </button>
            @endunless

            <button
                type="button"
                class="checkout-button"
                @if($guestStorefront) aria-haspopup="dialog" aria-controls="checkoutLoginDialog" @endif
                @disabled(!$guestStorefront && !\App\Support\ModuleAccess::allows('customer', 'checkout')) data-order-checkout>

                Proceed To Checkout →

            </button>

        </div>

    </div>

</div>

@if($guestStorefront)
    <dialog class="service-info-dialog checkout-login-dialog" id="checkoutLoginDialog" aria-labelledby="checkoutLoginTitle" aria-describedby="checkoutLoginMessage">
        <div class="service-dialog-header">
            <h2 id="checkoutLoginTitle">Log in to check out</h2>
        </div>
        <div class="service-dialog-content">
            <p id="checkoutLoginMessage">Please use your TMTA customer account to continue. If you’re new, please visit our physical store to make your first purchase.</p>
            <p>Your selections will be added to your cart when you log in.</p>
            <div class="checkout-login-actions">
                <form method="dialog"><button type="submit" class="cancel-button" autofocus>Keep shopping</button></form>
                <a class="storefront-login" href="{{ route('login') }}">Log in</a>
            </div>
        </div>
    </dialog>
@endif

@include('customer.partials.backend')
@include('partials.product-search')
<script nonce="{{ Vite::cspNonce() }}">

/* =====================================
   DATABASE PRODUCTS
===================================== */

const products = {{ \Illuminate\Support\Js::from($products) }};


/* =====================================
   ELEMENTS
===================================== */

const productContainer =
    document.getElementById("productContainer");

const productCount =
    document.getElementById("productCount");

const noProducts =
    document.getElementById("noProducts");

const searchInput =
    document.getElementById("searchInput");

const categoryButtons =
    document.querySelectorAll("[data-category]");

const inStockButton = document.getElementById('inStockOnly');
const catalogSort = document.getElementById('catalogSort');


/* =====================================
   GET CATEGORY FROM HOME PAGE
===================================== */

const urlParams =
    new URLSearchParams(window.location.search);

function categoryFromUrl(params) {
    const requested = (params.get('category') || '').trim().toLowerCase();
    return [...categoryButtons].find(button => button.dataset.category.toLowerCase() === requested)?.dataset.category || '';
}

function sortFromUrl(params) {
    const sort = params.get('sort');
    return [...catalogSort.options].some(option => option.value === sort) ? sort : '';
}

let currentCategory = categoryFromUrl(urlParams);
let inStockOnly = urlParams.get('in_stock') === '1';
catalogSort.value = sortFromUrl(urlParams);

const productsPerPage = 6;
let currentPage = Math.max(1, Number.parseInt(urlParams.get('page'), 10) || 1);
searchInput.value = urlParams.get('search') || '';
const catalogPagination = document.getElementById('catalogPagination');
const catalogPrevious = document.getElementById('catalogPrevious');
const catalogNext = document.getElementById('catalogNext');

function saveCatalogLocation() {
    const url = new URL(window.location.href);
    for (const [key, value] of Object.entries({category: currentCategory, in_stock: inStockOnly ? '1' : '',
        search: searchInput.value.trim(), sort: catalogSort.value, page: currentPage > 1 ? String(currentPage) : ''})) {
        if (value) url.searchParams.set(key, value);
        else url.searchParams.delete(key);
    }
    window.history.replaceState({}, '', url);
}


/* =====================================
   SET ACTIVE CATEGORY
===================================== */

function updateFilterButtons() {
    categoryButtons.forEach(button => {
        const selected = button.dataset.category === currentCategory;
        button.classList.toggle('selected', selected);
        button.setAttribute('aria-pressed', String(selected));
    });
    inStockButton.classList.toggle('selected', inStockOnly);
    inStockButton.setAttribute('aria-pressed', String(inStockOnly));
}


/* =====================================
   DISPLAY PRODUCTS
===================================== */

function totalStock(product) {
    return Number(product.variants.reduce((total, variant) => total + variant.stock, 0).toFixed(3));
}

function lowestCatalogPrice(variants) {
    const prices = variants.filter(variant => !variant.price_pending).map(variant => variant.price);
    return prices.length ? Math.min(...prices) : null;
}

function displayProducts() {

    const searchTerms = ProductSearch.terms(searchInput.value);

    const catalog = inStockOnly ? products.map(product => ({
        ...product, variants: product.variants.filter(variant => variant.stock === null || variant.stock > 0),
    })) : products;

    const filteredProducts =
        catalog.filter(product => {

            const categoryMatch = !currentCategory || product.category === currentCategory;


            return categoryMatch && product.variants.some(variant => ProductSearch.matches(
                searchTerms, product.name, product.category, variant.name, variant.variant_label, variant.subcategory, variant.brand
            ));

        }).map(product => ({...product, lowestPrice: lowestCatalogPrice(product.variants)}));

    const [sortBy, sortDirection] = catalogSort.value.split('_');
    const direction = sortDirection === 'asc' ? 1 : -1;
    if (sortBy === 'stock') {
        filteredProducts.sort((left, right) => direction * (totalStock(left) - totalStock(right)));
    } else if (sortBy === 'price') {
        filteredProducts.sort((left, right) => {
            if (left.lowestPrice === null) return right.lowestPrice === null ? 0 : 1;
            if (right.lowestPrice === null) return -1;
            return direction * (left.lowestPrice - right.lowestPrice);
        });
    }

    productContainer.innerHTML = "";

    const lastPage = Math.max(1, Math.ceil(filteredProducts.length / productsPerPage));
    currentPage = Math.min(currentPage, lastPage);
    const start = (currentPage - 1) * productsPerPage;
    catalogPagination.hidden = filteredProducts.length === 0;
    catalogPrevious.disabled = currentPage === 1;
    catalogNext.disabled = currentPage === lastPage;
    document.getElementById('catalogPageSummary').textContent =
        `Showing ${start + 1}–${Math.min(start + productsPerPage, filteredProducts.length)} of ${filteredProducts.length}`;
    document.getElementById('catalogPageNumber').textContent = `Page ${currentPage} of ${lastPage}`;
    saveCatalogLocation();


    /* PRODUCT COUNT */

    productCount.textContent =
        filteredProducts.length +
        (
            filteredProducts.length === 1
                ? " item"
                : " items"
        );


    /* NO PRODUCTS */

    if (filteredProducts.length === 0) {

        noProducts.style.display = "block";

        return;

    }


    noProducts.style.display = "none";


    /* CREATE PRODUCT CARDS */

    filteredProducts.slice(start, start + productsPerPage).forEach(product => {
        const variants = product.variants;
        const isVariantGroup = variants.length > 1;
        const firstAvailable = variants.find(variant => variant.stock === null || variant.stock > 0) || variants[0];
        const availableVariants = variants.filter(variant => variant.stock === null || variant.stock > 0).length;
        const canOrder = availableVariants > 0;
        const pendingCount = variants.filter(variant => variant.price_pending).length;
        const allPricesPending = product.lowestPrice === null;
        const canViewOptions = isVariantGroup && pendingCount > 0;
        const canOpen = canOrder || canViewOptions;
        let actionLabel = allPricesPending ? 'Add to Order' : 'Out of stock';
        if (canOrder) actionLabel = isVariantGroup ? 'Choose options' : 'Add to Order';
        else if (canViewOptions) actionLabel = 'View options';
        const commonUnit = variants.every(variant => variant.unit === firstAvailable.unit) ? firstAvailable.unit : '';
        const truckLoadPrices = variants
            .flatMap(variant => sellingUnits(variant).filter(unit => unit.is_bulk).map(unit => unit.price));
        const lowestTruckLoadPrice = truckLoadPrices.length ? Math.min(...truckLoadPrices) : null;

        const card =
            document.createElement("div");

        card.className =
            "product-card";


        card.innerHTML = `

            <div class="product-image">
                <span class="product-photo-placeholder" aria-hidden="true"></span>
            </div>


            <div class="product-info">

                <span class="product-category">
                    ${CustomerWorkspace.escape(product.category)}
                    ${firstAvailable.subcategory ? ' · ' + CustomerWorkspace.escape(firstAvailable.subcategory) : ''}
                    ${firstAvailable.brand ? ' · ' + CustomerWorkspace.escape(firstAvailable.brand) : ''}
                </span>

                <h3>
                    ${CustomerWorkspace.escape(isVariantGroup ? product.name : firstAvailable.name)}
                </h3>

                <p class="product-price">
                    ${isVariantGroup && !allPricesPending ? 'From ' : ''}₱${(product.lowestPrice ?? 0).toFixed(2)}
                    ${commonUnit ? `/ ${CustomerWorkspace.escape(commonUnit)}` : ''}
                </p>
                ${lowestTruckLoadPrice !== null ? `<p class="truck-load-price">Bulk options from ₱${lowestTruckLoadPrice.toFixed(2)}</p>` : ''}

                <p class="product-stock">
                    ${allPricesPending ? 'Price pending' : isVariantGroup
                        ? (sortBy === 'stock'
                            ? `${totalStock(product)} in stock across options`
                            : `${availableVariants} of ${variants.length} options available`)
                        : firstAvailable.stock === null ? 'Stock checked visually' : `${firstAvailable.stock} ${CustomerWorkspace.escape(firstAvailable.unit)} in stock`}
                    ${!allPricesPending && pendingCount ? ` · ${pendingCount} awaiting price` : ''}
                </p>

                <button
                    class="add-product"
                    type="button" ${canOpen ? '' : 'disabled'}>

                    ${actionLabel}

                </button>

            </div>

        `;


        const addButton = card.querySelector('.add-product');
        addButton.addEventListener('click', () => {
            if (isVariantGroup) addVariantGroupToOrder(product);
            else addToOrder(firstAvailable.id, firstAvailable.item_type);
        });
        CustomerWorkspace.setProductImage(card.querySelector('.product-image'), firstAvailable);
        productContainer.appendChild(card);

    });

}


/* =====================================
   CATEGORY BUTTONS
===================================== */

categoryButtons.forEach(button => {

    button.addEventListener("click", () => {

        currentCategory =
            button.dataset.category;
        currentPage = 1;


        window.history.pushState({}, '', window.location.href);


        updateFilterButtons();

        displayProducts();

    });

});

inStockButton.addEventListener('click', () => {
    inStockOnly = !inStockOnly;
    currentPage = 1;
    window.history.pushState({}, '', window.location.href);
    updateFilterButtons();
    displayProducts();
});

catalogSort.addEventListener('change', () => {
    currentPage = 1;
    window.history.pushState({}, '', window.location.href);
    displayProducts();
});


/* =====================================
   SEARCH
===================================== */

searchInput.addEventListener(
    "input",
    () => { currentPage = 1; displayProducts(); }
);
searchInput.closest('form').addEventListener('submit', event => {
    event.preventDefault();
    currentPage = 1;
    displayProducts();
    document.querySelector('.product-heading').scrollIntoView({block: 'start'});
});

function changeCatalogPage(change) {
    currentPage += change;
    displayProducts();
    document.querySelector('.product-heading').scrollIntoView({block: 'start'});
}
catalogPrevious.addEventListener('click', () => changeCatalogPage(-1));
catalogNext.addEventListener('click', () => changeCatalogPage(1));
window.addEventListener('popstate', () => {
    const params = new URLSearchParams(window.location.search);
    currentCategory = categoryFromUrl(params);
    inStockOnly = params.get('in_stock') === '1';
    catalogSort.value = sortFromUrl(params);
    searchInput.value = params.get('search') || '';
    currentPage = Math.max(1, Number.parseInt(params.get('page'), 10) || 1);
    updateFilterButtons();
    displayProducts();
});


/* =====================================
   ORDER MODAL
===================================== */

const orderModal =
    document.getElementById("orderModal");

const modalProductName =
    document.getElementById("modalProductName");

const modalProductPrice =
    document.getElementById("modalProductPrice");

const modalSubtotal =
    document.getElementById("modalSubtotal");

const quantityDisplay =
    document.getElementById("quantity");

const saleUnitSection = document.getElementById('saleUnitSection');
const saleUnitSelect = document.getElementById('saleUnitSelect');
const saleUnitHint = document.getElementById('saleUnitHint');
const quantitySection =
    document.getElementById('quantitySection');
const customizationPanel = document.getElementById('customizationPanel');
const customizationFields = document.getElementById('customizationFields');
const customizationPreview = document.getElementById('customizationPreview');

const variantOptions =
    document.getElementById('variantOptions');

const variantSelectionError =
    document.getElementById('variantSelectionError');

let selectedProduct = null;
let selectedVariantGroup = null;
let selectedSaleUnit = 'unit';

let selectedQuantity = 1;
let modalTrigger = null;
const addToCartButton = document.getElementById('addToCartButton');
const quantityError = document.getElementById('quantityError');

function hasSellingUnitOptions(product) {
    return product.item_type === 'consumable' && sellingUnits(product).length > 1;
}

function sellingUnits(product) {
    if (product.item_type !== 'consumable') return [{code:'unit', label:product.unit, price:Number(product.price), stock_multiplier:1}];
    return product.selling_units?.length ? product.selling_units :
        [{code:'unit', label:product.unit, price:Number(product.price), stock_multiplier:1}];
}

function sellingUnit(product, code) {
    return sellingUnits(product).find(unit => unit.code === code)
        || sellingUnits(product).find(unit => unit.code === 'unit')
        || sellingUnits(product)[0];
}

function sellingUnitIsWhole(product, saleUnit) {
    return product.item_type !== 'consumable' || Boolean(sellingUnit(product, saleUnit)?.is_bulk);
}

function sellingOptionLabel(product, unit) {
    const label = unit.is_bulk ? `Bulk: ${unit.label} (${unit.stock_multiplier} ${product.unit})` : `Per ${unit.label}`;
    return `${label} · ₱${Number(unit.price).toFixed(2)}`;
}

function stockPerSaleUnit(product, saleUnit) {
    return Number(sellingUnit(product, saleUnit)?.stock_multiplier || 1);
}

function availableQuantityFor(product, saleUnit = 'unit', customQuantity = null) {
    const reserved = cart
        .filter(item => item.item_type === product.item_type && item.id === product.id)
        .reduce((total, item) => {
            const unit = item.sale_unit || 'unit';
            const measured = selectedUnitIsCustomizable(product, unit) ? customCalculatedQuantity(item.custom_measurements, product, unit) : 1;
            return total + Number(item.quantity) * measured * stockPerSaleUnit(product, unit);
        }, 0);
    const remaining = Math.max(0, Number(product.stock) - reserved);

    return quantityFromStock(product, saleUnit, remaining, customQuantity);
}

function quantityFromStock(product, saleUnit, remaining, customQuantity = null) {
    if (product.stock === null) return 1000000; // Per-line order limit, not a stock count.
    const perSaleUnit = (customQuantity ?? 1) * stockPerSaleUnit(product, saleUnit);
    const count = (remaining + 0.0000001) / perSaleUnit;
    const available = sellingUnitIsWhole(product, saleUnit)
        ? Math.floor(count)
        : Math.floor(count * 1000) / 1000;

    return Number.isFinite(available) ? available : 0;
}

function availableQuantity() {
    if (!selectedProduct) return 0;
    const measurements = customMeasurements();
    const customQuantity = measurements ? customCalculatedQuantity(measurements) : null;
    return availableQuantityFor(selectedProduct, selectedSaleUnit, customQuantity);
}

function salePrice(product, saleUnit) {
    return Number(sellingUnit(product, saleUnit)?.price ?? product.price);
}

function selectedUnitDefinition(product = selectedProduct, saleUnit = selectedSaleUnit) {
    return product ? sellingUnit(product, saleUnit) : null;
}

function selectedUnitIsCustomizable(product = selectedProduct, saleUnit = selectedSaleUnit) {
    return product?.item_type === 'consumable'
        && measurementFields(selectedUnitDefinition(product, saleUnit)?.calculation_type).length > 0;
}

function measurementFields(type) {
    return {
        board_feet: [['length', 'Length (ft)', 1], ['width', 'Width (in)', 1], ['depth', 'Depth (in)', 1]],
        wood_board_feet: [['length', 'Length (ft)', 10], ['width', 'Width (in)', 2], ['thickness', 'Thickness (in)', 1]],
        volume: [['length', 'Length (m)', 1], ['width', 'Width (m)', 1], ['depth', 'Depth (m)', 1]],
        area: [['length', 'Length (m)', 1], ['width', 'Width (m)', 1]],
        roofing_sheets: [['roof_length', 'Roof length (m)', 5], ['slope_length', 'Slope length (m)', 4], ['sheet_coverage', 'Sheet coverage (m²)', 1.8], ['waste_percentage', 'Waste allowance (%)', 10]],
    }[type] || [];
}
function customMeasurements() {
    if (!selectedUnitIsCustomizable()) return null;
    const values = {}; let valid = true;
    customizationFields.querySelectorAll('input[data-measurement]').forEach(input => { const value = Number(input.value); const okay = Number.isFinite(value) && value > 0 && value <= 1000000; input.setCustomValidity(okay ? '' : 'Enter a positive measurement.'); valid = valid && okay; values[input.dataset.measurement] = value; });
    return valid ? values : null;
}
function customizationDefinition() {
    const unit = selectedUnitDefinition();
    const fields = measurementFields(unit.calculation_type);
    const editable = unit.calculation_fields?.length || unit.calculation_type === 'board_feet'
        ? (unit.calculation_fields || []) : fields.map(([key]) => key);
    const defaults = unit.calculation_defaults || {};
    return fields.filter(([key]) => editable.includes(key))
        .map(([key, label, fallback]) => [key, label, defaults[key] ?? fallback]);
}

function customCalculatedQuantity(values, product = selectedProduct, saleUnit = selectedSaleUnit) {
    if (!values) return 0;
    const unit = selectedUnitDefinition(product, saleUnit);
    const defaults = Object.fromEntries(measurementFields(unit?.calculation_type).map(([key, , value]) => [key, value]));
    const {length, width, depth, thickness, roof_length, slope_length, sheet_coverage, waste_percentage} = {...defaults, ...unit?.calculation_defaults, ...values};
    let quantity;
    switch (unit?.calculation_type) {
        case 'board_feet': quantity = length * width * depth / 12; break;
        case 'wood_board_feet': quantity = length * width * thickness / 12; break;
        case 'volume': quantity = length * width * depth; break;
        case 'area': quantity = length * width; break;
        case 'roofing_sheets': quantity = Math.ceil(roof_length * slope_length * (1 + Math.min(100, waste_percentage) / 100) / sheet_coverage); break;
        default: return 0;
    }
    return Number(quantity.toFixed(3));
}

function configureCustomization() {
    const active = selectedUnitIsCustomizable();
    customizationPanel.hidden = !active; customizationFields.replaceChildren(); customizationPreview.textContent = '';
    if (!active) return;
    customizationDefinition().forEach(([key, label, value]) => { const wrapper = document.createElement('label'); wrapper.textContent = label; const input = document.createElement('input'); input.type = 'number'; input.min = '0.001'; input.step = '0.001'; input.value = value; input.dataset.measurement = key; input.addEventListener('input', () => { validateQuantity(); updateSubtotal(); }); wrapper.appendChild(input); customizationFields.appendChild(wrapper); });
    const board = selectedUnitDefinition();
    if (board.calculation_type !== 'board_feet') {
        document.getElementById('customizationHint').textContent = 'Enter the permitted dimensions to calculate the price.';
        return;
    }
    const defaults = board.calculation_defaults;
    const lengthHint = board.calculation_fields.includes('length') ? 'Choose your length in feet.' : `Length: ${defaults.length} feet (fixed).`;
    document.getElementById('customizationHint').textContent = `Width: ${defaults.width} inches · Thickness: ${defaults.depth} inches. ${lengthHint}`;
}

function validateQuantity(report = false) {
    const quantity = Number(quantityDisplay.value);
    const maximum = availableQuantity();
    quantityDisplay.max = String(maximum);
    if (selectedUnitDefinition()?.calculation_type === 'board_feet') {
        quantityDisplay.disabled = false;
        const bf = customCalculatedQuantity(customMeasurements());
        customizationPreview.textContent = bf + ' bf per board · ' + Number((bf * stockPerSaleUnit(selectedProduct, selectedSaleUnit)).toFixed(3)) + ' ' + selectedProduct.unit + ' of main inventory per board';
        document.getElementById('quantityHint').textContent = selectedProduct.stock === null ? 'Stock checked visually.' : 'Maximum quantity at these dimensions: ' + maximum;
    }
    const wholeUnits = selectedProduct ? sellingUnitIsWhole(selectedProduct, selectedSaleUnit) : false;
    const measurementValues = selectedUnitIsCustomizable() ? customMeasurements() : true;
    const valid = quantityDisplay.value.trim() !== '' && Number.isFinite(quantity)
        && quantity >= (wholeUnits ? 1 : 0.001) && quantity <= maximum
        && (!wholeUnits || Number.isInteger(quantity))
        && (wholeUnits || Number(quantity.toFixed(3)) === quantity)
        && Boolean(measurementValues);
    selectedQuantity = valid ? quantity : 0;
    const unitLabel = selectedProduct ? (sellingUnit(selectedProduct, selectedSaleUnit)?.label || selectedProduct.unit) : 'units';
    const message = valid ? '' : wholeUnits ? `Enter a whole number of ${unitLabel} between 1 and ${maximum}.` : `Enter a quantity between 0.001 and ${maximum} ${unitLabel}, up to 3 decimal places.`;
    quantityDisplay.setCustomValidity(message);
    quantityDisplay.setAttribute('aria-invalid', String(!valid));
    quantityError.textContent = message;
    addToCartButton.disabled = savingCart || !valid;
    updateSubtotal();
    if (report && !valid) quantityDisplay.reportValidity();
    return valid;
}

quantityDisplay.addEventListener('input', () => validateQuantity());
quantityDisplay.addEventListener('change', () => validateQuantity());

function variantSelections() {
    return [...variantOptions.querySelectorAll('input[data-product-id]')].map(input => {
        const product = selectedVariantGroup.variants.find(
            variant => variant.id === Number(input.dataset.productId)
        );
        const saleUnit = input.closest('.variant-option').querySelector('.variant-sale-unit')?.value || 'unit';
        const raw = input.value.trim();
        const quantity = raw === '' ? 0 : Number(raw);
        const maximum = availableQuantityFor(product, saleUnit);
        const wholeUnits = sellingUnitIsWhole(product, saleUnit);
        const valid = quantity >= 0 && quantity <= maximum &&
            (wholeUnits ? Number.isInteger(quantity) : Number(quantity.toFixed(3)) === quantity);
        const unitLabel = sellingUnit(product, saleUnit)?.label || product.unit;
        const message = wholeUnits ? `Enter a whole number of ${unitLabel} from 0 to ${maximum}.`
            : `Enter a quantity from 0 to ${maximum} ${unitLabel}, up to 3 decimal places.`;
        input.setCustomValidity(valid ? '' : message);
        input.setAttribute('aria-invalid', String(!valid));
        return {product, quantity: valid ? quantity : 0, valid, input, saleUnit};
    });
}

function validateVariantSelection(report = false) {
    const selections = variantSelections();
    const invalid = selections.find(selection => !selection.valid);
    const chosen = selections.filter(selection => selection.quantity > 0);
    const canChoose = selections.some(selection => !selection.input.disabled);
    variantSelectionError.textContent = invalid
        ? invalid.input.validationMessage
        : chosen.length || !canChoose
            ? ''
            : 'Enter a quantity for at least one option.';
    addToCartButton.disabled = savingCart || Boolean(invalid) || !chosen.length;
    updateSubtotal();

    if (report) {
        if (invalid) invalid.input.reportValidity();
        else if (!chosen.length) {
            variantOptions.querySelector('input:not(:disabled)')?.focus();
        }
    }

    return !invalid && chosen.length > 0;
}


/* =====================================
   OPEN ORDER MODAL
===================================== */

function addToOrder(productId, itemType = 'product') {

    selectedProduct =
        products.flatMap(product => product.variants).find(
                product =>
                product.item_type === itemType && product.id === productId
        );


    if (!selectedProduct || (selectedProduct.stock !== null && selectedProduct.stock <= 0)) {
        return;
    }
    selectedVariantGroup = null;
    quantitySection.hidden = false;
    selectedSaleUnit = 'unit';
    saleUnitSelect.replaceChildren();
    saleUnitSection.hidden = !hasSellingUnitOptions(selectedProduct);
    if (hasSellingUnitOptions(selectedProduct)) {
        sellingUnits(selectedProduct).forEach(unit => {
            const option = document.createElement('option');
            option.value = unit.code;
            option.textContent = sellingOptionLabel(selectedProduct, unit);
            saleUnitSelect.appendChild(option);
        });
    }
    variantOptions.hidden = true;
    variantOptions.replaceChildren();
    variantSelectionError.textContent = '';

    if (availableQuantity() < (selectedProduct.item_type === 'consumable' ? 0.001 : 1)) {
        alert('All available stock for this product is already in your cart.');
        return;
    }
    modalTrigger = document.activeElement;
    document.getElementById('cartError').textContent = '';

    modalProductName.textContent =
        selectedProduct.name;
    CustomerWorkspace.setProductImage(document.querySelector('.modal-product-image'), selectedProduct);

    quantityDisplay.value = quantityDisplay.defaultValue;
    configureSaleUnit();
    saleUnitSelect.onchange = configureSaleUnit;


    orderModal.classList.add("show");
    document.body.classList.add('customer-modal-open');
    orderModal.querySelector('[role="dialog"]').focus();

}

function configureSaleUnit() {
    if (!selectedProduct) return;
    selectedSaleUnit = saleUnitSelect.value || 'unit';
    configureCustomization();
    const maximum = availableQuantity();
    const wholeUnits = sellingUnitIsWhole(selectedProduct, selectedSaleUnit);
    const minimum = wholeUnits ? 1 : 0.001;
    const selectedUnit = sellingUnit(selectedProduct, selectedSaleUnit);
    const unitLabel = selectedUnit?.label || selectedProduct.unit;
    quantityDisplay.max = String(maximum);
    quantityDisplay.step = wholeUnits ? '1' : '0.001';
    quantityDisplay.min = String(minimum);
    quantityDisplay.disabled = maximum < minimum;
    saleUnitHint.textContent = selectedProduct.stock === null ? 'Stock is not counted.' : selectedSaleUnit === 'unit'
        ? `Inventory is tracked in ${selectedProduct.unit}.`
        : `${selectedUnit.stock_multiplier} ${selectedProduct.unit} are consumed for each ${selectedUnit.label}.`;
    document.getElementById('quantityHint').textContent =
        selectedProduct.stock === null ? 'Stock checked visually. Enter the requested quantity.' : `${maximum} ${unitLabel} available to add. Type a quantity or use the − and + buttons.`;
    document.getElementById('quantityLabel').textContent =
        sellingUnitIsWhole(selectedProduct, selectedSaleUnit) ? `Number of ${selectedUnit.label}` : 'Quantity';
    modalProductPrice.textContent = `₱${salePrice(selectedProduct, selectedSaleUnit).toFixed(2)} / ${selectedUnit.label}`;
    selectedQuantity = maximum >= minimum ? Math.min(maximum, Math.max(minimum, Number(quantityDisplay.value) || 1)) : 0;
    quantityDisplay.value = selectedQuantity || '';
    validateQuantity();
}

function addVariantGroupToOrder(group) {
    selectedProduct = null;
    selectedVariantGroup = group;
    modalTrigger = document.activeElement;
    quantitySection.hidden = true;
    saleUnitSection.hidden = true;
    variantOptions.hidden = false;
    variantOptions.replaceChildren();
    quantityError.textContent = '';
    document.getElementById('cartError').textContent = '';
    modalProductName.textContent = group.name;

    const firstAvailable = group.variants.find(variant => variant.stock === null || variant.stock > 0) || group.variants[0];
    CustomerWorkspace.setProductImage(document.querySelector('.modal-product-image'), firstAvailable);
    const hasAvailableOptions = group.variants.some(variant =>
        availableQuantityFor(variant) > 0
        || (hasSellingUnitOptions(variant) && availableQuantityFor(variant, 'unit') > 0));
    const groupStatus = group.variants.every(variant => variant.price_pending) ? 'Price pending'
        : (hasAvailableOptions ? 'choose quantities' : 'none available to add');
    modalProductPrice.textContent = `${group.variants.length} options · ${groupStatus}`;

    group.variants.forEach(product => {
        const available = availableQuantityFor(product);
        const row = document.createElement('div');
        row.className = 'variant-option';

        const details = document.createElement('div');
        details.className = 'variant-option-details';
        const placeholder = document.createElement('span');
        placeholder.className = 'product-photo-placeholder';
        placeholder.setAttribute('aria-hidden', 'true');
        if (product.image_url) {
            const photo = document.createElement('img');
            photo.src = product.image_url;
            photo.width = 48;
            photo.height = 48;
            photo.alt = '';
            photo.loading = 'lazy';
            photo.addEventListener('error', () => photo.replaceWith(placeholder), { once: true });
            details.appendChild(photo);
        } else {
            details.appendChild(placeholder);
        }

        const info = document.createElement('div');
        info.className = 'variant-option-info';
        const name = document.createElement('strong');
        name.textContent = product.variant_label;
        const priceAndStock = document.createElement('small');
        const saleUnitSelect = hasSellingUnitOptions(product) ? document.createElement('select') : null;
        if (saleUnitSelect) {
            saleUnitSelect.className = 'variant-sale-unit';
            saleUnitSelect.setAttribute('aria-label', `${product.variant_label} sale unit`);
            saleUnitSelect.replaceChildren(...sellingUnits(product).map(unit => {
                const option = document.createElement('option');
                option.value = unit.code;
                option.textContent = sellingOptionLabel(product, unit);
                return option;
            }));
            saleUnitSelect.addEventListener('change', () => {
                quantity.value = '0';
                updateVariantOption();
                validateVariantSelection();
            });
        }
        info.append(name);
        if (saleUnitSelect) info.appendChild(saleUnitSelect);
        info.appendChild(priceAndStock);
        details.appendChild(info);

        const quantity = document.createElement('input');
        quantity.type = 'number';
        quantity.min = '0';
        quantity.max = String(available);
        quantity.step = product.item_type === 'consumable' ? '0.001' : '1';
        quantity.value = '0';
        quantity.disabled = available <= 0;
        quantity.dataset.productId = String(product.id);
        quantity.setAttribute('aria-label', `${product.variant_label} quantity`);
        quantity.addEventListener('input', () => validateVariantSelection());
        quantity.addEventListener('change', () => validateVariantSelection());

        row.append(details, quantity);
        variantOptions.appendChild(row);

        function updateVariantOption() {
            const saleUnit = saleUnitSelect?.value || 'unit';
            const max = availableQuantityFor(product, saleUnit);
            const unitCount = sellingUnitIsWhole(product, saleUnit);
            quantity.max = String(max);
            quantity.step = unitCount ? '1' : '0.001';
            quantity.disabled = max <= 0;
            const stockStatus = product.price_pending ? 'Price pending' : product.stock === null ? 'Stock checked visually' : `${max} available`;
            priceAndStock.textContent = `₱${salePrice(product, saleUnit).toFixed(2)} / ${(sellingUnit(product, saleUnit)?.label || product.unit)} · ${stockStatus}`;
        }

        updateVariantOption();
    });

    validateVariantSelection();
    orderModal.classList.add('show');
    document.body.classList.add('customer-modal-open');
    orderModal.querySelector('[role="dialog"]').focus();
}


/* =====================================
   UPDATE SUBTOTAL
===================================== */

function updateSubtotal() {

    if (selectedVariantGroup) {
        const subtotal = [...variantOptions.querySelectorAll('input[data-product-id]')]
            .reduce((total, input) => {
                const product = selectedVariantGroup.variants.find(
                    variant => variant.id === Number(input.dataset.productId)
                );
                const saleUnit = input.closest('.variant-option').querySelector('.variant-sale-unit')?.value || 'unit';
                return total + salePrice(product, saleUnit) * (Number(input.value) || 0);
            }, 0);
        modalSubtotal.textContent = `₱${subtotal.toFixed(2)}`;
        return;
    }

    if (!selectedProduct || (selectedProduct.stock !== null && selectedProduct.stock <= 0)) {
        return;
    }


    const subtotal = (selectedUnitIsCustomizable()
        ? customCalculatedQuantity(customMeasurements()) * salePrice(selectedProduct, selectedSaleUnit)
        : salePrice(selectedProduct, selectedSaleUnit)) * selectedQuantity;


    modalSubtotal.textContent =
        selectedQuantity > 0 ? "₱" + subtotal.toFixed(2) : '—';

}


/* =====================================
   INCREASE QUANTITY
===================================== */

function increaseQuantity() {
    if (!selectedProduct || savingCart) return;
    const current = Number(quantityDisplay.value);
    quantityDisplay.value = Math.min(availableQuantity(), Number.isFinite(current) && current > 0 ? current + 1 : 1);
    validateQuantity();
}


/* =====================================
   DECREASE QUANTITY
===================================== */

function decreaseQuantity() {
    if (!selectedProduct || savingCart) return;
    const current = Number(quantityDisplay.value);
    const wholeUnits = sellingUnitIsWhole(selectedProduct, selectedSaleUnit);
    const minimum = wholeUnits ? 1 : 0.001;
    const decrement = !wholeUnits && current <= 1 ? 0.001 : 1;
    quantityDisplay.value = Math.max(minimum, Math.min(availableQuantity(), Number.isFinite(current) ? current - decrement : 1));
    validateQuantity();
}


/* =====================================
   CLOSE MODAL
===================================== */

function closeOrderModal() {

    orderModal.classList.remove("show");
    document.body.classList.remove('customer-modal-open');
    modalTrigger?.focus();

}

orderModal.addEventListener('click', event => {
    if (event.target === orderModal) closeOrderModal();
});

document.addEventListener('keydown', event => {
    if (!orderModal.classList.contains('show')) return;
    if (event.key === 'Escape') closeOrderModal();
    if (event.key !== 'Tab') return;
    const controls = [...orderModal.querySelectorAll('button:not(:disabled), input:not(:disabled), select:not(:disabled)')];
    const first = controls[0];
    const last = controls[controls.length - 1];
    if (event.shiftKey && (document.activeElement === first || document.activeElement.getAttribute('role') === 'dialog')) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
});

/* =====================================
   CART
===================================== */

const checkoutLoginDialog = document.getElementById('checkoutLoginDialog');
const guestCartKey = 'tmta:guest-cart';
let cart = checkoutLoginDialog ? readGuestCart() : customerCart.items;
let savingCart = false;
const cartBar = document.getElementById('cartBar');
const cartTotal = document.getElementById('cartTotal');

function guestCartItems(selections) {
    const catalog = products.flatMap(product => product.variants);
    const remainingStock = new Map();
    return selections.flatMap(item => {
        const product = catalog.find(variant => variant.item_type === item?.item_type && variant.id === item?.item_id);
        const saleUnit = item?.sale_unit ?? 'unit';
        if (!product || !sellingUnit(product, saleUnit)) return [];

        const measurements = item.custom_measurements || null;
        const customizable = selectedUnitIsCustomizable(product, saleUnit);
        const customQuantity = customizable ? customCalculatedQuantity(measurements, product, saleUnit) : null;
        if (customizable && !(customQuantity > 0)) return [];

        const stock = remainingStock.get(product) ?? Number(product.stock);
        const available = quantityFromStock(product, saleUnit, stock, customQuantity);
        const quantity = Math.min(Number(item.quantity), available);
        if (!(quantity > 0)) return [];

        remainingStock.set(product, stock - quantity * (customQuantity ?? 1) * stockPerSaleUnit(product, saleUnit));
        return [{...product, sale_unit: saleUnit, price: salePrice(product, saleUnit) * (customQuantity ?? 1), quantity, custom_measurements: measurements}];
    });
}

function readGuestCart() {
    try {
        const selections = JSON.parse(sessionStorage.getItem(guestCartKey));
        return Array.isArray(selections) ? guestCartItems(selections) : [];
    } catch {
        return [];
    }
}


/* =====================================
   ADD SELECTED PRODUCT TO CART
===================================== */

async function addSelectedToCart() {
    if (savingCart) return;
    let additions;
    if (selectedVariantGroup) {
        if (!validateVariantSelection(true)) return;
        additions = variantSelections()
            .filter(selection => selection.quantity > 0)
            .map(selection => ({product: selection.product, quantity: selection.quantity, saleUnit: selection.saleUnit}));
    } else {
        if (!selectedProduct || !validateQuantity(true)) return;
        additions = [{product: selectedProduct, quantity: selectedQuantity, saleUnit: selectedSaleUnit,
            customMeasurements: selectedUnitIsCustomizable() ? customMeasurements() : null}];
    }
    document.getElementById('cartError').textContent = '';
    const items = cart.map(item => ({
        item_type: item.item_type, item_id: item.id, quantity: item.quantity, sale_unit: item.sale_unit || 'unit',
        custom_measurements: item.custom_measurements || null
    }));
    additions.forEach(({product, quantity, saleUnit, customMeasurements}) => {
        const existing = items.find(item => item.item_type === product.item_type
            && item.item_id === product.id && item.sale_unit === saleUnit
            && JSON.stringify(item.custom_measurements || null) === JSON.stringify(customMeasurements || null));
        if (existing) existing.quantity = Number((existing.quantity + quantity).toFixed(3));
        else items.push({item_type: product.item_type, item_id: product.id, quantity, sale_unit: saleUnit,
            custom_measurements: customMeasurements || null});
    });
    if (checkoutLoginDialog) {
        cart = guestCartItems(items);
        try {
            sessionStorage.setItem(guestCartKey, JSON.stringify(items));
            sessionStorage.removeItem('tmta:guest-cart-id');
        } catch {
            // The cart still works on this page when browser storage is unavailable.
        }
        updateCart();
        closeOrderModal();
        return;
    }

    savingCart = true;
    addToCartButton.disabled = true;
    addToCartButton.textContent = 'Adding…';
    try {
        customerCart = await CustomerWorkspace.request("{{ route('customer.order.cart.update') }}", 'PUT', {
            version: customerCart.version, items
        });
        cart = customerCart.items;
        updateCart();
        closeOrderModal();
    } catch (error) {
        document.getElementById('cartError').textContent = error.message;
        if (selectedVariantGroup) {
            variantOptions.querySelector('input:not(:disabled)')?.focus();
        } else {
            quantityDisplay.focus();
        }
    } finally {
        savingCart = false;
        addToCartButton.textContent = 'Add to Cart';
        if (orderModal.classList.contains('show')) {
            if (selectedVariantGroup) validateVariantSelection();
            else validateQuantity();
        }
    }
}


/* =====================================
   UPDATE CART TOTAL
===================================== */

function updateCart() {

    let total = 0;


    cart.forEach(item => {

        total +=
            item.price *
            item.quantity;

    });


    cartTotal.textContent =
        "₱" +
        total.toFixed(2);


    if (cart.length > 0) {

        cartBar.classList.add("show");

    } else {

        cartBar.classList.remove("show");

    }

}


/* =====================================
   VIEW CART
===================================== */

function viewCart() {
    if (cart.length && !savingCart) window.location.href = "{{ route('customer.cart') }}";
}


/* =====================================
   PROCEED TO CHECKOUT
===================================== */

function proceedToCheckout() {
    if (!cart.length || savingCart) return;
    if (checkoutLoginDialog) {
        checkoutLoginDialog.showModal();
        return;
    }
    window.location.href = "{{ route('customer.checkout') }}";
}


/* =====================================
   HANDLE BROWSER BACK/FORWARD CACHE
===================================== */

window.addEventListener(
    "pageshow",
    function(event) {

        if (event.persisted) {

            window.location.reload();

        }

    }
);


/* =====================================
   INITIAL LOAD
===================================== */

updateFilterButtons();

displayProducts();
updateCart();
    document.querySelectorAll('[data-close-order-modal]').forEach(button => button.addEventListener('click', closeOrderModal));
    document.querySelector('[data-decrease-quantity]')?.addEventListener('click', decreaseQuantity);
    document.querySelector('[data-increase-quantity]')?.addEventListener('click', increaseQuantity);
    document.querySelector('[data-add-selected-to-cart]')?.addEventListener('click', addSelectedToCart);
    document.querySelector('[data-view-cart]')?.addEventListener('click', viewCart);
    document.querySelector('[data-order-checkout]')?.addEventListener('click', proceedToCheckout);
</script>

</body>
</html>
