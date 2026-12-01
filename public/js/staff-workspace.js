(() => {
    const clock = document.getElementById('dateTime');
    const dateFormat = new Intl.DateTimeFormat('en-US', {timeZone: 'Asia/Manila', year: 'numeric', month: 'numeric', day: 'numeric'});
    const timeFormat = new Intl.DateTimeFormat('en-US', {timeZone: 'Asia/Manila', hour: 'numeric', minute: '2-digit', second: '2-digit', hour12: true});
    const updateClock = () => {
        if (!clock) return;
        const now = new Date();
        clock.textContent = `${dateFormat.format(now)} | ${timeFormat.format(now)}`;
        clock.dateTime = now.toISOString();
    };
    updateClock();
    document.querySelectorAll('[data-customer-action]').forEach(link => {
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            link.setAttribute('aria-busy', 'true');
            // Native navigation retains the server's validation and error responses.
        });
    });
    window.addEventListener('pageshow', () => {
        document.querySelectorAll('[data-customer-action]').forEach(link => link.removeAttribute('aria-busy'));
        if (location.hash === '#customerForm') document.getElementById('customerForm')?.focus();
        const scrollKey = `tmta:order-scroll:${location.pathname}`;
        try {
            const savedScroll = sessionStorage.getItem(scrollKey);
            if (savedScroll !== null) {
                sessionStorage.removeItem(scrollKey);
                const scrollY = Number(savedScroll);
                if (Number.isFinite(scrollY) && scrollY >= 0) requestAnimationFrame(() => window.scrollTo(0, scrollY));
            }
        } catch { /* Storage may be unavailable in private browsing. */ }
    });
    setInterval(updateClock, 1000);
    let dirty = false;
    document.addEventListener('input', () => { dirty = true; });
    document.addEventListener('change', () => { dirty = true; });
    document.querySelectorAll('[data-discount-on-enter]').forEach(input => {
        input.addEventListener('keydown', event => {
            if (event.key !== 'Enter' || event.isComposing) return;
            event.preventDefault();
            if (!event.repeat) input.form.requestSubmit();
        });
    });
    document.querySelectorAll('[data-record-payment]').forEach(form => {
        const method = form.elements.method;
        const reference = form.elements.reference;
        const field = form.querySelector('[data-payment-reference-field]');
        const updateReference = () => {
            const online = method.value === 'Online';
            field.hidden = !online;
            reference.disabled = !online;
            reference.required = online;
        };
        method.addEventListener('change', updateReference);
        window.addEventListener('pageshow', updateReference);
        updateReference();
    });
    document.querySelectorAll('[data-print]').forEach(button => button.addEventListener('click', () => window.print()));
    document.querySelectorAll('form[data-confirm]').forEach(form => form.addEventListener('submit', event => {
        if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    }));
    document.querySelectorAll('form[data-preserve-scroll]').forEach(form => form.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        try { sessionStorage.setItem(`tmta:order-scroll:${location.pathname}`, String(window.scrollY)); }
        catch { /* Storage may be unavailable in private browsing. */ }
    }));
    document.querySelectorAll('[data-auto-dismiss]').forEach(notice => {
        const dismiss = () => {
            notice.classList.add('is-dismissing');
            window.setTimeout(() => notice.remove(), 220);
        };
        notice.querySelector('.notice-dismiss')?.addEventListener('click', dismiss);
        window.setTimeout(dismiss, Number(notice.dataset.autoDismiss) || 5000);
    });
    const deliveryConfirmations = document.querySelector('[data-delivery-confirmations-url]');
    if (deliveryConfirmations) {
        const notice = deliveryConfirmations.querySelector('.delivery-confirmations-notice');
        const countLabel = notice.querySelector('[data-delivery-confirmation-count]');
        let refreshing = false;
        const refreshDeliveries = async () => {
            if (document.hidden || refreshing) return;

            refreshing = true;
            const controller = new AbortController();
            const timeout = window.setTimeout(() => controller.abort(), 10000);
            try {
                const response = await fetch(deliveryConfirmations.dataset.deliveryConfirmationsUrl, {
                    headers: {Accept: 'application/json'},
                    cache: 'no-store',
                    signal: controller.signal,
                });
                if (response.redirected || [401, 403].includes(response.status)) {
                    window.clearInterval(deliveryTimer);
                    document.removeEventListener('visibilitychange', refreshDeliveries);
                    notice.hidden = true;
                    return;
                }
                if (response.ok) {
                    const {count} = await response.json();
                    notice.hidden = count === 0;
                    if (countLabel.textContent !== String(count)) countLabel.textContent = count;
                }
            } catch {
                // Keep the last count while reconnecting.
            } finally {
                window.clearTimeout(timeout);
                refreshing = false;
            }
        };
        const deliveryTimer = window.setInterval(refreshDeliveries, 5000);
        document.addEventListener('visibilitychange', refreshDeliveries);
    }
    // Refresh read-only lists without interrupting filters, customer edits, or payments.
    if (document.querySelector('[data-auto-refresh]')) {
        setInterval(() => { if (!dirty && !document.hidden) window.location.reload(); }, 60000);
    }
})();
