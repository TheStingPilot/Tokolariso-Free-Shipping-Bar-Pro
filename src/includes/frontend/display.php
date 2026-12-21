<?php
add_action('wp_footer', function () {

    if(
        is_admin()
        || is_order_received_page()
    ){
        return;
    } // END if

    /*
     * 2.3.0: the bar CSS and JavaScript that used to be printed inline here are
     * enqueued as files. They are added during wp_footer, so WordPress prints
     * them in the footer (wp_print_footer_scripts), after the inline fsb_ajax
     * configuration (priority 5), as before.
     */
    free_shipment_progressbar_enqueue_bar_assets();
});

/**
 * Bar asset files in load order. Paths are relative to the plugin folder.
 */
function free_shipment_progressbar_get_bar_assets(){

    return [
        'style'   => 'assets/css/free-shipping-bar.css',
        'scripts' => [
            'core'             => 'assets/js/free-shipping-bar-1-core.js',
            'address-storage'  => 'assets/js/free-shipping-bar-2-address-storage.js',
            'cart-state'       => 'assets/js/free-shipping-bar-3-cart-state.js',
            'checkout-address' => 'assets/js/free-shipping-bar-4-checkout-address.js',
            'sydney-counter'   => 'assets/js/free-shipping-bar-5-sydney-counter.js',
            'bar'              => 'assets/js/free-shipping-bar-6-bar.js',
        ],
    ];
} // END function free_shipment_progressbar_get_bar_assets()

function free_shipment_progressbar_bar_asset_version($relative_path){

    $file = FREE_SHIPMENT_PROGRESSBAR_PATH . $relative_path;

    return is_file($file) ? (string) filemtime($file) : null;
} // END function free_shipment_progressbar_bar_asset_version()

function free_shipment_progressbar_enqueue_bar_assets(){

    /*
     * 2.4.2: the 2.4.0 user-agent guard is removed. Full-page caches share one
     * HTML copy between crawlers and browsers, so a crawler could cache a page
     * without the bar for every visitor. Crawlers carry no WooCommerce cart
     * cookies, so the 2.4.2 empty-cart guard in free-shipping-bar-6-bar.js
     * already keeps them from calling the progress endpoint.
     */

    $assets = free_shipment_progressbar_get_bar_assets();

    wp_enqueue_style(
        'free-shipment-progressbar-bar',
        FREE_SHIPMENT_PROGRESSBAR_URL . $assets['style'],
        [],
        free_shipment_progressbar_bar_asset_version($assets['style'])
    );

    $previous = [];

    foreach($assets['scripts'] as $part => $path){

        $handle = 'free-shipment-progressbar-bar-' . $part;

        wp_enqueue_script(
            $handle,
            FREE_SHIPMENT_PROGRESSBAR_URL . $path,
            $previous,
            free_shipment_progressbar_bar_asset_version($path),
            true
        );

        $previous = [$handle];
    } // END foreach

    wp_add_inline_script(
        'free-shipment-progressbar-bar-core',
        'window.free_shipment_progressbar_bar_labels = ' . wp_json_encode([
            'previous' => esc_attr__(
                'Previous',
                'free_shipment_progressbar'
            ),
            'next' => esc_attr__(
                'Next',
                'free_shipment_progressbar'
            ),
        ]) . ';',
        'before'
    );
} // END function free_shipment_progressbar_enqueue_bar_assets()


/* =========================================================
 * AJAX HANDLER
========================================================= */

