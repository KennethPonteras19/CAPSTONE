window.ProductSearch = {
    terms(search) {
        return search.toLowerCase().trim().split(/\s+/).filter(Boolean);
    },

    matches(terms, ...fields) {
        const values = fields.map(field => (field ?? '').toLowerCase());
        return terms.every(term => values.some(value => value.includes(term)));
    },
};
