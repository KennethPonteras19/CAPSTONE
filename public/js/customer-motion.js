(() => {
    'use strict';

    function initialize() {
        const root = document.querySelector('body.customer-theme .main-content');
        if (!root || !('IntersectionObserver' in window) || !Element.prototype.animate) return;

        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
        const seen = new WeakSet();
        const running = new Set();
        const targets = root.querySelectorAll([
            '.customer-page-heading', '.hero.featured-carousel', '.storefront-benefits',
            '.categories', '.home-project', '.shop-promos-heading', '.shop-promo', '.shop-promo-banner',
            '.more-hero', '.info-panel', '.more-card', '.cart-page-header',
            '.cart-items-section', '.cart-summary', '.checkout-header',
            '.checkout-card', '.checkout-summary'
        ].join(','));

        const observer = new IntersectionObserver(entries => {
            let stagger = 0;
            for (const entry of entries) {
                if (!entry.isIntersecting) continue;
                const element = entry.target;
                observer.unobserve(element);
                if (seen.has(element)) continue;
                seen.add(element);
                // Keyboard focus and reduced-motion settings always take priority.
                if (reducedMotion.matches || element.contains(document.activeElement)) continue;
                const animation = element.animate([
                    { opacity: .35, transform: 'translateY(14px)' },
                    { opacity: 1, transform: 'translateY(0)' }
                ], {
                    duration: 420,
                    delay: Math.min(stagger++ * 45, 135),
                    easing: 'cubic-bezier(.2, .7, .3, 1)'
                });
                running.add(animation);
                animation.onfinish = animation.oncancel = () => running.delete(animation);
            }
        }, { threshold: 0 });

        function synchronize() {
            observer.disconnect();
            if (reducedMotion.matches) {
                for (const animation of running) animation.cancel();
                running.clear();
                return;
            }
            targets.forEach(element => { if (!seen.has(element)) observer.observe(element); });
        }
        reducedMotion.addEventListener('change', synchronize);
        synchronize();
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, { once: true });
    else initialize();
})();
