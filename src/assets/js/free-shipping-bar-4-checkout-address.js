/* Free Shipping and Progressbar PRO - frontend part 4/6: Shipping address from the Blocks store or checkout fields. Load order matters; see ARCHITECTURE.md. */ /* fsb-wrapper */
(function(){ /* fsb-wrapper */
const __fsbNs = window.free_shipment_progressbar_bar || {}; const __fsbFrom = {"normalizeCartAddress": "free-shipping-bar-2-address-storage.js"}; const __fsbMissing = Object.keys(__fsbFrom).filter(function (name) { return !(name in __fsbNs); }); if (__fsbMissing.length) { console.error('[Free Shipping Bar] free-shipping-bar-4-checkout-address.js did not start. Missing helpers: ' + __fsbMissing.map(function (name) { return name + ' (expected from ' + __fsbFrom[name] + ')'; }).join(', ') + '. The plugin scripts must load in order: 1-core, 2-address-storage, 3-cart-state, 4-checkout-address, 5-sydney-counter, 6-bar. Check optimisation plugins (combine/defer/async/exclude) and caches.'); return; } /* fsb-wrapper */
const { normalizeCartAddress } = __fsbNs; /* fsb-wrapper */
function getBlocksStoreAddress() {

    if (
        !window.wp
        ||
        !wp.data
        ||
        !wp.data.select
    ) {
        return null;
    } // END if

    const candidates = [];

    try {

        const checkoutStore =
            wp.data.select('wc/store/checkout');

        if (checkoutStore) {

            [
                'getShippingAddress',
                'getBillingAddress'
            ].forEach(function(method){

                if (
                    typeof checkoutStore[method]
                    === 'function'
                ) {
                    candidates.push(
                        checkoutStore[method]()
                    );
                } // END if
            });
        } // END if
    } catch(e) {}

    try {

        const cartStore =
            wp.data.select('wc/store/cart');

        if (cartStore) {

            if (
                typeof cartStore.getCartData
                === 'function'
            ) {

                const cartData =
                    cartStore.getCartData();

                candidates.push(
                    cartData?.shippingAddress,
                    cartData?.billingAddress
                );
            } // END if

            if (
                typeof cartStore.getCustomerData
                === 'function'
            ) {

                const customerData =
                    cartStore.getCustomerData();

                candidates.push(
                    customerData?.shippingAddress,
                    customerData?.billingAddress
                );
            } // END if
        } // END if
    } catch(e) {}

    for (const candidate of candidates) {

        if (
            !candidate
            ||
            (
                !candidate.country
                &&
                !candidate.postcode
                &&
                !candidate.city
            )
        ) {
            continue;
        } // END if

        const address =
            normalizeCartAddress(candidate);

        if (
            address.country
            ||
            address.postcode
            ||
            address.city
        ) {
            return address;
        } // END if
    } // END for

    return null;
} // END function getBlocksStoreAddress()

function normalizeCheckoutCountry(value) {

    const country =
        String(value || '').trim();

    const normalized =
        country.toLowerCase();

    const countryMap = {
        nederland: 'NL',
        netherlands: 'NL',
        belgie: 'BE',
        'belgië': 'BE',
        belgium: 'BE',
        belgique: 'BE',
        deutschland: 'DE',
        duitsland: 'DE',
        germany: 'DE',
        frankrijk: 'FR',
        france: 'FR'
    };

    return countryMap[normalized]
        || country;
} // END function normalizeCheckoutCountry()

function getCheckoutFieldValue(selectors) {

    const roots = [
        document.querySelector('.wc-block-checkout'),
        document.querySelector('.wp-block-woocommerce-checkout'),
        document.querySelector('form.woocommerce-checkout'),
        document.body
    ].filter(Boolean);

    for (const root of roots) {

        for (const selector of selectors) {

            const field =
                root.querySelector(selector);

            if (!field) {
                continue;
            } // END if

            const value =
                field.value
                || field.getAttribute('value')
                || field.selectedOptions?.[0]?.value
                || field.selectedOptions?.[0]?.textContent
                || '';

            if (String(value || '').trim()) {
                return String(value).trim();
            } // END if
        } // END for
    } // END for

    return '';
} // END function getCheckoutFieldValue()

function getCheckoutDomAddress() {

    const country =
        normalizeCheckoutCountry(
            getCheckoutFieldValue([
                '#shipping-country',
                '#billing-country',
                '#shipping_country',
                '#billing_country',
                '#calc_shipping_country',
                '[name="shipping-country"]',
                '[name="billing-country"]',
                '[name="shipping_country"]',
                '[name="billing_country"]',
                '[name="country"]',
                '[autocomplete="shipping country"]',
                '[autocomplete="billing country"]'
            ])
        );

    const postcode =
        getCheckoutFieldValue([
            '#shipping-postcode',
            '#billing-postcode',
            '#shipping_postcode',
            '#billing_postcode',
            '#calc_shipping_postcode',
            '[name="shipping-postcode"]',
            '[name="billing-postcode"]',
            '[name="shipping_postcode"]',
            '[name="billing_postcode"]',
            '[name="postcode"]',
            '[autocomplete="shipping postal-code"]',
            '[autocomplete="billing postal-code"]'
        ]);

    const city =
        getCheckoutFieldValue([
            '#shipping-city',
            '#billing-city',
            '#shipping_city',
            '#billing_city',
            '#calc_shipping_city',
            '[name="shipping-city"]',
            '[name="billing-city"]',
            '[name="shipping_city"]',
            '[name="billing_city"]',
            '[name="city"]',
            '[autocomplete="shipping address-level2"]',
            '[autocomplete="billing address-level2"]'
        ]);

    const address =
        normalizeCartAddress({
            country,
            postcode,
            city
        });

    if (
        country
        ||
        postcode
        ||
        city
    ) {
        return address;
    } // END if

    return null;
} // END function getCheckoutDomAddress()

Object.assign(window.free_shipment_progressbar_bar = window.free_shipment_progressbar_bar || {}, { getBlocksStoreAddress, normalizeCheckoutCountry, getCheckoutFieldValue, getCheckoutDomAddress }); /* fsb-wrapper */
})(); /* fsb-wrapper */
