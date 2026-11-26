<?php

/*
 * FREE SHIPPING BAR
 * FREE SHIPPING AND PROGRESSBAR
 * VERSIE: ZONDAG 10 MEI 2026
 * CSS AANGEPAST 11 MEI 2026
 * v
 * Versie 1.0.3:
 *  - LOCATIEBUG
 * 
 * =========================================================
 * VERSIE 1.0.4
 * =========================================================
 * 
 *  - Prijs alleen hoger dan 0,01
 *  - Aantal producten in de slider is nu 15
 *  - Met pijltjes.
 *  - CSS issues op mobiel.
 * 
 * =========================================================
 * VERSIE 1.0.5
 * =========================================================
 * 
 *  - Met smart upsell rules 
 *  - BUG opgelost: in de winkelwagen producten toevoegen 
 *        geen update van de winkelwagen is opgelost.
 * 
 * =========================================================
 * VERSIE 1.0.6
 * =========================================================
 *
 * - Sydney cart counter volledig gestabiliseerd
 * - WooCommerce Blocks sync verbeterd
 * - MutationObserver verbeterd
 * - Counter badge HTML veilig gemaakt
 * - Debug logging opgeschoond
 * - END comments toegevoegd
 * - Onderhoudbaarheid sterk verbeterd
 */

/* =========================================================
 * AJAX URL
========================================================= */

add_action('wp_footer', function () {
?>
<script>
var fsb_ajax = {

    url: '<?php echo admin_url('admin-ajax.php'); ?>',

    debug: <?php echo get_option('free_shipment_progressbar_debug', 'no') === 'yes' ? 'true' : 'false'; ?>,

    carousel_interval:
        <?php echo (int) free_shipment_progressbar_get_carousel_interval_seconds(); ?>,

    progress_nonce:
        '<?php echo esc_js(wp_create_nonce('free_shipment_progressbar_progress')); ?>',

    cart_nonce:
        '<?php echo esc_js(wp_create_nonce('free_shipment_progressbar_cart')); ?>',

    is_logged_in:
        <?php echo is_user_logged_in() ? 'true' : 'false'; ?>,

    use_customer_address:
        <?php echo (
            is_user_logged_in()
            && function_exists('is_account_page')
            && is_account_page()
        ) ? 'true' : 'false'; ?>,
	
    fragments_url:
    '<?php echo WC_AJAX::get_endpoint( "get_refreshed_fragments" ); ?>',

    i18n: {

        add_to_cart:
            '<?php echo esc_js(
                __('+ Add', 'free_shipment_progressbar')
            ); ?>',

        added:
            '<?php echo esc_js(
                __('✓ Added', 'free_shipment_progressbar')
            ); ?>'
    }
};
</script>
<?php
}, 5);

