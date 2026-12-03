(() => {
    const dialog = document.getElementById('receiveModal');
    const form = document.getElementById('receiveStockForm');
    const supplier = document.getElementById('receiveSupplier');
    const destination = form.elements.destination;
    const hint = document.getElementById('receiveProductHint');
    const groups = [...form.querySelectorAll('[data-supplier-products]')];
    const submit = form.querySelector('[type="submit"]');
    const lines = [...form.querySelectorAll('[data-receive-line]')];

    function updateForm() {
        const warehouse = destination.value === 'warehouse';
        for (const group of groups) {
            const active = group.dataset.supplierProducts === supplier.value;
            group.hidden = group.disabled = !active;
        }
        let selectedCount = 0;
        for (const line of lines) {
            const row = line.closest('.receive-product');
            const selected = line.checked && !line.closest('[data-supplier-products]').disabled;
            const inputs = row.querySelector('.receive-inputs');
            const priceGroup = row.querySelector('[data-receive-store-price]');
            inputs.hidden = inputs.disabled = !selected;
            priceGroup.hidden = priceGroup.querySelector('input').disabled = warehouse;
            if (selected) selectedCount++;
        }
        hint.hidden = supplier.value !== '';
        form.elements.selection_count.value = selectedCount;
        submit.disabled = selectedCount === 0;
    }

    for (const trigger of document.querySelectorAll('[data-open-receive]')) {
        trigger.addEventListener('click', () => {
            form.reset();
            updateForm();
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

    supplier.addEventListener('change', () => {
        for (const line of lines) line.checked = false;
        updateForm();
    });
    destination.addEventListener('change', updateForm);
    form.addEventListener('change', event => {
        if (event.target.matches('[data-receive-line]')) updateForm();
    });
    form.addEventListener('submit', () => { submit.disabled = true; });

    if (dialog.hasAttribute('data-receive-errors')) {
        updateForm();
        dialog.showModal();
    }
})();
