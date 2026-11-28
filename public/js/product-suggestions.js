document.querySelectorAll('[data-product-suggestions]').forEach((input, index) => {
    const list = document.createElement('ul');
    list.id = `product-suggestions-${index}`;
    list.className = 'product-suggestions';
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', 'Matching products');
    list.hidden = true;
    document.body.append(list);

    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', list.id);
    input.setAttribute('aria-expanded', 'false');

    let timer;
    let pending;
    let active = -1;

    function close() {
        clearTimeout(timer);
        pending?.abort();
        pending = null;
        active = -1;
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
    }

    function choose(option) {
        input.value = option.dataset.name;
        input.dispatchEvent(new Event('input', {bubbles: true}));
        close();
        if (input.hasAttribute('data-submit-suggestion')) input.form.requestSubmit();
    }

    function display(items) {
        list.replaceChildren(...items.map((item, optionIndex) => {
            const option = document.createElement('li');
            option.id = `${list.id}-${optionIndex}`;
            option.dataset.name = item.name;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.textContent = item.name;
            if (item.category) {
                const category = document.createElement('small');
                category.textContent = item.category;
                option.append(category);
            }
            return option;
        }));

        if (!items.length) return;
        const rect = input.getBoundingClientRect();
        const below = window.innerHeight - rect.bottom;
        const above = below < 170 && rect.top > below;
        list.style.left = `${rect.left}px`;
        list.style.width = `${rect.width}px`;
        list.style.top = above ? 'auto' : `${rect.bottom + 4}px`;
        list.style.bottom = above ? `${window.innerHeight - rect.top + 4}px` : 'auto';
        list.style.maxHeight = `${Math.max(0, Math.min(288, (above ? rect.top : below) - 8))}px`;
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
    }

    async function lookup(search) {
        const request = new AbortController();
        pending = request;
        const url = new URL(input.dataset.productSuggestions, window.location.href);
        url.searchParams.set('search', search);
        try {
            const response = await fetch(url, {headers: {Accept: 'application/json'}, signal: request.signal});
            if (!response.ok) return;
            const {items} = await response.json();
            if (pending === request && input.value.trim() === search && document.activeElement === input) display(items);
        } catch {
            // The regular search remains available if suggestions cannot load.
        } finally {
            if (pending === request) pending = null;
        }
    }

    input.addEventListener('input', event => {
        close();
        const search = input.value.trim();
        if (!event.isComposing && search.length >= 2) timer = setTimeout(() => lookup(search), 220);
    });
    input.addEventListener('blur', close);
    input.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            if (!list.hidden || pending) event.preventDefault();
            close();
        }
        if (list.hidden) return;
        if (event.key === 'Enter' && active >= 0) {
            event.preventDefault();
            choose(list.children[active]);
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            list.children[active]?.setAttribute('aria-selected', 'false');
            active = event.key === 'ArrowDown'
                ? (active + 1) % list.children.length
                : active <= 0 ? list.children.length - 1 : active - 1;
            const option = list.children[active];
            option.setAttribute('aria-selected', 'true');
            input.setAttribute('aria-activedescendant', option.id);
            option.scrollIntoView({block: 'nearest'});
        }
    });
    list.addEventListener('pointerdown', event => event.preventDefault());
    list.addEventListener('click', event => {
        const option = event.target.closest('[role="option"]');
        if (option) choose(option);
    });
    window.addEventListener('resize', close);
    window.addEventListener('scroll', event => {
        if (!(event.target instanceof Node) || !list.contains(event.target)) close();
    }, true);
});
