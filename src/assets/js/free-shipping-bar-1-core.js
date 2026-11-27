/* Free Shipping and Progressbar PRO - frontend part 1/6: Debug flag, logging and small DOM/HTML helpers. Load order matters; see ARCHITECTURE.md. */ /* fsb-wrapper */

(function(){

const DEBUG = !!(window.fsb_ajax && window.fsb_ajax.debug);

function debugLog(...args) {

    if (DEBUG) {

        console.log(...args);

    } /* END if (DEBUG) */

} /* END function debugLog() */

function hideBar() {

    const existingBar =
        document.getElementById(
            'free-shipping-bar'
        );

    if (existingBar) {

        existingBar.remove();
    } // END if

    document.documentElement.style.setProperty(
        '--fsb-height',
        '0px'
    );
} // END function hideBar()

function escapeHtml(value) {

    return String(value || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
} // END function escapeHtml()

function safeImage(value) {

    const url = String(value || '');

    if (
        url.startsWith('http://')
        ||
        url.startsWith('https://')
        ||
        url.startsWith('/')
    ) {
        return url;
    } // END if

    return '';
} // END function safeImage()

Object.assign(window.free_shipment_progressbar_bar = window.free_shipment_progressbar_bar || {}, { DEBUG, debugLog, hideBar, escapeHtml, safeImage }); /* fsb-wrapper */
})(); /* fsb-wrapper */
