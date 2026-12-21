/* Free Shipping and Progressbar PRO - frontend part 6/6: Bar, upsell carousel, AJAX loading and cart/checkout observers. Load order matters; see ARCHITECTURE.md. */ /* fsb-wrapper */
(function(){ /* fsb-wrapper */
const __fsbNs = window.free_shipment_progressbar_bar || {}; const __fsbFrom = {"DEBUG": "free-shipping-bar-1-core.js", "debugLog": "free-shipping-bar-1-core.js", "escapeHtml": "free-shipping-bar-1-core.js", "getBlocksCartData": "free-shipping-bar-3-cart-state.js", "getBlocksStoreAddress": "free-shipping-bar-4-checkout-address.js", "getCheckoutDomAddress": "free-shipping-bar-4-checkout-address.js", "getStoredCartAddress": "free-shipping-bar-2-address-storage.js", "hideBar": "free-shipping-bar-1-core.js", "isCartVisiblyEmpty": "free-shipping-bar-3-cart-state.js", "normalizeCartAddress": "free-shipping-bar-2-address-storage.js", "safeImage": "free-shipping-bar-1-core.js", "setCartCounterValue": "free-shipping-bar-5-sydney-counter.js", "storeCartAddress": "free-shipping-bar-2-address-storage.js", "syncSydneyCartCounter": "free-shipping-bar-5-sydney-counter.js"}; const __fsbMissing = Object.keys(__fsbFrom).filter(function (name) { return !(name in __fsbNs); }); if (__fsbMissing.length) { console.error('[Free Shipping Bar] free-shipping-bar-6-bar.js did not start. Missing helpers: ' + __fsbMissing.map(function (name) { return name + ' (expected from ' + __fsbFrom[name] + ')'; }).join(', ') + '. The plugin scripts must load in order: 1-core, 2-address-storage, 3-cart-state, 4-checkout-address, 5-sydney-counter, 6-bar. Check optimisation plugins (combine/defer/async/exclude) and caches.'); return; } /* fsb-wrapper */
const { DEBUG, debugLog, escapeHtml, getBlocksCartData, getBlocksStoreAddress, getCheckoutDomAddress, getStoredCartAddress, hideBar, isCartVisiblyEmpty, normalizeCartAddress, safeImage, setCartCounterValue, storeCartAddress, syncSydneyCartCounter } = __fsbNs; delete window.free_shipment_progressbar_bar; /* fsb-wrapper */
function initBar() {

    if (typeof fsb_ajax === 'undefined') {
        return;
    } // END if

    let loading = false;
    let updateTimer = null;
    let lastLoadedSignature = null;
    let storeSubscribed = false;

    const isCartPage =
        document.body.classList.contains(
            'woocommerce-cart'
        );

    function whenCartStoreReady(callback) {

        let tries = 0;

        const timer =
            setInterval(function(){

                tries++;

                let hasStore = false;

                try {

                    hasStore = !!(
                        window.wp
                        &&
                        wp.data
                        &&
                        wp.data.select
                        &&
                        wp.data.select('wc/store/cart')
                    );

                } catch(e) {}

                if (hasStore) {

                    clearInterval(timer);
                    callback();
                    return;
                } // END if

                if (tries >= 50) {
                    clearInterval(timer);
                } // END if
            }, 200);
    } // END function whenCartStoreReady()

    function isMobileProgressText() {

        return window.matchMedia(
            '(max-width: 640px)'
        ).matches;
    } // END function isMobileProgressText()

    function fitProgressMessage(messageElement) {

        if (
            !messageElement
            ||
            messageElement.style.display === 'none'
        ) {
            return;
        } // END if

        messageElement.style.fontSize = '';

        let currentSize =
            parseFloat(
                window.getComputedStyle(messageElement).fontSize
            ) || 16;

        while (
            messageElement.scrollWidth > messageElement.clientWidth
            &&
            currentSize > 10
        ) {
            currentSize -= 0.5;
            messageElement.style.fontSize =
                currentSize + 'px';
        } // END while
    } // END function fitProgressMessage()

    function showBar(message, percent, upsells = [], showProgress = true, mobileMessage = '') {

        let bar =
            document.getElementById(
                'free-shipping-bar'
            );

        /*
         * Nog niet aanwezig?
         */

        if (!bar) {

            bar =
                document.createElement(
                    'div'
                );

            bar.id =
                'free-shipping-bar';

bar.innerHTML = `

    <div class="msg"></div>

    <div class="progress">
        <div class="bar"></div>
    </div>

    <div class="upsells-wrapper">

        <button
            class="upsells-arrow prev"
            type="button"
            aria-label="${(window.free_shipment_progressbar_bar_labels || {}).previous || 'Previous'}"
        >
            ‹
        </button>

        <div class="upsells"></div>

        <button
            class="upsells-arrow next"
            type="button"
            aria-label="${(window.free_shipment_progressbar_bar_labels || {}).next || 'Next'}"
        >
            ›
        </button>

    </div>
`;

            /*
             * Voor header plaatsen
             */

            const header =
                document.querySelector(
                    '#masthead'
                );

            if (header) {

                header.before(bar);

            } else {

                document.body.prepend(bar);
            } // END else
        } // END if

function updateBarHeight() {

	/* Bewust 2x dezelfde functie om zeker te weten dat
	 *  - de DOM volledig gerenderd is
     *  - de upsells daadwerkelijk zichtbaar zijn
     *  - CSS/layout/herflow klaar is
     * Daarna pas de hoogte wordt gemeten
     */
	
    function measureHeight() {

            const height =
                Math.ceil(
                    bar.getBoundingClientRect().height
                );

            document.documentElement.style.setProperty(
                '--fsb-height',
                height + 'px'
            );

    } // END function measureHeight()

    requestAnimationFrame(function(){

        requestAnimationFrame(function(){

            measureHeight();

            setTimeout(
                measureHeight,
                120
            );

        }); // END requestAnimationFrame()

    }); // END requestAnimationFrame()

} // END function updateBarHeight()

updateBarHeight();

        /*
         * Text
         */

        const msg =
            bar.querySelector('.msg');

        msg.textContent =
            (
                isMobileProgressText()
                &&
                mobileMessage
            )
                ? mobileMessage
                : (message || 'Berekenen');

        msg.style.display =
            showProgress ? '' : 'none';

        requestAnimationFrame(function(){

            fitProgressMessage(msg);
            updateBarHeight();

        }); // END requestAnimationFrame()

        /*
         * Progress
         */

        const progress =
            bar.querySelector('.bar');

        const progressWrapper =
            bar.querySelector('.progress');

        progressWrapper.style.display =
            showProgress ? '' : 'none';
		
		const upsellWrapper =
            bar.querySelector('.upsells');

        percent =
            parseInt(percent || 0);

        progress.style.width =
            percent + '%';
		
		upsellWrapper.innerHTML = '';
		
		let currentIndex = 0;

if (
    Array.isArray(upsells)
    && upsells.length
) {

    upsells.forEach(product => {

        const productName =
            escapeHtml(product.name);

        const productPrice =
            escapeHtml(product.price);

        const productImage =
            escapeHtml(safeImage(product.image));

        const productId =
            parseInt(product.id || 0, 10);

        if (!productId) {
            return;
        } // END if

        const html = `

            <div class="upsell">

                <img
                    src="${productImage}"
                    alt="${productName}"
                >

                <div class="upsell-info">

                    <div class="upsell-title">
                        ${productName}
                    </div>

                    <div class="upsell-price">
                        ${productPrice}
                    </div>

                </div>

<button
    class="upsell-btn"
    data-product-id="${productId}"
>
    ${fsb_ajax.i18n.add_to_cart}
</button>
            </div>
        `;

        upsellWrapper.insertAdjacentHTML(
            'beforeend',
            html
        );
    });
} // END if Array.isArray(upsells) && upsells.length
		
		/*
 * Hoogte opnieuw berekenen
 */

updateBarHeight();

        if (percent >= 100) {

            progress.classList.add(
                'complete'
            );

        } else {

            progress.classList.remove(
                'complete'
            );
        } // END else
		
		const prevButton =
    bar.querySelector('.upsells-arrow.prev');

const nextButton =
    bar.querySelector('.upsells-arrow.next');

const carouselInterval =
    Math.max(
        0,
        parseInt(
            fsb_ajax.carousel_interval || 0,
            10
        ) || 0
    );

function updateSlider() {

    const cards =
        bar.querySelectorAll('.upsell');

    cards.forEach((card, index) => {

        if (
            index >= currentIndex
            &&
            index < currentIndex + 3
        ) {

            card.style.display = 'flex';

        } else {

            card.style.display = 'none';
        } // END else
    });

    requestAnimationFrame(function(){

        updateBarHeight();

    }); // END requestAnimationFrame()
} // END function updateSlider()

/*
 * Desktop only
 */

if (
    window.innerWidth > 1024
) {

    updateSlider();

    if (
        window.free_shipment_progressbarFsbCarouselTimer
    ) {
        clearInterval(
            window.free_shipment_progressbarFsbCarouselTimer
        );
    } // END if

    function showPreviousUpsells() {

        currentIndex = Math.max(
            0,
            currentIndex - 1
        );

        updateSlider();
    } // END function showPreviousUpsells()

    function showNextUpsells() {

        const maxIndex =
            Math.max(
                0,
                upsells.length - 3
            );

        if (
            maxIndex <= 0
        ) {
            return;
        } // END if

        currentIndex =
            currentIndex >= maxIndex
                ? 0
                : currentIndex + 1;

        updateSlider();
    } // END function showNextUpsells()

    prevButton.onclick =
        showPreviousUpsells;

    nextButton.onclick =
        showNextUpsells;

    if (
        carouselInterval > 0
        &&
        upsells.length > 3
    ) {
        window.free_shipment_progressbarFsbCarouselTimer =
            setInterval(
                showNextUpsells,
                carouselInterval * 1000
            );
    } // END if

} else {

    prevButton.style.display = 'none';
    nextButton.style.display = 'none';

    /*
     * BELANGRIJK:
     * mobiele cards forceren zichtbaar
     */

    const cards =
        bar.querySelectorAll('.upsell');

    cards.forEach(card => {

        card.style.display = 'flex';
    });
} // END else
		
    } // END function showBar()

function pickupSelected() {

    /*
     * Winkelwagenpagina:
     * geen pickup check nodig
     */

    if (isCartPage) {
        return false;
    } // END if

    /*
     * WooCommerce Blocks tabs
     */

    const deliveryOptions = document.querySelectorAll(
        '.wc-block-components-segmented-control__button'
    );

    for (const option of deliveryOptions) {

        const text =
            option.textContent
            ?.toLowerCase()
            ?.trim() || '';

        const active = (

            option.getAttribute(
                'aria-checked'
            ) === 'true'

            ||

            option.classList.contains(
                'is-active'
            )
        );

        if (
            active
            &&
            (
                text.includes('afhalen')
                || text.includes('pickup')
            )
        ) {

            debugLog(
                'PICKUP TAB ACTIVE'
            );

            return true;
        } // END if
    } // END for

    /*
     * Klassieke radios fallback
     */

    const radios = document.querySelectorAll(
        'input[type="radio"]'
    );

    let shippingValue = '';

    radios.forEach(radio => {

        if (
            radio.value.includes('pickup')
            || radio.value.includes('shipping')
            || radio.value.includes('flat_rate')
            || radio.value.includes('local_pickup')
            || radio.value.includes('wbsng')
        ) {

            if (radio.checked) {

                shippingValue =
                    radio.value;
            } // END if
        } // END if
    });

    if (!shippingValue) {
        return false;
    } // END if

    return (
        shippingValue.includes('pickup')
        || shippingValue.includes('local_pickup')
    );
} // END function pickupSelected()

    function getCartAddress() {

        let country = 'NL';
        let postcode = '';
        let city = '';
        const useCustomerAddress =
            Boolean(fsb_ajax.use_customer_address);
        const canUseStoredAddress =
            !useCustomerAddress;
        let hasFreshCheckoutAddress =
            false;

        /*
         * WooCommerce Blocks
         */

        const blocksAddress =
            getBlocksStoreAddress();

        if (blocksAddress) {

            country =
                blocksAddress.country || country;

            postcode =
                blocksAddress.postcode || postcode;

            city =
                blocksAddress.city || city;

            hasFreshCheckoutAddress =
                true;
        } // END if

        /*
         * Checkout DOM fallback. WooCommerce Blocks uses hyphenated field
         * IDs in some themes, while classic checkout uses underscored IDs.
         */

        if (
            !useCustomerAddress
        ) {

            const domAddress =
                getCheckoutDomAddress();

            if (domAddress) {

                country =
                    domAddress.country || country;

                postcode =
                    domAddress.postcode || postcode;

                city =
                    domAddress.city || city;

                hasFreshCheckoutAddress =
                    true;
            } // END if
        } // END if

        if (
            !postcode
            &&
            !city
            &&
            !hasFreshCheckoutAddress
            &&
            canUseStoredAddress
        ) {

            const storedAddress =
                getStoredCartAddress();

            if (storedAddress) {

                country =
                    storedAddress.country || country;

                postcode =
                    storedAddress.postcode || '';

                city =
                    storedAddress.city || '';
            } // END if
        } // END if

        const address =
            normalizeCartAddress({
                country,
                postcode,
                city
            });

        storeCartAddress(address);

        if (DEBUG) {

            console.log(
                'FREE SHIPPING ADDRESS:',
                address
            );
        } // END if

        return address;
    } // END try

	if (getBlocksCartData()) {

    try {

        const cartData =
            getBlocksCartData();

    } catch(e) {

if (DEBUG) {

    console.error(
        'STORE API DEBUG ERROR',
        e
    );
} // END if
    } // END catch
} // END try
	
    function stableState(value) {
        if (Array.isArray(value)) {
            return value.map(stableState);
        }
        if (value && typeof value === 'object') {
            return Object.keys(value).sort().reduce(function(result, key){
                result[key] = stableState(value[key]);
                return result;
            }, {});
        }
        return value;
    }

    function getProgressState() {
        const cart = getBlocksCartData();
        const address = getCartAddress();
        const root = document.querySelector('.woocommerce-cart-form, .wc-block-cart-items')
            || document.querySelector('.woocommerce-mini-cart');
        const rows = root ? Array.from(root.querySelectorAll(
            '.cart_item, .wc-block-cart-items__row, .woocommerce-mini-cart-item'
        )).map(function(row){
            const quantity = row.querySelector('input.qty, .wc-block-components-quantity-selector__input');
            const remove = row.querySelector('[data-cart_item_key], [data-cart-item-key], .remove');
            const product = row.querySelector('.product-name a, .wc-block-components-product-name, a:not(.remove)');
            return {
                key: remove?.getAttribute('data-cart_item_key')
                    || remove?.getAttribute('data-cart-item-key') || quantity?.name || '',
                product: product?.getAttribute('href') || '',
                quantity: quantity?.value || '',
                text: (row.textContent || '').replace(/\s+/g, ' ').trim()
            };
        }) : [];
        const shipping = Array.from(document.querySelectorAll(
            'input[name^="shipping_method"]:checked, select[name^="shipping_method"], '
            + '.wc-block-components-segmented-control__button[aria-checked="true"], '
            + '.wc-block-components-segmented-control__button.is-active'
        )).map(function(field){
            return field.value || field.getAttribute('data-value') || field.textContent.trim();
        });
        const totals = Array.from(document.querySelectorAll(
            '.cart_totals .shop_table, .woocommerce-checkout-review-order-table, .woocommerce-mini-cart__total'
        )).map(function(node){ return (node.textContent || '').replace(/\s+/g, ' ').trim(); });
        const cookieHash = (document.cookie || '').match(/(?:^|;\s*)woocommerce_cart_hash=([^;]*)/);
        const pickup = pickupSelected();
        const signature = JSON.stringify(stableState({
            address,
            useCustomerAddress: Boolean(fsb_ajax.use_customer_address),
            language: document.documentElement?.lang || '',
            empty: isCartVisiblyEmpty(),
            pickup,
            rows, shipping, totals,
            cartHash: cookieHash ? cookieHash[1] : '',
            items: cart?.items?.map(function(item){
                return {
                    key: item.key, id: item.id, quantity: item.quantity,
                    variation: item.variation, itemData: item.item_data,
                    prices: item.prices, totals: item.totals, extensions: item.extensions
                };
            }) ?? null,
            cartTotals: cart?.totals ?? null,
            coupons: cart?.coupons ?? null,
            shippingAddress: cart?.shippingAddress ?? null,
            billingAddress: cart?.billingAddress ?? null,
            rates: cart?.shippingRates ?? null
        }));
        return { address, pickup, signature };
    }

    /*
     * 2.4.2: WooCommerce sets woocommerce_items_in_cart and woocommerce_cart_hash
     * as soon as the session cart has items and removes both when it is emptied.
     * Without either cookie the endpoint can only answer empty_cart, so the
     * request is skipped and its empty-cart result is applied locally. A cookie
     * appearing later (add to cart) changes the state signature and loads the bar.
     */
    function hasCartCookie() {
        return /(?:^|;\s*)woocommerce_(?:items_in_cart|cart_hash)=[^;]/.test(document.cookie || '');
    }

    // All triggers share one trailing debounce; compare state, not event counts.
    function scheduleBarUpdate(reason, delay = 300) {
        clearTimeout(updateTimer);
        debugLog('[FREE SHIPPING] SCHEDULE', reason);
        updateTimer = setTimeout(function(){
            updateTimer = null;
            const state = getProgressState();
            if (state.pickup) {
                hideBar();
                lastLoadedSignature = null;
                return;
            }
            if (loading || state.signature === lastLoadedSignature) {
                return;
            }
            if (!hasCartCookie()) {
                debugLog('[FREE SHIPPING] SKIP', 'no cart cookie: empty cart');
                setCartCounterValue(0);
                hideBar();
                lastLoadedSignature = state.signature;
                return;
            }
            loadBar(state);
        }, delay);
    }

    function loadBar(state) {

        debugLog(
            '[FREE SHIPPING] LOAD BAR',
            {
                loading
            }
        );

        loading = true;

        /*
         * Pickup?
         */

        if (state.pickup) {

            hideBar();

            loading = false;

            return;
        } // END if

        const address =
            state.address;

        /*
         * AJAX
         */

        const params =
            new URLSearchParams({

                action:
                    'get_free_shipping_progress',

                security:
                    fsb_ajax.progress_nonce || '',

                country:
                    address.country,

                postcode:
                    address.postcode,

                city:
                    address.city,

                use_customer_address:
                    fsb_ajax.use_customer_address ? '1' : '0',

                t: Date.now()
            });

        fetch(
            fsb_ajax.url
            + '?'
            + params.toString(),
            {
                cache: 'no-store'
            }
        )

        

.then(async res => {

    const text = await res.text();

    /*
     * HTTP error?
     */

    if (!res.ok) {

        console.group(
            'FREE SHIPPING AJAX ERROR'
        );

        console.error(
            'HTTP STATUS:',
            res.status
        );

        console.error(
            'RAW RESPONSE:',
            text
        );

        console.groupEnd();

        throw new Error(
            'AJAX HTTP ERROR'
        );
    } // END if

    /*
     * Geen JSON?
     */

    if (
        !text.trim().startsWith('{')
        &&
        !text.trim().startsWith('[')
    ) {

        console.group(
            'FREE SHIPPING INVALID JSON'
        );

        console.error(
            'RAW RESPONSE:',
            text
        );

        console.groupEnd();

        throw new Error(
            'INVALID JSON RESPONSE'
        );
    } // END if

    /*
     * Parse JSON
     */

    try {

        return JSON.parse(text);

    } catch(error) {

        console.group(
            'FREE SHIPPING JSON PARSE ERROR'
        );

        console.error(
            'RAW RESPONSE:',
            text
        );

        console.error(
            'PARSE ERROR:',
            error
        );

        console.groupEnd();

        throw error;
    } // END catch
})

.then(data => {

    // Do not publish a response for a cart/address that has already changed.
    if (getProgressState().signature !== state.signature) {
        return;
    }
    lastLoadedSignature = state.signature;

    window.free_shipment_progressbarLastProgressData =
        data;

    window.free_shipment_progressbarExcludedGiftcardTotal =
        Number(data?.excluded_giftcard_total || 0);

    document.dispatchEvent(
        new CustomEvent(
            'free_shipment_progressbar_progress_data',
            {
                detail: data
            }
        )
    );

    if (
        data
        &&
        data.cart_count !== undefined
        &&
        data.cart_count !== null
        &&
        !Number.isNaN(Number(data.cart_count))
    ) {

        window.free_shipment_progressbarServerCartCount =
            Number(data.cart_count);

        setCartCounterValue(
            window.free_shipment_progressbarServerCartCount
        );
    } // END if

	if (DEBUG) {
    console.group(
        'FREE SHIPPING DEBUG'
    );

    console.log(
        'FULL AJAX RESPONSE:',
        data
    );

    console.log(
        'TOTAL:',
        data.total
    );

    console.log(
        'MINIMUM:',
        data.minimum
    );

    console.log(
        'REMAINING:',
        data.remaining
    );

    console.log(
        'DEBUG SHIPPING DATA:',
        data.debug_shipping_data
    );

    console.log(
        'ADDRESS SOURCE:',
        data.address_source
    );

    console.log(
        'ELIGIBLE CART COUNT:',
        data.eligible_cart_count
    );

    console.log(
        'EXCLUDED GIFTCARD COUNT:',
        data.excluded_giftcard_count
    );

    console.log(
        'EXCLUDED GIFTCARD TOTAL:',
        data.excluded_giftcard_total
    );

    console.groupEnd();
	} // END if

            /*
             * Geen free shipping?
             */

            if (
                !data
                || data.show === false
            ) {

                if (
                    data?.empty_cart
                    ||
                    isCartVisiblyEmpty()
                ) {

                    setCartCounterValue(0);
                } // END if

                hideBar();

                return;
            } // END try

showBar(
    data.message,
    data.percent,
    data.upsells || [],
    data.show_progress !== false,
    data.mobile_message || ''
);
        })

        .catch(error => {

if (DEBUG) {

    console.error(
        '[FREE SHIPPING]',
        error
    );
} // END if

            hideBar();
        })

        .finally(() => {

            loading = false;

            if (updateTimer === null && getProgressState().signature !== state.signature) {
                scheduleBarUpdate('changed-during-request');
            }
        });
    } // END catch

/*
 * INIT
 */

scheduleBarUpdate('initial');
	
	/*
 * FORCE WooCommerce Blocks refresh
 * na page load
 */

whenCartStoreReady(function(){

    setTimeout(function(){

        try {

            wp.data
                .dispatch('wc/store/cart')
                .invalidateResolutionForStore();

            if (DEBUG) {

                console.log(
                    'STORE CACHE INVALIDATED'
                );
            } // END if

        } catch(e) {

            debugLog(
                'STORE INVALIDATE ERROR',
                e
            );
        } // END catch

    }, 1200);
});

/*
 * WooCommerce Blocks store subscribe
 */

whenCartStoreReady(function(){

    if (
        storeSubscribed
        ||
        !wp.data.subscribe
    ) {
        return;
    } // END if

    storeSubscribed = true;

    let previousState = getProgressState().signature;
    scheduleBarUpdate('blocks-ready');

    wp.data.subscribe(function(){

        try {

            const cart =
                getBlocksCartData();

            if (!cart?.totals) {
                return;
            } // END if

            const currentState = getProgressState().signature;
            if (currentState !== previousState) {
                previousState = currentState;
                scheduleBarUpdate('blocks-store');
            }

        } catch(e){}
    });
}); // END whenCartStoreReady
	
/*
 * WooCommerce events
 */

if (window.jQuery) {

    jQuery(document.body).on(

        'updated_cart_totals updated_wc_div wc_fragments_refreshed added_to_cart removed_from_cart updated_checkout',

        function(event){
            scheduleBarUpdate(event.type);
        }
    );
} // END if

/*
 * Sync bij normale cart updates
 */

if (window.jQuery) {

    jQuery(document.body).on(

        'updated_cart_totals removed_from_cart added_to_cart updated_wc_div',

        function(){

            setTimeout(function(){

                syncSydneyCartCounter();

            }, 300);
        } // END if
    );
} // END if

		
/*
 * Shipping switch
 */

document.body.addEventListener(
    'click',
    function(e){

        /*
         * Zoek shipping methode container
         */

        const shippingWrapper =
            e.target.closest(
                '.wc-block-checkout__shipping-method-option'
            );

        if (!shippingWrapper) {
            return;
        } // END if

        debugLog(
            'SHIPPING CLICK DETECTED'
        );

        /*
         * Kleine delay zodat Blocks
         * checked state kan updaten
         */

        scheduleBarUpdate('shipping-switch');
    } // END if
);

	/*
 * ADD TO CART
 */

document.body.addEventListener(
    'click',
    function(e){

        const button =
            e.target.closest('.upsell-btn');

        if (!button) {
            return;
        } // END if

        e.preventDefault();

        const productId =
            button.dataset.productId;

        if (!productId) {
            return;
        } // END if

        button.disabled = true;

        button.innerHTML = '...';

        const formData = new FormData();

        formData.append(
            'action',
            'free_shipment_progressbar_add_upsell_to_cart'
        );

        formData.append(
            'security',
            fsb_ajax.cart_nonce || ''
        );

        formData.append(
            'product_id',
            productId
        );

        fetch(
            fsb_ajax.url,
            {
                method: 'POST',
                body: formData
            } // END if
        )

        .then(async res => {



    const text = await res.text();

    /*
     * HTTP error?
     */

    if (!res.ok) {

        console.group(
            'FREE SHIPPING AJAX ERROR'
        );

        console.error(
            'HTTP STATUS:',
            res.status
        );

        console.error(
            'RAW RESPONSE:',
            text
        );

        console.groupEnd();

        throw new Error(
            'AJAX HTTP ERROR'
        );
    } // END if

    /*
     * Geen JSON?
     */

    if (
        !text.trim().startsWith('{')
        &&
        !text.trim().startsWith('[')
    ) {

        console.group(
            'FREE SHIPPING INVALID JSON'
        );

        console.error(
            'RAW RESPONSE:',
            text
        );

        console.groupEnd();

        throw new Error(
            'INVALID JSON RESPONSE'
        );
    } // END if

    /*
     * Parse JSON
     */

    try {

        return JSON.parse(text);

    } catch(error) {

        console.group(
            'FREE SHIPPING JSON PARSE ERROR'
        );

        console.error(
            'RAW RESPONSE:',
            text
        );

        console.error(
            'PARSE ERROR:',
            error
        );

        console.groupEnd();

        throw error;
    } // END catch
})

        .then(data => {

    if (data.success) {

        button.innerHTML =
            fsb_ajax.i18n.added;

        /*
         * WooCommerce Blocks refresh
         */

        if (
            window.wp
            &&
            wp.data
            &&
            wp.data.dispatch
        ) {

            try {

                wp.data
                    .dispatch('wc/store/cart')
                    .invalidateResolutionForStore();

            } catch(e) {

                console.log(e);
            } // END catch
        } // END try

        /*
         * Classic WooCommerce fallback
         */

/*
 * WooCommerce fragments refresh
 * ZONDER pagina refresh
 */

if (window.jQuery) {

    jQuery.ajax({

        url: fsb_ajax.fragments_url,

        type: 'POST',

        success: function(data) {

            if (
                data
                &&
                data.fragments
            ) {

                Object.keys(data.fragments)
                    .forEach(function(key){

                        jQuery(key).replaceWith(
                            data.fragments[key]
                        );
                    });

                jQuery(document.body)
                    .trigger('wc_fragments_refreshed');
            } // END if
        } // END if
    });
} // END try
		
        /*
         * Free shipping bar refresh
         */

        scheduleBarUpdate('upsell-added', 500);
    } // END if
});
});
		
  /*
 * BLOCKS CART OBSERVER
 * Detecteert plus/min updates
 */

function getCartDomSignature() {

    if (isCartVisiblyEmpty()) {
        return 'empty';
    } // END if

    const cartNode =
        document.querySelector(
            '.wc-block-cart-items'
        );

    if (!cartNode) {
        return '';
    } // END if

    const quantities =
        Array.from(
            cartNode.querySelectorAll(
                '.wc-block-components-quantity-selector__input, input.qty'
            )
        )
        .map(function(input){
            return input.value || '';
        });

    return quantities.join('|');
} // END function getCartDomSignature()

const cartObserver = new MutationObserver(function(){
    syncSydneyCartCounter();
    scheduleBarUpdate('cart-dom', 400);
}); /* END MutationObserver */

function observeBlocksCartNode() {

    const cartNode =
        document.querySelector(
            '.wc-block-cart-items'
        );

    if (DEBUG) {
        console.log(
            'CART NODE:',
            cartNode
        );
    } // END if

    if (!cartNode) {
        return false;
    } // END if

    window.free_shipment_progressbarLastCartDomSignature =
        getCartDomSignature();

    cartObserver.observe(
        cartNode,
        {
            childList: true,
            subtree: true,
            characterData: true
        } // END if
    );

    return true;
} // END function observeBlocksCartNode()

if (!observeBlocksCartNode()) {

    setTimeout(
        observeBlocksCartNode,
        1000
    );

    setTimeout(
        observeBlocksCartNode,
        2500
    );
} // END if
	
	/*
     * Address changes
     */

    [
        'change',
        'input',
        'blur'
    ]

    .forEach(eventType => {

        document.body.addEventListener(
            eventType,
            function(e){

                const target =
                    e.target;

                if (!target) {
                    return;
                } // END if

                const isAddressField = (

                    target.name?.includes('country')
                    || target.name?.includes('postcode')
                    || target.name?.includes('city')
                    || target.name?.includes('state')

                    || target.id?.includes('country')
                    || target.id?.includes('postcode')
                    || target.id?.includes('city')
                    || target.id?.includes('state')
                );

                if (!isAddressField) {
                    return;
                } // END if

                scheduleBarUpdate('address', 1200);
            } // END if
        );
    });

} // END if

if (
    document.readyState === 'complete'
) {

    initBar();

} else {

    window.addEventListener(
        'load',
        initBar
    );
} // END else

})();

