document.querySelectorAll('[data-login-recaptcha]').forEach(container => {
    const form = container.closest('form');
    const submit = form.querySelector('[type="submit"]');
    const action = container.dataset.captchaAction || 'log in';
    const widget = container.querySelector('[data-recaptcha-widget]');
    const status = container.querySelector('[data-recaptcha-status]');
    let widgetId;
    let submitting = false;

    form.addEventListener('submit', event => {
        if (submitting || widgetId === undefined || !window.grecaptcha.getResponse(widgetId)) {
            event.preventDefault();
            if (status) status.textContent = 'Complete the “I’m not a robot” check to continue. If it does not load, check your connection and reload this page.';
            return;
        }

        submitting = true;
        submit.disabled = true;
        submit.textContent = 'Verifying…';
    });

    if (!widget) {
        submit.disabled = true;
        return;
    }

    const loadError = () => {
        status.textContent = 'Unable to load reCAPTCHA. Check your connection and reload this page.';
    };
    const timeout = window.setTimeout(loadError, 15000);

    window.loginRecaptchaReady = () => {
        window.clearTimeout(timeout);
        try {
            widgetId = window.grecaptcha.render(widget, {
                sitekey: widget.dataset.sitekey,
                size: container.clientWidth < 304 ? 'compact' : 'normal',
                callback: () => { status.textContent = `Verification complete. You can ${action}.`; },
                'expired-callback': () => { status.textContent = 'Verification expired. Complete the check again.'; },
                'error-callback': loadError,
            });
            const frame = widget.firstElementChild;
            if (frame) {
                const fitWidget = () => {
                    if (!frame.offsetWidth) return;
                    const scale = Math.min(1, widget.clientWidth / frame.offsetWidth);
                    frame.style.transform = scale < 1 ? `scale(${scale})` : '';
                    widget.style.height = scale < 1 ? `${frame.offsetHeight * scale}px` : '';
                };
                fitWidget();
                window.addEventListener('resize', fitWidget);
            }
            status.textContent = 'Complete the “I’m not a robot” check to continue.';
        } catch {
            loadError();
        }
    };

    const script = document.createElement('script');
    script.nonce = document.currentScript.nonce;
    script.src = 'https://www.google.com/recaptcha/api.js?onload=loginRecaptchaReady&render=explicit';
    script.async = true;
    script.onerror = () => {
        window.clearTimeout(timeout);
        loadError();
    };
    document.head.appendChild(script);
});
