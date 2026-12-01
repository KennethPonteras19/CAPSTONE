(() => {
    const root = document.documentElement;
    const read = key => { try { return localStorage.getItem(key); } catch { return null; } };
    const save = (key, value) => { try { localStorage.setItem(key, value); } catch { /* Private browsing can disable storage. */ } };
    const systemTheme = matchMedia('(prefers-color-scheme: dark)');
    let preference = read('tmta-theme');
    root.dataset.theme = ['light', 'dark'].includes(preference) ? preference : (systemTheme.matches ? 'dark' : 'light');
    root.dataset.sidebarCollapsed = read('tmta-sidebar-collapsed') === 'true' ? 'true' : 'false';
    function labels() {
        document.querySelectorAll('[data-theme-toggle]').forEach(button => {
            const dark = root.dataset.theme === 'dark';
            button.setAttribute('aria-pressed', String(dark));
            button.setAttribute('aria-label', `Switch to ${dark ? 'light' : 'dark'} mode`);
            button.title = button.getAttribute('aria-label');
            button.querySelector('svg').innerHTML = dark
                ? '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.5 1.5M17.5 17.5 19 19M5 19l1.5-1.5M17.5 6.5 19 5"/>'
                : '<path d="M20.5 13A8.5 8.5 0 0 1 11 3.5 8.5 8.5 0 1 0 20.5 13Z"/>';
        });
        document.querySelectorAll('[data-sidebar-toggle]').forEach(button => {
            const collapsed = root.dataset.sidebarCollapsed === 'true';
            button.setAttribute('aria-expanded', String(!collapsed));
            button.setAttribute('aria-label', `${collapsed ? 'Expand' : 'Collapse'} navigation`);
            button.title = button.getAttribute('aria-label');
        });
    }
    systemTheme.addEventListener('change', event => {
        if (!['light', 'dark'].includes(preference)) { root.dataset.theme = event.matches ? 'dark' : 'light'; labels(); }
    });
    document.addEventListener('DOMContentLoaded', () => {
        labels();
        document.getElementById('workspace-role')?.addEventListener('change', event => event.currentTarget.form.requestSubmit());
        document.addEventListener('click', event => {
            if (event.target.closest('[data-theme-toggle]')) {
                preference = root.dataset.theme === 'dark' ? 'light' : 'dark';
                root.dataset.theme = preference; save('tmta-theme', preference); labels();
            }
            if (event.target.closest('[data-sidebar-toggle]')) {
                root.dataset.sidebarCollapsed = String(root.dataset.sidebarCollapsed !== 'true');
                save('tmta-sidebar-collapsed', root.dataset.sidebarCollapsed); labels();
                // Maps/charts may observe window resizing when the available width changes.
                window.dispatchEvent(new Event('resize'));
            }
        });
        document.querySelectorAll('[data-customer-contact-form]').forEach(form => {
            const primary = form.elements.phone, backup = form.elements.backup_phone;
            const normalize = value => {
                const digits = value.replace(/\D/g, '');
                return digits.length === 12 && digits.startsWith('63') ? '0' + digits.slice(2) : digits;
            };
            const validate = () => {
                [primary, backup].forEach(input => {
                    const length = input.value.replace(/\D/g, '').length;
                    input.setCustomValidity(input.value && (length < 7 || length > 15) ? 'Enter a contact number containing 7 to 15 digits.' : '');
                });
                if (backup.value && normalize(backup.value) === normalize(primary.value)) backup.setCustomValidity('Use a different backup contact number.');
            };
            form.addEventListener('input', validate);
            validate();
        });
    });
})();
