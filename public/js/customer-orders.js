(() => {
    const region = document.querySelector('[data-order-updates]');
    const tracking = document.querySelector('[data-order-tracking]');
    const items = document.querySelector('[data-order-items]');
    const message = document.querySelector('[data-order-update-message]');
    const initialPaymentDialog = document.querySelector('[data-online-payment-dialog]');
    const paymentButton = '[data-show-online-payment]';
    const cancelDialog = document.querySelector('[data-cancel-order-dialog]');
    const cancelButton = '[data-cancel-order]';
    const receiptButton = '[data-confirm-delivery-receipt]';
    let dialog;
    let referencePanel;
    let referenceForm;
    let referenceClock;
    let referenceFeedback;
    let referenceReceived;
    let serverOffset = Number(region.dataset.serverTime || Date.now()) - Date.now();
    let referenceCountdown;
    let submittingReference = false;
    let timer;
    let refreshing = false;
    let stopped = false;

    const url = new URL(window.location.href);
    if (url.searchParams.has('reference_received')) {
        url.searchParams.delete('reference_received');
        window.history.replaceState(window.history.state, '', url);
        tracking?.querySelector('[data-payment-reference-confirmation]')?.focus();
    }

    region.addEventListener('click', event => {
        if (event.target.closest(paymentButton) && dialog && !dialog.open) dialog.showModal();
    });

    if (cancelDialog) {
        region.addEventListener('click', event => {
            if (event.target.closest(cancelButton) && !cancelDialog.open) cancelDialog.showModal();
        });
        cancelDialog.addEventListener('close', () => {
            (region.querySelector(cancelButton) ?? region.querySelector('[data-order-status]'))?.focus({preventScroll: true});
        });
    }

    function updateReferenceClock() {
        if (referencePanel.hidden) return;
        if (!referenceClock) {
            referenceForm.querySelector('button').disabled = submittingReference;
            return;
        }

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

    function attachPaymentDialog(element) {
        dialog = element;
        referencePanel = dialog.querySelector('[data-payment-reference-panel]');
        referenceForm = referencePanel?.querySelector('[data-payment-reference-form], [data-payment-screenshot-form]');
        referenceClock = referencePanel?.querySelector('[data-reference-deadline]');
        referenceFeedback = referencePanel?.querySelector('[data-payment-reference-feedback]');
        referenceReceived = dialog.querySelector('[data-payment-reference-received]');
        dialog.addEventListener('close', () => {
            (region.querySelector(paymentButton) ?? region.querySelector('[data-order-status]'))?.focus();
        });

        if (!referenceForm) return;
        if (referenceClock) referenceCountdown = window.setInterval(updateReferenceClock, 250);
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
                if (!response.ok || response.redirected || !result.redirect) {
                    throw new Error(result.errors?.screenshot?.[0] || result.errors?.reference?.[0] || 'Unable to submit your payment details. Try again.');
                }

                window.location.replace(result.redirect);
                stopped = true;
            } catch (error) {
                referenceFeedback.textContent = error.message;
            } finally {
                if (!stopped) {
                    submittingReference = false;
                    updateReferenceClock();
                    refresh();
                }
            }
        });
    }

    if (initialPaymentDialog) {
        attachPaymentDialog(initialPaymentDialog);
        if (url.searchParams.get('payment') === '1' || referenceFeedback?.textContent.trim()) {
            url.searchParams.delete('payment');
            window.history.replaceState(window.history.state, '', url);
            dialog.showModal();
        }
    }

    function updateOrder(html, trackingHtml) {
        const template = document.createElement('template');
        if (tracking && typeof trackingHtml === 'string') {
            template.innerHTML = trackingHtml.trim();
            if (tracking.innerHTML.trim() !== template.innerHTML) {
                const restoreFocus = tracking.contains(document.activeElement);
                tracking.replaceChildren(template.content);
                if (restoreFocus) {
                    (tracking.querySelector('[data-payment-reference-confirmation]') ?? region.querySelector('[data-order-status]'))?.focus({preventScroll: true});
                }
            }
        }

        template.innerHTML = html.trim();
        if (region.innerHTML.trim() === template.innerHTML) return;

        const focused = document.activeElement;
        const focusedLink = region.contains(focused) && focused.matches('a') ? focused.href : null;
        const focusedAction = region.contains(focused) && [paymentButton, cancelButton, receiptButton].find(selector => focused.matches(selector));
        region.replaceChildren(template.content);

        if (focusedLink) {
            [...region.querySelectorAll('a')].find(link => link.href === focusedLink)?.focus({preventScroll: true});
        }
        if (focusedAction) {
            (region.querySelector(focusedAction) ?? region.querySelector('[data-order-status]'))?.focus({preventScroll: true});
        }

        if (dialog) {
            const requirement = region.querySelector(referenceClock ? '[data-payment-reference-required]' : '[data-payment-screenshot-available]');
            if (!requirement) {
                finishReference(Boolean(region.querySelector('[data-payment-reference-submitted]')));
            } else if (referenceClock && referenceClock.dataset.referenceDeadline !== requirement.dataset.paymentReferenceRequired) {
                referenceClock.dataset.referenceDeadline = requirement.dataset.paymentReferenceRequired;
                referenceClock.dateTime = new Date(Number(referenceClock.dataset.referenceDeadline)).toISOString();
                updateReferenceClock();
            }
            if (region.querySelector(paymentButton)) {
                dialog.querySelector('[data-dialog-balance]').textContent = region.querySelector('[data-order-balance]').textContent;
            } else {
                if (dialog.open) dialog.close();
                dialog.remove();
                dialog = null;
            }
        }

        if (cancelDialog?.open && !region.querySelector(cancelButton)) cancelDialog.close();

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
            const endpoint = new URL(region.dataset.orderUpdates);
            if (!dialog) endpoint.searchParams.set('include_payment_dialog', '1');
            if (items) endpoint.searchParams.set('items_version', items.dataset.orderVersion);
            const response = await fetch(endpoint, {
                headers: {Accept: 'application/json'},
                cache: 'no-store',
                signal: controller.signal,
            });
            if (response.redirected || [401, 403, 404].includes(response.status)) {
                stopped = true;
                message.textContent = 'Live updates ended. Reload the page to check your access.';
                message.classList.remove('storefront-sr-only');
                region.querySelector(paymentButton)?.remove();
                region.querySelector(cancelButton)?.remove();
                region.querySelector(receiptButton)?.closest('form').remove();
                window.clearInterval(referenceCountdown);
                if (dialog?.open) dialog.close();
                if (cancelDialog?.open) cancelDialog.close();
                return;
            }
            if (response.ok && !document.hidden) {
                const result = await response.json();
                serverOffset = result.serverTime - Date.now();
                if (!dialog && result.paymentDialog) {
                    const template = document.createElement('template');
                    template.innerHTML = result.paymentDialog.trim();
                    const element = template.content.firstElementChild;
                    document.body.append(element);
                    attachPaymentDialog(element);
                }
                if (items && typeof result.items === 'string') {
                    if (items.innerHTML.trim() !== result.items.trim()) items.innerHTML = result.items;
                    items.dataset.orderVersion = result.version;
                }
                updateOrder(result.html, result.tracking);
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
