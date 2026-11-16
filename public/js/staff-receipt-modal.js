(() => {
    const dialog = document.getElementById('staffReceiptDialog');
    if (!dialog) return;

    const frame = dialog.querySelector('[data-receipt-frame]');
    const typeSelect = dialog.querySelector('[data-receipt-type]');
    const status = dialog.querySelector('[data-receipt-status]');
    const printButton = dialog.querySelector('[data-receipt-print]');
    const cancelButton = dialog.querySelector('[data-receipt-close]:not(.staff-receipt-dialog__close)');
    const finishButton = dialog.querySelector('[data-receipt-finish]');
    const title = dialog.querySelector('#staffReceiptTitle');
    const eyebrow = dialog.querySelector('.staff-receipt-dialog__eyebrow');
    let finishUrl = null;
    const choicesFromPage = () => [...document.querySelectorAll('a[data-receipt-modal][href]')]
        .map(link => ({url: link.href, label: link.dataset.receiptLabel || link.textContent.trim()}))
        .filter((choice, index, choices) => choices.findIndex(other => other.url === choice.url) === index);

    function loadReceipt(url) {
        printButton.disabled = true;
        status.hidden = false;
        status.textContent = 'Loading receipt preview…';
        frame.src = url;
    }

    function openReceipt(url, label, options = {}) {
        const choices = Array.isArray(options.choices) && options.choices.length
            ? options.choices
            : choicesFromPage();
        if (!choices.some(choice => choice.url === url)) choices.unshift({url, label});
        typeSelect.replaceChildren(...choices.map(choice => {
            const option = new Option(choice.label, choice.url, false, choice.url === url);
            return option;
        }));
        typeSelect.hidden = choices.length < 2;
        typeSelect.closest('.staff-receipt-dialog__type').hidden = choices.length < 2;
        title.textContent = options.title || 'Receipt preview';
        eyebrow.textContent = options.eyebrow || 'RECEIPT PREVIEW';
        finishUrl = options.finishUrl || null;
        cancelButton.hidden = Boolean(finishUrl);
        finishButton.hidden = !finishUrl;
        if (!dialog.open) dialog.showModal();
        loadReceipt(url);
    }

    function closeReceiptFlow() {
        if (finishUrl) {
            window.location.assign(finishUrl);
            return;
        }
        dialog.close();
    }

    window.openStaffReceiptModal = options => {
        if (!options?.url) return;
        openReceipt(options.url, options.label, options);
    };

    document.addEventListener('staff:open-receipt', event => {
        if (event.detail?.url) openReceipt(event.detail.url, event.detail.label, event.detail);
    });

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
    dialog.querySelectorAll('[data-receipt-close]').forEach(button => button.addEventListener('click', closeReceiptFlow));
    finishButton.addEventListener('click', closeReceiptFlow);
    dialog.addEventListener('cancel', event => {
        if (!finishUrl) return;
        event.preventDefault();
        closeReceiptFlow();
    });
    dialog.addEventListener('click', event => {
        if (event.target === dialog && !finishUrl) dialog.close();
    });
    dialog.addEventListener('close', () => {
        frame.src = 'about:blank';
        printButton.disabled = true;
        status.hidden = false;
        status.textContent = 'Loading receipt preview…';
        finishUrl = null;
    });
})();
