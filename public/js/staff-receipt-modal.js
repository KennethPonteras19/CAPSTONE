(() => {
    const dialog = document.getElementById('staffReceiptDialog');
    if (!dialog) return;

    const frame = dialog.querySelector('[data-receipt-frame]');
    const typeSelect = dialog.querySelector('[data-receipt-type]');
    const status = dialog.querySelector('[data-receipt-status]');
    const printButton = dialog.querySelector('[data-receipt-print]');
    const choicesFromPage = () => [...document.querySelectorAll('a[data-receipt-modal][href]')]
        .map(link => ({url: link.href, label: link.dataset.receiptLabel || link.textContent.trim()}))
        .filter((choice, index, choices) => choices.findIndex(other => other.url === choice.url) === index);

    function loadReceipt(url) {
        printButton.disabled = true;
        status.hidden = false;
        status.textContent = 'Loading receipt preview…';
        frame.src = url;
    }

    function openReceipt(url, label) {
        const choices = choicesFromPage();
        if (!choices.some(choice => choice.url === url)) choices.unshift({url, label});
        typeSelect.replaceChildren(...choices.map(choice => {
            const option = new Option(choice.label, choice.url, false, choice.url === url);
            return option;
        }));
        typeSelect.hidden = choices.length < 2;
        typeSelect.closest('.staff-receipt-dialog__type').hidden = choices.length < 2;
        dialog.querySelector('#staffReceiptTitle').textContent = label || 'Receipt preview';
        if (!dialog.open) dialog.showModal();
        loadReceipt(url);
    }

    document.addEventListener('click', event => {
        const link = event.target.closest('a[data-receipt-modal][href]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        openReceipt(link.href, link.dataset.receiptLabel || link.textContent.trim());
    });

    document.addEventListener('submit', event => {
        const form = event.target.closest('form[data-receipt-modal]');
        if (!form || form.method.toLowerCase() !== 'get') return;
        event.preventDefault();
        const url = new URL(form.action, window.location.href);
        new URLSearchParams(new FormData(form)).forEach((value, key) => url.searchParams.set(key, value));
        openReceipt(url.toString(), form.dataset.receiptLabel || 'Receipt preview');
    });

    typeSelect.addEventListener('change', () => loadReceipt(typeSelect.value));
    frame.addEventListener('load', () => {
        if (frame.src === 'about:blank') return;
        status.hidden = true;
        status.textContent = '';
        printButton.disabled = false;
    });
    printButton.addEventListener('click', () => {
        try {
            frame.contentWindow.focus();
            frame.contentWindow.print();
        } catch {
            status.hidden = false;
            status.textContent = 'The preview could not be printed. Reload it and try again.';
        }
    });
    dialog.querySelectorAll('[data-receipt-close]').forEach(button => button.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('click', event => {
        if (event.target === dialog) dialog.close();
    });
    dialog.addEventListener('close', () => {
        frame.src = 'about:blank';
        printButton.disabled = true;
        status.hidden = false;
        status.textContent = 'Loading receipt preview…';
    });
})();
