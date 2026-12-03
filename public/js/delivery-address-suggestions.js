document.querySelectorAll('[data-delivery-address-field]').forEach(field => {
    const address = field.querySelector('textarea');
    const suggestions = field.querySelector('#deliveryAddressSuggestions');
    const status = field.querySelector('#deliveryAddressSearchStatus');
    const source = field.querySelector('#deliveryAddressSource');
    let timer;
    let search;

    function dismissSuggestions() {
        window.clearTimeout(timer);
        search?.abort();
        suggestions.hidden = true;
        source.hidden = true;
        status.textContent = '';
    }

    async function findAddresses(query) {
        const requestSearch = new AbortController();
        search = requestSearch;
        status.textContent = 'Searching addresses…';

        try {
            const response = await fetch(suggestions.dataset.url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({query}),
                signal: requestSearch.signal,
            });
            if (!response.ok || response.redirected) throw new Error();
            const {addresses} = await response.json();
            if (requestSearch.signal.aborted) return;

            suggestions.replaceChildren(...addresses.map(label => {
                const item = document.createElement('li');
                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = label;
                item.append(button);
                return item;
            }));
            suggestions.hidden = addresses.length === 0;
            source.hidden = suggestions.hidden;
            status.textContent = suggestions.hidden ? 'No matching addresses. You can enter your address manually.' : '';
        } catch {
            if (!requestSearch.signal.aborted) status.textContent = 'Address suggestions are unavailable. You can enter your address manually.';
        }
    }

    function queueAddressSearch(event) {
        dismissSuggestions();
        const query = address.value.replace(/\s+/g, ' ').trim();
        if (event.isComposing || query.length < 3 || query.length > 200) return;

        timer = window.setTimeout(() => findAddresses(query), 325);
    }

    address.addEventListener('input', queueAddressSearch);
    address.addEventListener('compositionend', queueAddressSearch);
    field.addEventListener('focusout', event => {
        if (!field.contains(event.relatedTarget)) dismissSuggestions();
    });
    field.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            event.preventDefault();
            address.focus();
            dismissSuggestions();
        } else if (!suggestions.hidden && event.key === 'ArrowDown' && event.target === address
            && address.selectionEnd === address.value.length) {
            event.preventDefault();
            suggestions.querySelector('button')?.focus();
        }
    });
    suggestions.addEventListener('pointerdown', event => {
        if (event.target.closest('button')) event.preventDefault();
    });
    suggestions.addEventListener('click', event => {
        const choice = event.target.closest('button');
        if (!choice) return;

        address.value = choice.textContent;
        address.focus();
        dismissSuggestions();
        address.dispatchEvent(new Event('change', {bubbles: true}));
    });
});
