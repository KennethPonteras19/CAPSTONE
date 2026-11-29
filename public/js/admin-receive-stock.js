(() => {
    const dialog = document.getElementById('receiveModal');
    const form = document.getElementById('receiveStockForm');
    const supplier = document.getElementById('receiveSupplier');
    const destination = form.elements.destination;
    const hint = document.getElementById('receiveProductHint');
    const groups = [...form.querySelectorAll('[data-supplier-products]')];
    const selection = document.getElementById('receiveSelection');
    const inputs = document.getElementById('receiveInputs');
    const quantity = form.elements.quantity;
    const quantityHelp = document.getElementById('receiveQuantityHelp');
    const priceGroup = document.getElementById('receiveStorePriceGroup');
    const price = form.elements.store_price;
    const submit = form.querySelector('[type="submit"]');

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
        for (const group of groups) {
            const active = group.dataset.supplierProducts === supplier.value;
            group.hidden = group.disabled = !active;
            const lines = [...group.querySelectorAll('[data-product-id]')];
            for (const line of lines) {
                line.checked = false;
            }
        }
        hint.hidden = supplier.value !== '';
        selectLine();
    }

    for (const trigger of document.querySelectorAll('[data-open-receive]')) {
        trigger.addEventListener('click', () => {
            form.reset();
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
