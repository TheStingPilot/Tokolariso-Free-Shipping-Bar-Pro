/* Free Shipping and Progressbar PRO - frontend part 5/6: Sydney theme cart counter synchronisation. Load order matters; see ARCHITECTURE.md. */ /* fsb-wrapper */
(function(){ /* fsb-wrapper */
const __fsbNs = window.free_shipment_progressbar_bar || {}; const __fsbFrom = {"DEBUG": "free-shipping-bar-1-core.js", "getBlocksCartData": "free-shipping-bar-3-cart-state.js", "getCartItemCount": "free-shipping-bar-3-cart-state.js", "hideBar": "free-shipping-bar-1-core.js", "isCartVisiblyEmpty": "free-shipping-bar-3-cart-state.js"}; const __fsbMissing = Object.keys(__fsbFrom).filter(function (name) { return !(name in __fsbNs); }); if (__fsbMissing.length) { console.error('[Free Shipping Bar] free-shipping-bar-5-sydney-counter.js did not start. Missing helpers: ' + __fsbMissing.map(function (name) { return name + ' (expected from ' + __fsbFrom[name] + ')'; }).join(', ') + '. The plugin scripts must load in order: 1-core, 2-address-storage, 3-cart-state, 4-checkout-address, 5-sydney-counter, 6-bar. Check optimisation plugins (combine/defer/async/exclude) and caches.'); return; } /* fsb-wrapper */
const { DEBUG, getBlocksCartData, getCartItemCount, hideBar, isCartVisiblyEmpty } = __fsbNs; /* fsb-wrapper */
function setCartCounterValue(count) {

    const normalizedCount =
        String(
            Math.max(
                0,
                Number(count) || 0
            )
        );

    const selectors = [
        '.cart-count .count',
        '.cart-count .count-number',
        '.cart-contents .count',
        '.cart-contents .count-number',
        '.site-header-cart .count',
        '.site-header-cart .count-number',
        '.header-cart .count',
        '.header-cart .count-number',
        '.sydney-header-cart .count',
        '.sydney-header-cart .count-number',
        '.menu-item-cart .count',
        '.menu-item-cart .count-number',
        '#site-header-cart .count',
        '#site-header-cart .count-number',
        '#site-header-cart .cart-count .count',
        '#site-header-cart .cart-count .count-number',
        '#site-header-cart .cart-contents .count',
        '#site-header-cart .cart-contents .count-number',
        '.wc-block-mini-cart__badge'
    ];

    const badges =
        document.querySelectorAll(
            selectors.join(',')
        );

    badges.forEach(function(badge){

        if (
            badge.closest(
                '.wishlist, .yith-wcwl, .header-wishlist-icon, [class*="wishlist"], [class*="favorite"], [class*="favourite"]'
            )
        ) {
            return;
        } // END if

        if (
            badge.textContent.trim()
            === normalizedCount
        ) {
            return;
        } // END if

        badge.textContent =
            normalizedCount;

        badge.classList.remove(
            'pulse'
        );

        void badge.offsetWidth;

        badge.classList.add(
            'pulse'
        );
    });
} // END function setCartCounterValue()

	/*
 * Sydney cart counter sync
 */

function syncSydneyCartCounter() {

    if (
        !window.wp ||
        !wp.data
    ) {
        return;
    } // END if

    /*
     * Kleine delay zodat
     * Woo Blocks klaar is
     */

    setTimeout(() => {

        const cart =
            getBlocksCartData();

        if (!cart) {
            return;
        } // END if

        /*
         * Aantal producten
         */

const count =
    isCartVisiblyEmpty()
    ? 0
    : getCartItemCount(cart);

        if (
            count <= 0
            &&
            !isCartVisiblyEmpty()
        ) {
            return;
        } // END if

        /*
         * Zoek bestaande badge
         */

        let badge =
            document.querySelector(
                '.cart-count .count'
            );

        /*
         * Sydney fallback:
         * oudere themes
         */

        if (!badge) {

            badge =
                document.querySelector(
                    '.cart-count .count-number'
                );

        } // END if (!badge)

        /*
         * Geen badge gevonden?
         * Dan zelf aanmaken
         */

        if (!badge) {

            const wrapper =
                document.querySelector(
                    '.cart-count'
                );

            if (!wrapper) {
                return;
            } // END if

            badge =
                document.createElement(
                    'span'
                );

            badge.className =
                'count';

            wrapper.appendChild(
                badge
            );

        } // END if (!badge create)

        /*
         * Alleen nummer vervangen
         */

        setCartCounterValue(count);

		if (count <= 0) {

          hideBar();

        } // END if (count <= 0)

        /*
         * Pulse animatie
         */

        badge.classList.remove(
            'pulse'
        );

        void badge.offsetWidth;

        badge.classList.add(
            'pulse'
        );

        /*
         * Debug logging
         */

        if (DEBUG) {

            console.log(
                'COUNTER UPDATED:',
                count
            );

        } // END if (DEBUG)

    }, 500);

    /* END setTimeout */

} // END function syncSydneyCartCounter()
	
Object.assign(window.free_shipment_progressbar_bar = window.free_shipment_progressbar_bar || {}, { setCartCounterValue, syncSydneyCartCounter }); /* fsb-wrapper */
})(); /* fsb-wrapper */
