/* Free Shipping and Progressbar PRO - frontend part 2/6: Per-visitor cart address in sessionStorage. Load order matters; see ARCHITECTURE.md. */ /* fsb-wrapper */
(function(){ /* fsb-wrapper */
function normalizeCartAddress(address) {

    address =
        address || {};

    return {
        country: String(address.country || 'NL').trim() || 'NL',
        postcode: String(address.postcode || '').trim(),
        city: String(address.city || '').trim()
    };
} // END function normalizeCartAddress()

function getCartAddressStorageKey() {

    return fsb_ajax.is_logged_in
        ? 'free_shipment_progressbar_account_address'
        : 'free_shipment_progressbar_checkout_address';
} // END function getCartAddressStorageKey()

function cleanupLegacyStoredAddress() {

    try {
        window.localStorage
            ?.removeItem('free_shipment_progressbar_cart_address');
    } catch(e) {}
} // END function cleanupLegacyStoredAddress()

function getStoredCartAddress() {

    try {

        cleanupLegacyStoredAddress();

        const raw =
            window.localStorage
                ?.getItem(
                    getCartAddressStorageKey()
                );

        if (!raw) {
            return null;
        } // END if

        const address =
            normalizeCartAddress(
                JSON.parse(raw)
            );

        if (
            !address.postcode
            &&
            !address.city
        ) {
            return null;
        } // END if

        return address;

    } catch(e) {
        return null;
    } // END try
} // END function getStoredCartAddress()

function storeCartAddress(address) {

    address =
        normalizeCartAddress(address);

    if (
        !address.postcode
        &&
        !address.city
    ) {
        return;
    } // END if

    try {

        window.localStorage
            ?.setItem(
                getCartAddressStorageKey(),
                JSON.stringify(address)
            );

    } catch(e) {}
} // END function storeCartAddress()

Object.assign(window.free_shipment_progressbar_bar = window.free_shipment_progressbar_bar || {}, { normalizeCartAddress, getCartAddressStorageKey, cleanupLegacyStoredAddress, getStoredCartAddress, storeCartAddress }); /* fsb-wrapper */
})(); /* fsb-wrapper */
