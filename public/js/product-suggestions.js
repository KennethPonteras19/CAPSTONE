let productSuggestionCount = 0;

function attachProductSuggestions(input, {
    container = document.body, find, onChoose, listLabel = 'Matching products', emptyMessage = 'No matching products',
} = {}) {
    const listeners = new AbortController();
    const options = {signal: listeners.signal};
    const list = document.createElement('ul');
    list.id = `product-suggestions-${productSuggestionCount++}`;
    list.className = 'product-suggestions';
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', listLabel);
    list.hidden = true;
    container.append(list);

    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', list.id);
    input.setAttribute('aria-expanded', 'false');

    let timer;
    let pending;
    let active = -1;
    let results = [];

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
        if (onChoose) onChoose(option.dataset.id);
        else input.dispatchEvent(new Event('input', {bubbles: true}));
        close();
        if (input.hasAttribute('data-submit-suggestion')) input.form.requestSubmit();
    }

    function display(items) {
        results = items.map((item, optionIndex) => {
            const option = document.createElement('li');
            option.id = `${list.id}-${optionIndex}`;
            option.dataset.name = item.name;
            if (item.id != null) option.dataset.id = item.id;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.textContent = item.name;
            const description = item.description ?? item.category;
            if (description) {
                const detail = document.createElement('small');
                detail.textContent = description;
                option.append(detail);
            }
            return option;
        });
        list.replaceChildren(...results);

        if (!results.length) {
            if (!find) return;
            const message = document.createElement('li');
            message.setAttribute('role', 'status');
            message.textContent = emptyMessage;
            list.append(message);
        }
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
        if (event.isComposing) return;
        const search = input.value.trim();
        if (find) display(find(search));
        else if (search.length >= 2) timer = setTimeout(() => lookup(search), 220);
    }, options);
    input.addEventListener('blur', close, options);
    if (find) {
        const show = () => {
            if (list.hidden) display(find(''));
        };
        input.addEventListener('focus', show, options);
        input.addEventListener('click', show, options);
    }
    input.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            if (!list.hidden || pending) event.preventDefault();
            close();
        }
        const isArrow = event.key === 'ArrowDown' || event.key === 'ArrowUp';
        if (isArrow && find && list.hidden) display(find(''));
        if (list.hidden || !results.length) return;
        if (event.key === 'Enter' && active >= 0) {
            event.preventDefault();
            choose(results[active]);
        } else if (isArrow) {
            event.preventDefault();
            results[active]?.setAttribute('aria-selected', 'false');
            active = event.key === 'ArrowDown'
                ? (active + 1) % results.length
                : active <= 0 ? results.length - 1 : active - 1;
            const option = results[active];
            option.setAttribute('aria-selected', 'true');
            input.setAttribute('aria-activedescendant', option.id);
            option.scrollIntoView({block: 'nearest'});
        }
    }, options);
    list.addEventListener('pointerdown', event => event.preventDefault());
    list.addEventListener('click', event => {
        const option = event.target.closest('[role="option"]');
        if (option) choose(option);
    });
    window.addEventListener('resize', close, options);
    window.addEventListener('scroll', event => {
        if (!(event.target instanceof Node) || !list.contains(event.target)) close();
    }, {...options, capture: true});

    return () => {
        close();
        listeners.abort();
        list.remove();
    };
}

document.querySelectorAll('[data-product-suggestions]').forEach(input => attachProductSuggestions(input));
