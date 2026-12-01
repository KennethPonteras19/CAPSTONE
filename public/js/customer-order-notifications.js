(() => {
    const button = document.querySelector('[data-open-order-notifications]');
    const dialog = document.querySelector('#customer-order-notifications');
    if (!button || !dialog) return;

    const badge = button.querySelector('[data-order-notification-count]');
    const list = dialog.querySelector('[data-order-notification-list]');
    const status = dialog.querySelector('[data-order-notification-status]');
    const more = dialog.querySelector('[data-more-order-notifications]');
    const clear = dialog.querySelector('[data-clear-order-notifications]');
    const close = dialog.querySelector('.service-dialog-close');
    let summaryRequest;
    let dialogRequest;
    let next = null;
    let latest = null;

    function showStatus(message) {
        status.hidden = !message;
        status.textContent = message;
    }

    function showCount(unread) {
        badge.hidden = unread === 0;
        badge.textContent = unread > 99 ? '99+' : unread;
        button.setAttribute('aria-label', unread ? `Order notifications (${unread} unread)` : 'Order notifications');
    }

    async function requestJson(url, options) {
        const response = await fetch(url, {
            ...options,
            headers: {Accept: 'application/json', ...options.headers},
            cache: 'no-store',
        });
        if (!response.ok || response.redirected) throw new Error('Unable to load notifications.');
        return response.json();
    }

    function updateNotifications(url, through, signal) {
        return requestJson(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': dialog.dataset.csrfToken},
            body: JSON.stringify({through}),
            signal,
        });
    }

    async function refreshCount() {
        if (document.hidden || dialog.open || summaryRequest) return;
        const request = new AbortController();
        summaryRequest = request;
        const url = new URL(dialog.dataset.notificationsUrl);
        url.searchParams.set('summary', '1');
        try {
            const data = await requestJson(url, {signal: request.signal});
            if (!request.signal.aborted) showCount(data.unread);
        } catch {
            // Keep the last known count until the next check.
        } finally {
            if (summaryRequest === request) summaryRequest = null;
        }
    }

    function appendUpdate(update) {
        const item = document.createElement('li');
        const link = document.createElement('a');
        const message = document.createElement('div');
        const time = document.createElement('time');
        link.href = update.orderUrl;
        link.textContent = update.orderNumber;
        message.textContent = update.message;
        time.dateTime = update.timestamp;
        time.textContent = update.date;
        item.append(link, message, time);
        list.append(item);
    }

    async function loadUpdates(before = null) {
        const {signal} = dialogRequest;
        const url = new URL(dialog.dataset.notificationsUrl);
        if (before !== null) url.searchParams.set('before', before);
        more.disabled = true;
        clear.disabled = true;
        showStatus('Loading order updates…');

        try {
            const data = await requestJson(url, {signal});
            if (signal.aborted) return;
            data.updates.forEach(appendUpdate);
            if (before === null) latest = data.updates[0]?.id ?? null;
            clear.hidden = latest === null;
            next = data.next;
            const restoreFocus = next === null && document.activeElement === more;
            more.hidden = next === null;
            if (restoreFocus) close.focus({preventScroll: true});
            showStatus(list.children.length ? '' : 'No order updates yet.');
            showCount(data.unread);

            if (before === null && data.unread && latest !== null) {
                try {
                    const result = await updateNotifications(dialog.dataset.notificationsReadUrl, latest, signal);
                    if (!signal.aborted) showCount(result.unread);
                } catch {
                    // Keep updates in the list if the read receipt could not be saved.
                }
            }
        } catch {
            if (!signal.aborted) showStatus('Order updates couldn’t be loaded. Try again.');
        } finally {
            if (!signal.aborted) {
                more.disabled = false;
                clear.disabled = false;
            }
        }
    }

    function resetUpdates() {
        list.replaceChildren();
        clear.hidden = true;
        more.hidden = true;
        next = null;
        latest = null;
    }

    async function clearUpdates() {
        if (latest === null) return;

        const {signal} = dialogRequest;
        clear.disabled = true;
        more.disabled = true;
        showStatus('Clearing order updates…');
        try {
            const result = await updateNotifications(dialog.dataset.notificationsClearUrl, latest, signal);
            if (signal.aborted) return;
            showCount(result.unread);
            resetUpdates();
            close.focus({preventScroll: true});
            loadUpdates();
        } catch {
            if (!signal.aborted) {
                showStatus('Order updates couldn’t be cleared. Try again.');
                clear.disabled = false;
                more.disabled = false;
                clear.focus({preventScroll: true});
            }
        }
    }

    document.body.append(dialog);
    button.addEventListener('click', () => {
        summaryRequest?.abort();
        summaryRequest = null;
        dialogRequest = new AbortController();
        resetUpdates();
        dialog.showModal();
        dialog.scrollTop = 0;
        loadUpdates();
    });
    more.addEventListener('click', () => loadUpdates(next));
    clear.addEventListener('click', clearUpdates);
    dialog.addEventListener('close', () => {
        dialogRequest.abort();
        button.focus({preventScroll: true});
        refreshCount();
    });
    document.addEventListener('visibilitychange', refreshCount);
    window.setInterval(refreshCount, 20000);
    refreshCount();
})();
