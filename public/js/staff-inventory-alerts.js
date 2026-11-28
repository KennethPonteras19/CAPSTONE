(() => {
    const panel = document.querySelector('[data-inventory-alerts-url]');
    if (!panel) return;

    const content = panel.querySelector('[data-inventory-alerts-content]');
    const status = panel.querySelector('[data-inventory-alerts-status]');
    const endpoint = new URL(panel.dataset.inventoryAlertsUrl);
    const pageParam = 'stock_alerts_page';
    const refreshInterval = 5000;
    let timer;
    let refreshing = false;
    let stopped = false;

    function showStatus(message = '') {
        if (status.textContent !== message) status.textContent = message;
        status.hidden = !message;
    }

    function updateAlerts(html, page) {
        endpoint.searchParams.set(pageParam, page);
        const url = new URL(window.location.href);
        if (url.searchParams.has(pageParam) && Number(url.searchParams.get(pageParam)) !== page) {
            url.searchParams.set(pageParam, page);
            window.history.replaceState(window.history.state, '', url);
        }

        const template = document.createElement('template');
        template.innerHTML = html.trim();
        if (content.innerHTML.trim() === template.innerHTML) return;

        const focused = document.activeElement;
        const restoreFocus = content.contains(focused);
        content.replaceChildren(template.content);
        if (restoreFocus) {
            const link = [...content.querySelectorAll('a')].find(item => item.href === focused.href);
            (link ?? panel).focus({preventScroll: true});
        }
    }

    async function refresh() {
        if (refreshing || stopped || document.hidden) return;
        refreshing = true;
        const controller = new AbortController();
        const timeout = window.setTimeout(() => controller.abort(), 10000);

        try {
            const response = await fetch(endpoint, {
                headers: {Accept: 'application/json'},
                cache: 'no-store',
                signal: controller.signal,
            });
            if (response.redirected || [401, 403].includes(response.status)) {
                stopped = true;
                showStatus('Live updates ended. Reload the page to check your access.');
                return;
            }
            if (!response.ok) throw new Error('Inventory alerts request failed');

            const data = await response.json();
            if (!document.hidden) {
                updateAlerts(data.html, data.page);
                showStatus();
            }
        } catch {
            showStatus('Could not update inventory alerts. Retrying…');
        } finally {
            window.clearTimeout(timeout);
            refreshing = false;
            if (!stopped && !document.hidden) timer = window.setTimeout(refresh, refreshInterval);
        }
    }

    document.addEventListener('visibilitychange', () => {
        window.clearTimeout(timer);
        if (!document.hidden) refresh();
    });
    timer = window.setTimeout(refresh, refreshInterval);
})();
