(() => {
    const app = document.getElementById('posApp');
    if (!app) return;
    const data = window.staffPosData;
    let products = data.products;
    let cart = (data.draft?.items || []).map(item => ({
        item_type: item.consumable_id ? 'consumable' : 'product',
        item_id: item.consumable_id || item.product_id,
        quantity: Number(item.quantity), discount_percent: Number(item.discount_percent), name: item.name,
    }));
    let saving = false;
    let changed = false;
    let leaving = false;
    let locatingAddress = false;
    let activeStep = 0;
    const panels = [...app.querySelectorAll('[role="tabpanel"]')];
    const tabs = [...app.querySelectorAll('[role="tab"]')];
    const byId = id => document.getElementById(id);
    // Move the same live controls between desktop and mobile; never clone cart state.
    const compact = window.matchMedia('(max-width: 1023px)');
    const cartPanel = app.querySelector('.pos-cart');
    const summaryPanel = app.querySelector('.pos-summary');
    const sidebar = document.querySelector('.admin-sidebar');
    const homes = [cartPanel, summaryPanel, sidebar].filter(Boolean).map(node => {
        const marker = document.createComment('POS responsive home');
        node.before(marker);
        return {node, marker};
    });
    const cartDialog = byId('posCartDialog');
    const navigationDialog = byId('posNavigationDialog');
    const syncLayout = () => {
        cartDialog.close();
        navigationDialog.close();
        if (compact.matches) {
            byId('posCartContent').append(cartPanel, summaryPanel);
            if (sidebar) byId('posNavigationContent').append(sidebar);
        } else {
            homes.forEach(({node, marker}) => marker.after(node));
        }
    };
    compact.addEventListener('change', syncLayout);
    syncLayout();
    byId('openPosCart').addEventListener('click', () => cartDialog.showModal());
    byId('closePosCart').addEventListener('click', () => cartDialog.close());
    byId('openPosNavigation').addEventListener('click', () => navigationDialog.showModal());
    byId('closePosNavigation').addEventListener('click', () => navigationDialog.close());
    [cartDialog, navigationDialog].forEach(dialog => dialog.addEventListener('click', event => {
        if (event.target === dialog) {
            const box = dialog.getBoundingClientRect();
            if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) dialog.close();
        }
    }));
    const money = cents => new Intl.NumberFormat('en-PH', {style: 'currency', currency: 'PHP'}).format(cents / 100);
    const cents = value => Math.round((Number(value) || 0) * 100);
    const itemKey = item => `${item.item_type || 'product'}-${item.item_id ?? item.product_id ?? item.id}`;
    const productFor = item => products.find(product => product.item_type === (item.item_type || 'product')
        && product.id === Number(item.item_id ?? item.product_id));
    const errorBox = byId('posError');
    const showError = message => {
        errorBox.textContent = message;
        errorBox.hidden = !message;
        if (message && cartDialog.open) cartDialog.close();
        if (message) errorBox.scrollIntoView({block: 'nearest'});
    };
    const element = (tag, text, className) => { const node = document.createElement(tag); if (text !== undefined) node.textContent = text; if (className) node.className = className; return node; };
    function clearFieldError(control) {
        const feedback = byId(control.getAttribute('aria-errormessage'));
        if (feedback?.classList.contains('field-error')) feedback.remove();
        control.removeAttribute('aria-invalid');
        control.removeAttribute('aria-errormessage');
    }
    function markFieldError(control, message) {
        clearFieldError(control);
        const feedback = element('span', message, 'field-error');
        feedback.id = `${control.id}Error`;
        control.setAttribute('aria-invalid', 'true');
        control.setAttribute('aria-errormessage', feedback.id);
        control.after(feedback);
    }
    function focusField(control) {
        const details = control?.closest('details');
        if (details) details.open = true;
        const panel = control?.closest('[role="tabpanel"]');
        if (panel) displayStep(panels.indexOf(panel), false);
        if (compact.matches && cartPanel.contains(control) && !cartDialog.open) cartDialog.showModal();
        control?.focus();
    }
    function fieldErrors(errors = {}) {
        app.querySelectorAll('.field-error').forEach(node => node.remove());
        app.querySelectorAll('[aria-invalid]').forEach(clearFieldError);
        const fields = {customer_id: 'customerId', customer_name: 'customerName', customer_phone: 'customerPhone', address: 'deliveryAddress', delivery_zone: 'deliveryZoneManual', notes: 'orderNotes', type: 'orderType', payment_method: 'paymentMethod', amount_tendered: 'amountTendered', reference: 'paymentReference'};
        Object.entries(errors).forEach(([key, messages]) => {
            const itemField = key.match(/^items\.(\d+)\.(quantity|discount_percent)$/);
            const input = itemField ? byId(`cart-${itemKey(cart[Number(itemField[1])] || {})}-${itemField[2]}`) : byId(fields[key]);
            if (!input) return;
            markFieldError(input, [].concat(messages).join(' '));
        });
    }
    function displayStep(step, focus = true) {
        cartDialog.close();
        activeStep = step;
        panels.forEach((panel, index) => { panel.hidden = index !== step; });
        tabs.forEach((tab, index) => {
            tab.setAttribute('aria-selected', String(index === step));
            tab.tabIndex = index === step ? 0 : -1;
        });
        if (step === 1) deliveryMap.resize();
        if (focus) tabs[step].focus();
    }

    function invalid(control, message) {
        showError(message);
        if (control) markFieldError(control, message);
        focusField(control);
        return false;
    }

    function hasCustomerIdentity() {
        const name = byId('customerName').value.trim();
        return Boolean(byId('customerId').value || (name && name.toLowerCase() !== 'walk-in'));
    }

    function customerInput() {
        return byId('customerType').value === 'existing'
            ? byId('customerId')
            : byId('customerName');
    }

    function hasDeliveryZone() {
        return Boolean(
            byId('deliveryZoneManual').value.trim() ||
            deliveryMap.getSelectedZone()
        );
    }

    function validFields(scope, draft = false) {
        for (const input of scope.querySelectorAll('input, textarea, select')) {
            if (draft && ['customerId', 'deliveryAddress', 'deliveryZoneManual', 'deliveryFee', 'paymentReference'].includes(input.id)) continue;
            if (!input.disabled && !input.checkValidity()) return invalid(input, input.validationMessage);
        }
        return true;
    }

    function validateOrder(stock = true) {
        if (!cart.length) return invalid(byId('productSearch'), 'Select at least one product to continue.');
        if (!validFields(panels[0]) || !validFields(cartPanel)) return false;
        for (const item of cart) {
            const product = productFor(item);
            if (!product) return invalid(byId('cartItems'), 'Remove unavailable products from the order.');
            if (stock && item.quantity > product.stock) return invalid(byId('cartItems'), `${product.name}: only ${product.stock} available. Adjust the quantity.`);
        }
        return true;
    }

    function validateCustomer() {
        if (!validFields(panels[1])) return false;
        if (byId('orderType').value !== 'Delivery') return true;
        if (!hasCustomerIdentity()) return invalid(customerInput(), 'Enter a customer name or select an existing customer for delivery.');
        if (!byId('deliveryAddress').value.trim()) return invalid(byId('deliveryAddress'), 'Enter a delivery address or select a location on the map.');
        if (locatingAddress) return invalid(byId('deliveryAddress'), 'Wait for the delivery zone lookup to finish.');
        if (!hasDeliveryZone()) return invalid(byId('deliveryZoneManual'), 'Choose a mapped delivery zone or type the delivery zone manually.');
        if (!byId('deliveryFee').checkValidity()) return invalid(byId('deliveryFee'), byId('deliveryFee').validationMessage);
        return true;
    }

    function validatePayment() {
        if (!validFields(panels[2])) return false;
        const method = byId('paymentMethod').value;
        const total = totals().total;
        const received = method === 'Charge' ? 0 : cents(byId('amountTendered').value);
        if (['Online', 'Cheque'].includes(method) && !byId('paymentReference').value.trim()) return invalid(byId('paymentReference'), 'Enter the payment reference.');
        if (method === 'Charge' && !hasCustomerIdentity()) return invalid(customerInput(), 'Enter a customer name or select a customer for a Charge order.');
        if (method !== 'Charge' && total > 0 && received <= 0) return invalid(byId('amountTendered'), 'Enter the amount received, or select Charge for an unpaid order.');
        if (method !== 'Cash' && received > total) return invalid(byId('amountTendered'), 'Only cash payments can include change.');
        if (received < total && !hasCustomerIdentity()) return invalid(customerInput(), 'Enter a customer name or select a customer for an outstanding balance.');
        return true;
    }

    function goToStep(step) {
        if (saving) return;
        if (step > activeStep && (!validateOrder() || (step === 2 && !validateCustomer()))) return;
        showError('');
        fieldErrors();
        displayStep(step);
    }

    function updateProgress() {
        const delivery = byId('orderType').value === 'Delivery';
        tabs[0].querySelector('.step-check').hidden = !cart.length || cart.some(item => !productFor(item) || item.quantity > productFor(item).stock) || ![...panels[0].querySelectorAll('input'), ...cartPanel.querySelectorAll('input')].every(input => input.checkValidity());
        tabs[1].querySelector('.step-check').hidden = !cart.length || ![...panels[1].querySelectorAll('input, textarea, select')].every(input => input.disabled || input.checkValidity()) || (delivery && (!hasCustomerIdentity() || !byId('deliveryAddress').value.trim() || !hasDeliveryZone() || !byId('deliveryFee').checkValidity() || locatingAddress));
    }

    app.querySelectorAll('[data-step]').forEach(button => button.addEventListener('click', () => goToStep(Number(button.dataset.step))));
    tabs.forEach((tab, index) => tab.addEventListener('keydown', event => {
        const step = {ArrowRight: (index + 1) % 3, ArrowLeft: (index + 2) % 3, Home: 0, End: 2}[event.key];
        if (step !== undefined) { event.preventDefault(); goToStep(step); }
    }));
    app.addEventListener('input', event => {
        changed = true;
        clearFieldError(event.target);
        updateProgress();
    });
    const deliveryMap = window.createStaffDeliveryMap({
        onChange: () => { changed = true; },
        onZoneChange: zone => {
            const manualZone = byId('deliveryZoneManual');
            const feeInput = byId('deliveryFee');
            byId('deliveryZoneName').textContent = zone?.zone_name || 'Not selected';
            if (manualZone.value.trim()) {
                feeInput.readOnly = false;
            } else if (zone) {
                feeInput.value = Number(zone.fee).toFixed(2);
                feeInput.readOnly = true;
            } else {
                feeInput.value = '0.00';
                feeInput.readOnly = false;
            }
            updateTotals();
        },
        onBusyChange: busy => { locatingAddress = busy; updateSaveButtons(); updateProgress(); },
    });

    function updateSaveButtons() {
        document.querySelectorAll('[data-save]').forEach(button => {
            button.disabled = saving || !cart.length || (byId('orderType').value === 'Delivery' && locatingAddress);
        });
    }

    function renderCatalog() {
        const grid = byId('productGrid');
        grid.replaceChildren();
        const search = byId('productSearch').value.toLocaleLowerCase();
        const category = byId('categoryFilter').value;
        const filtered = products.filter(product => product.name.toLocaleLowerCase().includes(search) && (!category || product.category === category));
        filtered.forEach(product => {
            const card = element('button', undefined, 'catalog-card');
            card.type = 'button';
            card.disabled = saving || product.stock <= 0;
            const picture = element('span', '▦', 'product-symbol');
            if (product.image_url) {
                const photo = element('img', undefined, 'catalog-product-photo');
                photo.src = product.image_url;
                photo.alt = product.name;
                photo.loading = 'lazy';
                photo.addEventListener('error', () => photo.replaceWith(element('span', '▦')));
                picture.replaceChildren(photo);
            }
            const unit = product.unit || product.stock_unit || 'units';
            const stock = element('small', product.stock > 0 ? `${product.stock} ${unit} in stock` : 'Out of stock (0)', product.stock > 0 ? 'stock-badge in-stock' : 'stock-badge out-of-stock');
            stock.title = `${product.stock} ${unit} available`;
            card.classList.toggle('is-unavailable', product.stock <= 0);
            card.append(picture, element('strong', product.name), element('small', product.category),
                element('span', `${money(cents(product.price))} / ${unit}`, 'price'), stock);
            card.addEventListener('click', () => {
                const existing = cart.find(item => itemKey(item) === itemKey(product));
                const addition = Math.min(1, product.stock - (existing?.quantity || 0));
                if (existing && addition <= 0) { showError(`Only ${product.stock} ${unit} of ${product.name} available.`); return; }
                if (existing) existing.quantity = Math.round((existing.quantity + addition) * 1000) / 1000;
                else cart.push({item_type: product.item_type, item_id: product.id, quantity: Math.min(1, product.stock), discount_percent: 0, name: product.name});
                changed = true;
                showError('');
                renderCart();
            });
            grid.append(card);
        });
        if (!filtered.length) grid.append(element('p', 'No products found.', 'empty-state'));
    }

    function renderCart() {
        const container = byId('cartItems');
        container.replaceChildren();
        cart.forEach(item => {
            const product = productFor(item);
            const row = element('div', undefined, 'cart-row');
            const header = element('div', undefined, 'cart-row-header');
            const picture = element('span', '▦', 'cart-product-picture');
            if (product?.image_url) {
                const photo = document.createElement('img');
                photo.src = product.image_url; photo.alt = ''; photo.loading = 'lazy';
                photo.addEventListener('error', () => photo.remove());
                picture.replaceChildren(photo);
            }
            const remove = element('button', '×', 'remove-item');
            remove.type = 'button';
            remove.setAttribute('aria-label', `Remove ${product?.name || item.name}`);
            remove.addEventListener('click', () => { cart = cart.filter(other => other !== item); changed = true; renderCart(); });
            header.append(element('strong', product?.name || `${item.name} (unavailable)`), remove);
            const fields = element('div', undefined, 'cart-row-fields');
            [['Quantity', 'quantity', '1', '1000000', '1'], ['Discount %', 'discount_percent', '0', '100', '0.01']].forEach(([label, key, min, max, step]) => {
                const wrapper = element('label', label);
                const input = document.createElement('input');
                Object.assign(input, {type: 'number', min, max, step, value: item[key], required: true});
                input.id = `cart-${itemKey(item)}-${key}`;
                if (key === 'quantity' && product?.item_type === 'consumable') {
                    input.min = '0.001';
                    input.step = '0.001';
                }
                input.addEventListener('input', () => { if (!input.checkValidity()) return; item[key] = Number(input.value); changed = true; updateTotals(); });
                if (key === 'quantity') {
                    wrapper.classList.add('quantity-field');
                    const controls = element('span', undefined, 'quantity-controls');
                    const adjust = (amount) => {
                        const current = Number(input.value) || 1;
                        const increment = product?.item_type === 'consumable' && amount < 0 && current <= 1 ? 0.001 : 1;
                        const next = Math.max(product?.item_type === 'consumable' ? 0.001 : 1,
                            Math.min(product?.stock || 1000000, current + (amount < 0 ? -increment : increment)));
                        input.value = next;
                        input.dispatchEvent(new Event('input', {bubbles: true}));
                    };
                    const minus = element('button', '−');
                    const plus = element('button', '+');
                    minus.type = plus.type = 'button';
                    minus.setAttribute('aria-label', `Decrease quantity of ${product?.name || item.name}`);
                    plus.setAttribute('aria-label', `Increase quantity of ${product?.name || item.name}`);
                    minus.addEventListener('click', () => adjust(-1));
                    plus.addEventListener('click', () => adjust(1));
                    controls.append(minus, input, plus); wrapper.append(controls); fields.append(wrapper);
                } else {
                    wrapper.append(input);
                    const details = element('details', undefined, 'item-discount');
                    details.append(element('summary', 'Discount'), wrapper); fields.append(details);
                }
            });
            row.append(picture, header, element('p', product ? `${money(cents(product.price))} / ${product.unit || product.stock_unit || 'unit'}` : 'Remove this item to continue.', 'sync-note'), fields);
            const lineTotal = element('p', '', 'line-subtotal');
            lineTotal.dataset.productTotal = itemKey(item);
            row.append(lineTotal);
            container.append(row);
        });
        if (!cart.length) container.append(element('p', 'Select a product to start an order.', 'empty-state'));
        updateTotals();
    }

    function totals() {
        let subtotal = 0, discount = 0;
        cart.forEach(item => { const gross = Math.round(cents(productFor(item)?.price) * item.quantity); subtotal += gross; discount += Math.round(gross * item.discount_percent / 100); });
        const fee = byId('orderType').value === 'Delivery' ? cents(byId('deliveryFee').value) : 0;
        return {subtotal, discount, total: subtotal - discount + fee};
    }

    function updateTotals() {
        const values = totals();
        cart.forEach(item => {
            const gross = Math.round(cents(productFor(item)?.price) * item.quantity);
            const line = app.querySelector(`[data-product-total="${itemKey(item)}"]`);
            if (line) line.textContent = `Item subtotal: ${money(gross - Math.round(gross * item.discount_percent / 100))}`;
        });
        const isCash = byId('paymentMethod').value === 'Cash';
        const isCharge = byId('paymentMethod').value === 'Charge';
        byId('amountTendered').disabled = isCharge || saving;
        const tendered = isCharge ? 0 : cents(byId('amountTendered').value);
        byId('itemCount').textContent = cart.reduce((sum, item) => sum + item.quantity, 0);
        byId('mobileItemCount').textContent = byId('itemCount').textContent;
        byId('cartLineCount').textContent = `(${cart.length} ${cart.length === 1 ? 'item' : 'items'})`;
        byId('subtotal').textContent = money(values.subtotal);
        byId('discountTotal').textContent = money(values.discount);
        byId('grandTotal').textContent = money(values.total);
        byId('changeDue').textContent = money(isCash ? Math.max(0, tendered - values.total) : 0);
        byId('balanceDue').textContent = money(Math.max(0, values.total - tendered));
        byId('summaryDeliveryFee').textContent = money(byId('orderType').value === 'Delivery' ? cents(byId('deliveryFee').value) : 0);
        const customer = data.customers.find(customer => customer.id === Number(byId('customerId').value));
        if (customer) byId('customerPhone').value = customer.phone || '';
        const customerName = customer?.name || byId('customerName').value.trim() || 'Walk-in';
        byId('customerName').readOnly = byId('customerType').value === 'existing';
        byId('summaryCustomer').textContent = customerName;
        byId('summaryOrderType').textContent = byId('orderType').value;
        byId('summaryPayment').textContent = `${byId('paymentMethod').value} · Balance ${money(Math.max(0, values.total - tendered))} · Change ${money(isCash ? Math.max(0, tendered - values.total) : 0)}`;
        byId('summaryItems').replaceChildren(...cart.map(item => element('p', `${item.quantity} × ${productFor(item)?.name || item.name}`, 'checkout-item')));
        const delivery = byId('orderType').value === 'Delivery';
        const existingCustomer = byId('customerType').value === 'existing';
        byId('deliveryDetails').hidden = !delivery;
        byId('deliveryFee').disabled = !delivery || saving;
        byId('deliveryFee').required = delivery;
        byId('deliveryAddress').disabled = !delivery || saving;
        byId('deliveryAddress').required = delivery;
        byId('deliveryZoneManual').disabled = !delivery || saving;
        byId('deliveryFee').readOnly = Boolean(
            deliveryMap.getSelectedZone() &&
            !byId('deliveryZoneManual').value.trim()
        );
        byId('customerId').required = existingCustomer;
        byId('existingCustomerField').hidden = !existingCustomer;
        byId('paymentReference').required = ['Online', 'Cheque'].includes(byId('paymentMethod').value);
        byId('orderReview').textContent = `${customerName} · ${byId('orderType').value} · ${byId('itemCount').textContent} items · ${money(values.total)} · ${byId('paymentMethod').value}${isCharge ? ' (Pay Later)' : ''}. Review the details before confirming.`;
        deliveryMap.setEnabled(delivery && !saving);
        updateProgress();
        updateSaveButtons();
    }

    async function refreshCatalog() {
        if (saving) return;
        try {
            const response = await fetch(app.dataset.catalog, {headers: {Accept: 'application/json'}, cache: 'no-store'});
            if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) throw new Error();
            const latest = await response.json();
            // Recompute cart totals from the same current catalog used by checkout.
            const priceChanged = cart.some(item => cents(productFor(item)?.price) !== cents(latest.find(product => itemKey(product) === itemKey(item))?.price));
            products = latest;
            const select = byId('categoryFilter');
            const previous = select.value;
            select.replaceChildren(new Option('All categories', ''));
            [...new Set(products.map(product => product.category))].sort().forEach(category => select.add(new Option(category, category)));
            select.value = previous;
            renderCatalog();
            if (!document.activeElement?.closest('#cartItems')) renderCart();
            else updateTotals();
            byId('catalogStatus').textContent = `Catalog synced at ${new Date().toLocaleTimeString('en-PH')}.`;
            if (priceChanged) showError('Product prices changed. Review the updated order total before completing the order.');
        } catch {
            byId('catalogStatus').textContent = 'Unable to refresh catalog. Check your connection or sign in again. Your cart is still here.';
        }
    }

    async function save(action) {
        if (saving || !cart.length) return;
        fieldErrors();
        if (!validateOrder(action === 'checkout')) return;
        if (action === 'checkout' && (!validateCustomer() || !validatePayment())) return;
        if (action !== 'checkout' && !validFields(app, true)) return;
        if (byId('orderType').value === 'Delivery' && locatingAddress) { invalid(byId('deliveryAddress'), 'Wait for the delivery address lookup to finish.'); return; }
        const payload = {
            request_key: app.dataset.key, order_id: data.draft?.id, version: data.draft?.version,
            action, type: byId('orderType').value, customer_id: byId('customerId').value || null,
            customer_name: byId('customerName').value.trim() || null,
            customer_phone: byId('customerPhone').value.trim() || null,
            address: byId('deliveryAddress').value || null,
            delivery_zone: byId('deliveryZoneManual').value.trim() || deliveryMap.getSelectedZone()?.zone_name || null,
            notes: byId('orderNotes').value || null,
            delivery_fee: byId('deliveryFee').value || null, payment_method: byId('paymentMethod').value,
            amount_tendered: byId('paymentMethod').value === 'Charge' ? 0 : (byId('amountTendered').value || 0),
            reference: byId('paymentReference').value || null,
            items: cart.map(item => ({item_type: item.item_type || 'product', item_id: item.item_id ?? item.product_id,
                quantity: item.quantity, discount_percent: item.discount_percent, expected_price: productFor(item).price})),
        };
        saving = true;
        app.setAttribute('aria-busy', 'true');
        const saveButton = app.querySelector(`[data-save="${action}"]`);
        const saveLabel = saveButton.textContent;
        saveButton.textContent = 'Saving…';
        deliveryMap.setEnabled(false);
        showError('');
        app.querySelectorAll('button, input, select, textarea').forEach(control => { control.disabled = true; });
        try {
            const response = await fetch(app.dataset.checkout, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content}, body: JSON.stringify(payload)});
            if (!response.headers.get('content-type')?.includes('application/json')) throw new Error('Your session may have expired. Keep this page open and sign in again in another tab.');
            const result = await response.json();
            if (!response.ok) fieldErrors(result.errors);
            if (!response.ok) throw new Error(result.errors ? Object.values(result.errors).flat().join(' ') : (result.message || 'Could not save this order.'));
            leaving = true;
            if (action === 'checkout' && result.receipt) {
                if (typeof window.openStaffReceiptModal === 'function') {
                    window.openStaffReceiptModal({
                        ...result.receipt,
                        title: 'Select Receipt Type',
                        eyebrow: `ORDER ${result.number} · COMPLETED`,
                        finishUrl: result.posUrl,
                    });
                    return;
                }
                window.location.assign(result.redirect || result.posUrl);
                return;
            }
            window.location.assign(result.redirect);
        } catch (error) {
            showError(error.message || 'Could not save the order. Please try again.');
            saving = false;
            app.setAttribute('aria-busy', 'false');
            saveButton.textContent = saveLabel;
            app.querySelectorAll('button, input, select, textarea').forEach(control => { control.disabled = false; });
            renderCatalog();
            updateTotals();
            focusField(app.querySelector('[aria-invalid="true"]'));
        }
    }

    byId('productSearch').addEventListener('input', renderCatalog);
    byId('categoryFilter').addEventListener('change', renderCatalog);
    byId('refreshCatalog').addEventListener('click', refreshCatalog);
    ['orderType', 'deliveryFee', 'paymentMethod', 'amountTendered'].forEach(id => byId(id).addEventListener('input', () => { changed = true; updateTotals(); }));
    byId('customerType').addEventListener('change', () => {
        byId('customerId').value = '';
        byId('customerName').value = '';
        byId('customerPhone').value = '';
        if (!byId('deliveryAddress').dataset.manual) byId('deliveryAddress').value = '';
        byId('deliveryZoneManual').value = '';
        byId('deliveryZoneName').textContent = 'Not selected';
        byId('deliveryFee').value = '0.00';
        byId('deliveryFee').readOnly = false;
        deliveryMap.reset();
        updateTotals();
        changed = true;
    });
    byId('customerName').addEventListener('input', () => {
        const name = byId('customerName').value.trim().toLocaleLowerCase();
        const match = data.customers.find(customer => customer.name.toLocaleLowerCase() === name);
        byId('customerId').value = match ? String(match.id) : '';
        byId('customerPhone').value = match?.phone || '';
        if (!byId('deliveryAddress').dataset.manual) {
            byId('deliveryAddress').value = match?.address || '';
        }
        updateTotals();
        changed = true;
    });
    byId('customerId').addEventListener('change', () => {
        clearFieldError(byId('customerId'));
        const customer = data.customers.find(customer => customer.id === Number(byId('customerId').value));
        if (customer) {
            byId('customerType').value = 'existing';
            byId('customerName').value = customer.name;
            byId('customerPhone').value = customer.phone || '';
        } else if (byId('customerType').value === 'existing') {
            byId('customerName').value = '';
            byId('customerPhone').value = '';
        }
        if (!byId('deliveryAddress').value.trim() || !byId('deliveryAddress').dataset.manual) {
            byId('deliveryAddress').value = customer?.address || '';
        }
        byId('deliveryZoneManual').value = '';
        byId('deliveryZoneName').textContent = 'Not selected';
        byId('deliveryFee').value = '0.00';
        byId('deliveryFee').readOnly = false;
        deliveryMap.reset();
        updateTotals();
        changed = true;
    });
    byId('customerPhone').addEventListener('input', () => { changed = true; });
    byId('deliveryAddress').addEventListener('input', () => { byId('deliveryAddress').dataset.manual = 'true'; changed = true; });
    byId('deliveryZoneManual').addEventListener('input', () => {
        const manualZone = byId('deliveryZoneManual').value.trim();
        const selectedZone = deliveryMap.getSelectedZone();
        byId('deliveryFee').readOnly = Boolean(selectedZone && !manualZone);
        if (manualZone) byId('deliveryFee').value = '';
        else byId('deliveryFee').value = selectedZone ? Number(selectedZone.fee).toFixed(2) : '0.00';
        updateTotals();
        changed = true;
    });
    byId('deliveryFee').addEventListener('input', () => { changed = true; });
    byId('orderNotes').addEventListener('input', () => { changed = true; });
    byId('clearCart').addEventListener('click', () => { if (window.confirm('Clear the current cart? Saved orders will remain in Orders.')) { cart = []; changed = false; renderCart(); showError(''); } });
    document.querySelectorAll('[data-save]').forEach(button => button.addEventListener('click', () => save(button.dataset.save)));
    window.addEventListener('beforeunload', event => { if (!leaving && changed && cart.length) { event.preventDefault(); event.returnValue = ''; } });
    setInterval(() => { if (!document.hidden) refreshCatalog(); }, 30000);
    renderCatalog();
    renderCart();
})();
