(() => {
    const dialog = document.getElementById('receiveModal');
    const form = document.getElementById('receiveStockForm');
    const supplier = document.getElementById('receiveSupplier');
    const destination = form.elements.destination;
    const hint = document.getElementById('receiveProductHint');
    const defaultHint = hint.textContent.trim();
    const groups = [...form.querySelectorAll('[data-supplier-products]')];
    const selection = document.getElementById('receiveSelection');
    const inputs = document.getElementById('receiveInputs');
    const quantity = form.elements.quantity;
    const quantityHelp = document.getElementById('receiveQuantityHelp');
    const priceGroup = document.getElementById('receiveStorePriceGroup');
    const price = form.elements.store_price;
    const submit = form.querySelector('[type="submit"]');
    let preferredProduct = '';

    function updateDestination() {
        const warehouse = destination.value === 'warehouse';
        priceGroup.hidden = warehouse;
        price.disabled = warehouse;
    }

    function selectLine(line) {
        (line?.closest('.receive-product') ?? selection).append(inputs);
        form.elements.purchase_order_id.value = line?.dataset.orderId ?? '';
        form.elements.product_id.value = line?.dataset.productId ?? '';
        inputs.hidden = inputs.disabled = submit.disabled = !line;
        quantity.value = '';
        price.value = '';
        quantity.max = line?.dataset.remaining ?? '';
        quantityHelp.textContent = line
            ? `Up to ${line.dataset.remaining} ${line.dataset.unit} remaining on this order.`
            : '';
    }

    function showSupplierProducts() {
        let preferredLine;
        for (const group of groups) {
            const active = group.dataset.supplierProducts === supplier.value;
            group.hidden = group.disabled = !active;
            const lines = [...group.querySelectorAll('[data-product-id]')];
            for (const line of lines) {
                line.checked = false;
            }
            if (active && preferredProduct) {
                const matches = lines.filter(line => line.dataset.productId === preferredProduct);
                preferredLine = matches.length === 1 ? matches[0] : undefined;
            }
        }
        hint.hidden = supplier.value !== '';
        if (preferredLine) {
            preferredLine.checked = true;
        }
        selectLine(preferredLine);
    }

    for (const trigger of document.querySelectorAll('[data-open-receive]')) {
        trigger.addEventListener('click', () => {
            form.reset();
            preferredProduct = trigger.dataset.openReceive;
            const matchingGroups = preferredProduct ? groups.filter(group =>
                [...group.querySelectorAll('[data-product-id]')].some(line => line.dataset.productId === preferredProduct)
            ) : [];
            if (matchingGroups.length === 1) {
                supplier.value = matchingGroups[0].dataset.supplierProducts;
            }
            hint.textContent = preferredProduct && !matchingGroups.length && groups.length
                ? 'This product has no outstanding purchase orders. Select a supplier to see other products.'
                : defaultHint;
            updateDestination();
            showSupplierProducts();
            dialog.showModal();
        });
    }

    for (const button of dialog.querySelectorAll('[data-close-receive]')) {
        button.addEventListener('click', () => dialog.close());
    }

    dialog.addEventListener('click', event => {
        if (event.target !== dialog) return;
        const box = dialog.getBoundingClientRect();
        if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) {
            dialog.close();
        }
    });

    supplier.addEventListener('change', showSupplierProducts);
    destination.addEventListener('change', updateDestination);
    form.addEventListener('change', event => {
        if (event.target.name === 'purchase_order_item_id') {
            selectLine(event.target);
        }
    });
})();
