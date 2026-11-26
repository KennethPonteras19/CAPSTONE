(() => {
    const region = document.querySelector('[data-order-updates]');
    const message = document.querySelector('[data-order-update-message]');
    const dialog = document.querySelector('[data-online-payment-dialog]');
    const paymentButton = '[data-show-online-payment]';
    const referencePanel = dialog?.querySelector('[data-payment-reference-panel]');
    const referenceForm = referencePanel?.querySelector('[data-payment-reference-form]');
    const referenceClock = referencePanel?.querySelector('[data-reference-deadline]');
    const referenceFeedback = referencePanel?.querySelector('[data-payment-reference-feedback]');
    const referenceReceived = dialog?.querySelector('[data-payment-reference-received]');
    let serverOffset = Number(region.dataset.serverTime || Date.now()) - Date.now();
    let referenceCountdown;
    let submittingReference = false;
    let timer;
    let refreshing = false;
    let stopped = false;

    if (dialog) {
        region.addEventListener('click', event => {
            if (event.target.closest(paymentButton) && !dialog.open) dialog.showModal();
        });
        dialog.addEventListener('close', () => {
            (region.querySelector(paymentButton) ?? region.querySelector('[data-order-status]'))?.focus();
        });

        const url = new URL(window.location.href);
        if (url.searchParams.get('payment') === '1') {
            url.searchParams.delete('payment');
            window.history.replaceState(window.history.state, '', url);
            dialog.showModal();
        }
    }

    function updateReferenceClock() {
        if (referencePanel.hidden) return;

        const seconds = Math.max(0, Math.ceil((Number(referenceClock.dataset.referenceDeadline) - Date.now() - serverOffset) / 1000));
        const time = `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`;
        const justExpired = seconds === 0 && referenceClock.textContent !== time;
        if (referenceClock.textContent !== time) referenceClock.textContent = time;
        referenceForm.querySelector('button').disabled = submittingReference || seconds === 0;

        if (justExpired) {
            referenceFeedback.textContent = 'The deadline has passed. Checking your order status…';
            refresh();
        }
    }

    function finishReference(received) {
        if (referenceReceived) referenceReceived.hidden = !received;
        if (!referencePanel || referencePanel.hidden) return;

        const focused = referencePanel.contains(document.activeElement);
        referencePanel.hidden = true;
        window.clearInterval(referenceCountdown);
        if (focused && dialog.open) dialog.querySelector('.service-dialog-close').focus();
    }

    if (referenceForm) {
        referenceCountdown = window.setInterval(updateReferenceClock, 250);
        updateReferenceClock();
        referenceForm.addEventListener('submit', async event => {
            event.preventDefault();
            if (submittingReference || referenceForm.querySelector('button').disabled) return;

            submittingReference = true;
            updateReferenceClock();
            referenceFeedback.textContent = 'Submitting reference…';
            try {
                const response = await fetch(referenceForm.action, {
                    method: 'POST',
                    headers: {Accept: 'application/json'},
                    body: new FormData(referenceForm),
                });
                const result = await response.json().catch(() => ({}));
                if (!response.ok || response.redirected) {
                    throw new Error(result.errors?.reference?.[0] || 'Unable to submit your reference. Try again.');
                }

                finishReference(true);
            } catch (error) {
                referenceFeedback.textContent = error.message;
            } finally {
                submittingReference = false;
                updateReferenceClock();
                refresh();
            }
        });
    }

    function updateOrder(html) {
        const template = document.createElement('template');
        template.innerHTML = html.trim();
        if (region.innerHTML.trim() === template.innerHTML) return;

        const focused = document.activeElement;
        const focusedLink = region.contains(focused) && focused.matches('a') ? focused.href : null;
        const focusedPayment = region.contains(focused) && focused.matches(paymentButton);
        region.replaceChildren(template.content);

        if (focusedLink) {
            [...region.querySelectorAll('a')].find(link => link.href === focusedLink)?.focus({preventScroll: true});
        }
        if (focusedPayment) {
            (region.querySelector(paymentButton) ?? region.querySelector('[data-order-status]'))?.focus({preventScroll: true});
        }

        if (dialog) {
            if (!region.querySelector('[data-payment-reference-required]')) {
                finishReference(Boolean(region.querySelector('[data-payment-reference-submitted]')));
            }
            if (region.querySelector(paymentButton)) {
                dialog.querySelector('[data-dialog-balance]').textContent = region.querySelector('[data-order-balance]').textContent;
            } else if (dialog.open) {
                dialog.close();
            }
        }

        const status = region.querySelector('[data-order-status]')?.textContent;
        const payment = region.querySelector('[data-order-payment]')?.textContent;
        message.textContent = status ? `Order updated. ${status}. ${payment}.` : 'Order list updated.';
    }

    async function refresh() {
        if (document.hidden || refreshing || stopped) return;
        refreshing = true;
        const controller = new AbortController();
        const timeout = window.setTimeout(() => controller.abort(), 10000);
        try {
            const response = await fetch(region.dataset.orderUpdates, {
                headers: {Accept: 'application/json'},
                cache: 'no-store',
                signal: controller.signal,
            });
            if (response.redirected || [401, 403, 404].includes(response.status)) {
                stopped = true;
                message.textContent = 'Live updates ended. Reload the page to check your access.';
                message.classList.remove('storefront-sr-only');
                region.querySelector(paymentButton)?.remove();
                window.clearInterval(referenceCountdown);
                if (dialog?.open) dialog.close();
                return;
            }
            if (response.ok && !document.hidden) {
                const result = await response.json();
                serverOffset = result.serverTime - Date.now();
                updateOrder(result.html);
            }
        } catch {
            // Keep the last confirmed order information while reconnecting.
        } finally {
            window.clearTimeout(timeout);
            refreshing = false;
            if (!document.hidden && !stopped) timer = window.setTimeout(refresh, 3000);
        }
    }

    document.addEventListener('visibilitychange', () => {
        window.clearTimeout(timer);
        if (!document.hidden) refresh();
    });
    timer = window.setTimeout(refresh, 3000);
})();
