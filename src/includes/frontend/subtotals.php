<?php
add_action('wp_footer', function () {

    $free_shipment_progressbar_footer_totals = function_exists('free_shipment_progressbar_get_shipping_eligible_cart_totals')
        && function_exists('WC')
        && WC()->cart
        ? free_shipment_progressbar_get_shipping_eligible_cart_totals()
        : [];
?>
<script>

window.free_shipment_progressbarExcludedGiftcardTotal =
    Number(
        window.free_shipment_progressbarExcludedGiftcardTotal
        || <?php echo wp_json_encode((float) ($free_shipment_progressbar_footer_totals['excluded_giftcard_total'] ?? 0)); ?>
    );

const DEBUG = false;
	
(function(){

function getBlocksCartData(){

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

async function waitForBlocksStore(){

    return new Promise(resolve => {

        let tries = 0;

        const timer = setInterval(function(){

            tries++;

            if (getBlocksCartData()) {

                clearInterval(timer);

                resolve(true);

                return;
            } // END function waitForBlocksStore()

            if (tries > 50) {

                clearInterval(timer);

                resolve(false);
            } // END if

        }, 300);
    });
} // END function waitForBlocksStore()

function freeShipmentProgressbarGetExcludedGiftcardTotal(){

    const progressData =
        window.free_shipment_progressbarLastProgressData || {};

    const total =
        Number(
            window.free_shipment_progressbarExcludedGiftcardTotal
            ?? progressData.excluded_giftcard_total
            ?? 0
        );

    return Number.isFinite(total) ? total : 0;
} // END function freeShipmentProgressbarGetExcludedGiftcardTotal()

function freeShipmentProgressbarParseMoney(text){

    if (!text) {
        return null;
    } // END if

    const normalized =
        String(text)
            .replace(/\s/g, '')
            .replace(/[^\d,.-]/g, '')
            .replace(/\./g, '')
            .replace(',', '.');

    if (
        normalized === ''
        ||
        normalized === '-'
    ) {
        return null;
    } // END if

    const value =
        Number(normalized);

    return Number.isFinite(value) ? value : null;
} // END function freeShipmentProgressbarParseMoney()

function freeShipmentProgressbarFormatMoney(value){

    return '€ '
        + Number(value || 0).toLocaleString(
            'nl-NL',
            {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            }
        );
} // END function freeShipmentProgressbarFormatMoney()

function freeShipmentProgressbarSetSmallestMoneyValue(root, label, value){

    const labelText =
        String(label).toLowerCase();

    const walker =
        document.createTreeWalker(
            root,
            NodeFilter.SHOW_TEXT,
            {
                acceptNode: function(node){

                    return node.nodeValue.trim()
                        ? NodeFilter.FILTER_ACCEPT
                        : NodeFilter.FILTER_REJECT;
                }
            }
        );

    const textNodes = [];
    let currentNode;

    while (
        currentNode = walker.nextNode()
    ) {
        textNodes.push(currentNode);
    } // END while

    const labelIndex =
        textNodes.findIndex(function(node){

            return node.nodeValue
                .toLowerCase()
                .includes(labelText);
        });

    if (labelIndex === -1) {
        return;
    } // END if

    for (
        let index = labelIndex + 1;
        index < textNodes.length;
        index++
    ) {
        if (
            textNodes[index].nodeValue.includes('€')
        ) {
            textNodes[index].nodeValue =
                freeShipmentProgressbarFormatMoney(value);

            return;
        } // END if
    } // END for

    const candidateRows =
        Array
            .from(root.querySelectorAll('*'))
            .filter(function(element){

                return (element.textContent || '')
                    .toLowerCase()
                    .includes(labelText);
            })
            .sort(function(a, b){

                return a.textContent.length - b.textContent.length;
            });

    if (!candidateRows.length) {
        return;
    } // END if

    const moneyElement =
        Array
            .from(candidateRows[0].querySelectorAll('*'))
            .reverse()
            .find(function(element){

                return (
                    element.children.length === 0
                    &&
                    (element.textContent || '').includes('€')
                );
            });

    if (moneyElement) {
        moneyElement.textContent =
            freeShipmentProgressbarFormatMoney(value);
    } // END if
} // END function freeShipmentProgressbarSetSmallestMoneyValue()

function freeShipmentProgressbarCorrectVatSpecificationDisplay(){

    const giftcardTotal =
        freeShipmentProgressbarGetExcludedGiftcardTotal();

    if (giftcardTotal <= 0) {
        return;
    } // END if

    const tables =
        Array.from(document.querySelectorAll('table'));

    tables.forEach(function(table){

        const tableText =
            table.textContent || '';

        if (
            !tableText.includes('Tarief')
            ||
            !tableText.includes('Goederen')
            ||
            !tableText.includes('Verzending')
            ||
            !tableText.toLowerCase().includes('btw')
        ) {
            return;
        } // END if

        const zeroRow =
            Array
                .from(table.querySelectorAll('tr'))
                .find(function(row){

                    const firstCell =
                        row.children[0];

                    return (
                        firstCell
                        &&
                        (firstCell.textContent || '').trim() === '0%'
                    );
                });

        if (
            !zeroRow
            ||
            zeroRow.children.length < 4
        ) {
            return;
        } // END if

        const goodsCell =
            zeroRow.children[1];

        const shippingCell =
            zeroRow.children[2];

        const taxCell =
            zeroRow.children[3];

        const displayedGoods =
            freeShipmentProgressbarParseMoney(goodsCell.textContent);

        const displayedShipping =
            freeShipmentProgressbarParseMoney(shippingCell.textContent);

        if (
            displayedGoods === null
            ||
            displayedShipping === null
        ) {
            return;
        } // END if

        const delta =
            displayedGoods - giftcardTotal;

        if (Math.abs(delta) > 0.05) {
            return;
        } // END if

        const correctedShipping =
            displayedShipping + delta;

        goodsCell.textContent =
            freeShipmentProgressbarFormatMoney(giftcardTotal);

        shippingCell.textContent =
            freeShipmentProgressbarFormatMoney(correctedShipping);

        taxCell.textContent =
            freeShipmentProgressbarFormatMoney(0);

        const detailsRoot =
            table.closest(
                '.wc-block-components-totals-wrapper, .wc-block-components-sidebar, .cart_totals, .woocommerce-cart-form, .woocommerce'
            )
            || document.body;

        const zeroDetailsRoot =
            Array
                .from(
                    detailsRoot.querySelectorAll('div, section, article, details, li')
                )
                .filter(function(element){

                    const text =
                        element.textContent || '';

                    return (
                        text.includes('0%')
                        &&
                        text.includes('Goederen excl. btw')
                        &&
                        text.includes('Verzendkosten excl. btw')
                    );
                })
                .sort(function(a, b){

                    return a.textContent.length - b.textContent.length;
                })[0];

        if (!zeroDetailsRoot) {
            return;
        } // END if

        freeShipmentProgressbarSetSmallestMoneyValue(
            zeroDetailsRoot,
            'Goederen excl. btw',
            giftcardTotal
        );

        freeShipmentProgressbarSetSmallestMoneyValue(
            zeroDetailsRoot,
            'Verzendkosten excl. btw',
            correctedShipping
        );

        freeShipmentProgressbarSetSmallestMoneyValue(
            zeroDetailsRoot,
            'BTW op goederen',
            0
        );

        freeShipmentProgressbarSetSmallestMoneyValue(
            zeroDetailsRoot,
            'BTW verzendkosten',
            0
        );

        freeShipmentProgressbarSetSmallestMoneyValue(
            zeroDetailsRoot,
            'incl. btw',
            giftcardTotal + correctedShipping
        );
    });
} // END function freeShipmentProgressbarCorrectVatSpecificationDisplay()

async function injectSubtotalRow(){

    freeShipmentProgressbarCorrectVatSpecificationDisplay();

    const hasStore =
        await waitForBlocksStore();

    if (!hasStore) {
        freeShipmentProgressbarCorrectVatSpecificationDisplay();
        return;
    } // END if (!hasStore)

    const totalsWrapper =
        document.querySelector(
            '.wc-block-components-totals-wrapper'
        );

    if (!totalsWrapper) {
        return;
    } // END if (!totalsWrapper)

    const totalsRoot =
        totalsWrapper.closest(
            '.wc-block-cart__totals, .wc-block-components-sidebar, .wp-block-woocommerce-cart-order-summary-block, .wc-block-cart'
        )
        || totalsWrapper.parentElement
        || totalsWrapper;

    const customSubtotalRows =
        totalsRoot.querySelectorAll(
            '.free-shipment-progressbar-subtotal-row'
        );

    customSubtotalRows.forEach(function(row, index){

        if (index > 0) {
            row.remove();
        } // END if
    });

    /*
     * Native subtotal aanwezig?
     */

    const nativeSubtotal =
        Array
            .from(
                totalsRoot.querySelectorAll(
                    '.wc-block-components-totals-item'
                )
            )
            .find(function(row){

                if (
                    row.classList.contains(
                        'free-shipment-progressbar-subtotal-row'
                    )
                ) {
                    return false;
                } // END if

                const label =
                    row.querySelector(
                        '.wc-block-components-totals-item__label'
                    );

                return (
                    label
                    &&
                    label.textContent
                    &&
                    label.textContent
                        .trim()
                        .toLowerCase() === 'subtotaal'
                );
            })
        ||
        totalsRoot.querySelector(
            '.wc-block-components-totals-item--subtotal'
        );

    /*
     * Custom subtotal aanwezig?
     */

    const customSubtotal =
        totalsRoot.querySelector(
            '.free-shipment-progressbar-subtotal-row'
        );

    /*
     * Shipping row
     */

let hasFreeShipping = false;

try {

    const cart =
        getBlocksCartData();

    const rates =
        cart?.shippingRates?.[0]
        ?.shipping_rates
        || [];

    hasFreeShipping =
        rates.some(function(rate){

            const price =
                parseInt(
                    rate?.price || 0,
                    10
                );

            return (
    rate?.price === '0'
    ||
    rate?.price === 0
);

        });

} catch(e) {

    if (DEBUG) {

        console.error(
            'FREE SHIPPING DETECTION ERROR',
            e
        );

    } // END if (DEBUG)

} // END try/catch
	
	
    /*
     * GEEN gratis verzending
     */

    if (!hasFreeShipping) {

        /*
         * Cleanup custom subtotal
         */

        customSubtotalRows.forEach(function(row){

            row.remove();

        });

        return;

    } // END if (!hasFreeShipping)

    /*
     * Native subtotal bestaat al
     */

    if (nativeSubtotal) {

        /*
         * Cleanup custom subtotal
         */

        customSubtotalRows.forEach(function(row){

            row.remove();

        });

        return;

    } // END if (nativeSubtotal)


    /*
     * Cart data
     */

    let cart;

    try {

        cart =
            getBlocksCartData();

    } catch(e) {

        if (DEBUG) {

            console.error(
                'SUBTOTAL ERROR',
                e
            );

        } // END if (DEBUG)

        return;

    } // END try/catch

    if (
        !cart
        ||
        !cart.totals
    ) {
        return;
    } // END if (!cart || !cart.totals)

    /*
     * Subtotal incl. BTW
     */

    const subtotalExclRaw =
        parseInt(
            cart.totals.total_items || 0,
            10
        );

    const subtotalTaxRaw =
        parseInt(
            cart.totals.total_items_tax || 0,
            10
        );

    const subtotalInclRaw =
        subtotalExclRaw
        +
        subtotalTaxRaw;

    /*
     * Currency
     */

    const currency =
        cart.totals.currency_symbol || '€';

    const formattedSubtotal =
        currency
        + ' '
        + (
            subtotalInclRaw / 100
        ).toLocaleString(
            'nl-NL',
            {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            } // END if
        );

	/*
 * Custom subtotal bestaat al?
 * Dan updaten
 */

if (customSubtotal) {

    const value =
        customSubtotal.querySelector(
            '.wc-block-components-totals-item__value'
        );

    if (value) {

        value.innerHTML =
            formattedSubtotal;

    } // END if (value)

    return;

} // END if (customSubtotal)
	
    /*
     * Row
     */

    const row =
        document.createElement('div');

    row.className =
        'wc-block-components-totals-item free-shipment-progressbar-subtotal-row';

    row.style.marginBottom =
        '20px';

    row.innerHTML = `

        <div class="wc-block-components-totals-item__label">
            Subtotaal
        </div>

        <div class="wc-block-components-totals-item__value">
            ${formattedSubtotal}
        </div>
    `;

    /*
     * Shipping row opnieuw ophalen
     */

    const latestShippingRow =
        totalsWrapper.querySelector(
            '.wc-block-components-totals-shipping'
        );

    if (latestShippingRow) {

        latestShippingRow.before(
            row
        );

    } else {

        totalsWrapper.prepend(
            row
        );

    } // END if (latestShippingRow)

} // END async function injectSubtotalRow()

/*
 * Init + observer
 */

window.addEventListener(
    'load',
    function(){

        /*
         * Eerste injectie
         */

        setTimeout(function(){

            freeShipmentProgressbarCorrectVatSpecificationDisplay();

            injectSubtotalRow();

        }, 1500);

        /*
         * Body observer
         * Woo Blocks rendert async
         */

        const bodyObserver =
            new MutationObserver(function(){

                clearTimeout(
                    window.free_shipment_progressbarSubtotalTimer
                );

                window.free_shipment_progressbarSubtotalTimer =
                    setTimeout(function(){

                        freeShipmentProgressbarCorrectVatSpecificationDisplay();

                        injectSubtotalRow();

                    }, 300);

            }); /* END MutationObserver */

        bodyObserver.observe(
            document.body,
            {
                childList: true,
                subtree: true
            } // END else
        );

        document.addEventListener(
            'free_shipment_progressbar_progress_data',
            function(){

                setTimeout(function(){

                    freeShipmentProgressbarCorrectVatSpecificationDisplay();

                }, 50);
            }
        );

    } /* END function */
); /* END window.addEventListener() */

})();
</script>
<?php
}, 999999);
