(() => {
    const field = document.querySelector('[data-guest-cart-field]');
    const notice = document.querySelector('[data-guest-cart-notice]');
    try {
        const items = JSON.parse(sessionStorage.getItem('tmta:guest-cart'));
        if (!Array.isArray(items) || !items.length) return;

        const id = sessionStorage.getItem('tmta:guest-cart-id') || crypto.randomUUID();
        sessionStorage.setItem('tmta:guest-cart-id', id);
        field.value = JSON.stringify({id, items});
        notice.hidden = false;
    } catch {
        // Sign-in still works when browser storage is unavailable.
    }
})();
