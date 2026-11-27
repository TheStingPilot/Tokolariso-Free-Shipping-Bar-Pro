/* Free Shipping and Progressbar PRO - frontend part 3/6: Cart item counts and WooCommerce Blocks cart data. Load order matters; see ARCHITECTURE.md. */ /* fsb-wrapper */
(function(){ /* fsb-wrapper */
function getVisibleCartItemCount() {

    const cartRoot =
        document.querySelector(
            '.wc-block-cart-items, .woocommerce-cart-form'
        );

    if (!cartRoot) {
        return null;
    } // END if

    const quantityFields =
        cartRoot.querySelectorAll(
            '.wc-block-components-quantity-selector__input, input.qty'
        );

    if (!quantityFields.length) {
        return null;
    } // END if

    let total = 0;

    quantityFields.forEach(function(field){

        const quantity =
            Number(field.value || 0);

        if (!Number.isNaN(quantity)) {
            total += quantity;
        } // END if
    });

    return total;
} // END function getVisibleCartItemCount()

function getCartItemCount(cart) {

    if (isCartVisiblyEmpty()) {
        return 0;
    } // END if

    const visibleCount =
        getVisibleCartItemCount();

    if (
        visibleCount !== null
        &&
        visibleCount > 0
    ) {
        return visibleCount;
    } // END if

    const serverCount =
        Number(window.free_shipment_progressbarServerCartCount);

    if (
        !Number.isNaN(serverCount)
        &&
        serverCount > 0
    ) {
        return serverCount;
    } // END if

    if (Array.isArray(cart?.items)) {

        const itemTotal =
            cart.items.reduce(function(total, item){

            const quantity =
                Number(
                    item?.quantity
                    ?? item?.qty
                    ?? 1
                );

            return total + (
                Number.isNaN(quantity)
                ? 0
                : quantity
            );

        }, 0);

        if (itemTotal > 0) {
            return itemTotal;
        } // END if
    } // END if

    const directCount =
        cart?.itemsCount
        ?? cart?.items_count
        ?? cart?.item_count;

    if (
        directCount !== undefined
        &&
        directCount !== null
        &&
        !Number.isNaN(Number(directCount))
    ) {
        return Number(directCount);
    } // END if

    return 0;
} // END function getCartItemCount()

function isCartVisiblyEmpty() {

    if (
        document.querySelector(
            '.wc-block-cart__empty-cart, .woocommerce-cart .cart-empty, .woocommerce-cart .wc-empty-cart-message'
        )
    ) {
        return true;
    } // END if

    return (
        document.body.classList.contains('woocommerce-cart')
        &&
        document.body.textContent.includes(
            'Your cart is currently empty'
        )
    );
} // END function isCartVisiblyEmpty()

function getBlocksCartData() {

    if (
        !window.wp
        ||
        !wp.data
        ||
        !wp.data.select
    ) {
        return null;
    } // END if

    try {

        const cartStore =
            wp.data.select('wc/store/cart');

        if (
            !cartStore
            ||
            typeof cartStore.getCartData !== 'function'
        ) {
            return null;
        } // END if

        return cartStore.getCartData();

    } catch(e) {
        return null;
    } // END try
} // END function getBlocksCartData()

Object.assign(window.free_shipment_progressbar_bar = window.free_shipment_progressbar_bar || {}, { getVisibleCartItemCount, getCartItemCount, isCartVisiblyEmpty, getBlocksCartData }); /* fsb-wrapper */
})(); /* fsb-wrapper */
