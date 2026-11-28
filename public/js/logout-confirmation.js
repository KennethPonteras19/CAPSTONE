(() => {
    const dialog = document.querySelector('[data-logout-confirmation]');
    if (!dialog) return;

    document.body.append(dialog);
    let logoutForm;

    document.addEventListener('submit', event => {
        if (!event.target.matches('form[data-confirm-logout]')) return;

        if (typeof dialog.showModal !== 'function') {
            if (!window.confirm(dialog.querySelector('h2').textContent)) event.preventDefault();
            return;
        }

        event.preventDefault();
        if (dialog.open) return;
        logoutForm = event.target;
        dialog.returnValue = 'cancel';
        dialog.showModal();
    });

    dialog.addEventListener('close', () => {
        const form = logoutForm;
        logoutForm = null;
        if (dialog.returnValue === 'logout') form?.submit();
    });
})();
