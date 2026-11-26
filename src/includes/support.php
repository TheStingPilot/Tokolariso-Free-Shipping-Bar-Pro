<?php
add_action(
    'wp_enqueue_scripts',
    'free_shipment_progressbar_add_missing_blocks_dependencies',
    100
);

function free_shipment_progressbar_add_missing_blocks_dependencies(){

    /*
     * Mollie/Inpsyde gebruikt in sommige versies wc.wcBlocksData zonder
     * wc-blocks-data-store te declareren. WooCommerce 10 meldt dit als
     * console warning. We corrigeren alleen de bekende handle en alleen
     * wanneer WooCommerce Blocks de dependency beschikbaar heeft gemaakt.
     */

    if(
        !wp_script_is('wc-blocks-data-store', 'registered')
    ){
        return;
    } // END if

    global $wp_scripts;

    if(
        !($wp_scripts instanceof WP_Scripts)
    ){
        return;
    } // END if

    $handles = [
        'inpsyde-blocks',
    ];

    foreach(
        $handles as $handle
    ){

        if(
            empty($wp_scripts->registered[$handle])
        ){
            continue;
        } // END if

        if(
            in_array(
                'wc-blocks-data-store',
                $wp_scripts->registered[$handle]->deps,
                true
            )
        ){
            continue;
        } // END if

        $wp_scripts->registered[$handle]->deps[] =
            'wc-blocks-data-store';

    } // END foreach
} // END function free_shipment_progressbar_add_missing_blocks_dependencies()

if(
    !function_exists('str_contains')
){
    function str_contains(
        $haystack,
        $needle
    ){
        return $needle === ''
            || strpos($haystack, $needle) !== false;
    } // END function str_contains()
} // END if

function free_shipment_progressbar_debug_log(
    $message,
    $context = null
){

    if(
        get_option('free_shipment_progressbar_debug', 'no') !== 'yes'
    ){
        return;
    } // END if

    if(
        $context !== null
    ){
        $message .= ' ' . print_r($context, true);
    } // END if

    error_log($message);
} // END function free_shipment_progressbar_debug_log()

function free_shipment_progressbar_format_text(
    $template,
    $replacements = []
){

    $formatted =
        (string) $template;

    foreach(
        $replacements as $key => $value
    ){
        $formatted =
            str_replace(
                '{' . $key . '}',
                (string) $value,
                $formatted
            );
    } // END foreach

    return $formatted;
} // END function free_shipment_progressbar_format_text()

function free_shipment_progressbar_safe_sprintf(
    $template,
    ...$values
){

    $formatted =
        (string) $template;

    foreach(
        $values as $index => $value
    ){
        $formatted =
            str_replace(
                '%' . ($index + 1) . '$s',
                (string) $value,
                $formatted
            );
    } // END foreach

    foreach(
        $values as $value
    ){
        $position =
            strpos(
                $formatted,
                '%s'
            );

        if(
            $position === false
        ){
            continue;
        } // END if

        $formatted =
            substr_replace(
                $formatted,
                (string) $value,
                $position,
                2
            );
    } // END foreach

    return $formatted;
} // END function free_shipment_progressbar_safe_sprintf()

