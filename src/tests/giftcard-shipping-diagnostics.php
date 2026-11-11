<?php
/**
 * Giftcard shipping diagnostics for Free Shipping and Progressbar PRO.
 *
 * Usage:
 * - Browser: log in as an administrator/shop manager and open this file from the
 *   plugin directory on the test site.
 * - WP-CLI: wp eval-file wp-content/plugins/free-shipping-and-progressbar-pro/tests/giftcard-shipping-diagnostics.php
 *
 * The script is read-only. It reports the current WooCommerce cart, giftcard
 * exclusion decisions, shipping packages, and calculated shipping rates.
 */

$is_cli =
    PHP_SAPI === 'cli';

if(
    !$is_cli
){
    header('Content-Type: application/json; charset=utf-8');
} // END if

$wp_load = null;
$dir = __DIR__;

for(
    $i = 0;
    $i < 8;
    $i++
){
    $candidate =
        $dir . DIRECTORY_SEPARATOR . 'wp-load.php';

    if(
        file_exists($candidate)
    ){
        $wp_load = $candidate;
        break;
    } // END if

    $dir =
        dirname($dir);
} // END for

if(
    !$wp_load
){
    echo json_encode(
        [
            'success' => false,
            'error' => 'wp-load.php not found. Run this script from inside a WordPress installation.',
        ],
        JSON_PRETTY_PRINT
    );
    exit(1);
} // END if

require_once $wp_load;

if(
    !$is_cli
    &&
    (
        !is_user_logged_in()
        ||
        !current_user_can('manage_woocommerce')
    )
){
    status_header(403);
    echo json_encode(
        [
            'success' => false,
            'error' => 'Log in as a user with manage_woocommerce capability.',
        ],
        JSON_PRETTY_PRINT
    );
    exit(1);
} // END if

if(
    !class_exists('WooCommerce')
    ||
    !function_exists('WC')
){
    echo json_encode(
        [
            'success' => false,
            'error' => 'WooCommerce is not available.',
        ],
        JSON_PRETTY_PRINT
    );
    exit(1);
} // END if

if(
    is_null(WC()->cart)
    &&
    function_exists('wc_load_cart')
){
    wc_load_cart();
} // END if

if(
    !WC()->cart
){
    echo json_encode(
        [
            'success' => false,
            'error' => 'WooCommerce cart is not available.',
        ],
        JSON_PRETTY_PRINT
    );
    exit(1);
} // END if

WC()->cart->calculate_totals();

$cart_items = [];

foreach(
    WC()->cart->get_cart() as $cart_item_key => $cart_item
){
    $product =
        $cart_item['data'] ?? null;

    $cart_items[] = [
        'cart_item_key' => $cart_item_key,
        'product_id' => absint($cart_item['product_id'] ?? 0),
        'variation_id' => absint($cart_item['variation_id'] ?? 0),
        'quantity' => absint($cart_item['quantity'] ?? 0),
        'name' => $product ? $product->get_name() : '',
        'type' => $product && method_exists($product, 'get_type') ? $product->get_type() : '',
        'line_subtotal' => (float) ($cart_item['line_subtotal'] ?? 0),
        'line_subtotal_tax' => (float) ($cart_item['line_subtotal_tax'] ?? 0),
        'line_total' => (float) ($cart_item['line_total'] ?? 0),
        'line_tax' => (float) ($cart_item['line_tax'] ?? 0),
        'tokolariso_giftcard_key_present' => array_key_exists('tokolariso_giftcard', $cart_item),
        'excluded_reason' =>
            function_exists('free_shipment_progressbar_get_giftcard_cart_item_excluded_reason')
            ? free_shipment_progressbar_get_giftcard_cart_item_excluded_reason($cart_item)
            : '',
    ];
} // END foreach

$eligible_totals =
    function_exists('free_shipment_progressbar_get_shipping_eligible_cart_totals')
    ? free_shipment_progressbar_get_shipping_eligible_cart_totals()
    : [];

$packages =
    WC()->cart->get_shipping_packages();

$package_summary = [];

foreach(
    $packages as $package_index => $package
){
    $package_summary[$package_index] = [
        'contents_count' => isset($package['contents']) && is_array($package['contents'])
            ? count($package['contents'])
            : null,
        'contents_cost' => $package['contents_cost'] ?? null,
        'destination' => $package['destination'] ?? [],
        'plugin_eligible_total' => $package['free_shipment_progressbar_eligible_total'] ?? null,
        'plugin_excluded_giftcard_total' => $package['free_shipment_progressbar_excluded_giftcard_total'] ?? null,
        'content_keys' => isset($package['contents']) && is_array($package['contents'])
            ? array_keys($package['contents'])
            : [],
    ];
} // END foreach

$calculated_packages =
    WC()->shipping()
    ? WC()->shipping()->calculate_shipping($packages)
    : [];

$rates = [];

foreach(
    $calculated_packages as $package_index => $package
){
    $rates[$package_index] = [];

    foreach(
        ($package['rates'] ?? []) as $rate_id => $rate
    ){
        if(
            !($rate instanceof WC_Shipping_Rate)
        ){
            continue;
        } // END if

        $rates[$package_index][] = [
            'rate_id' => $rate_id,
            'method_id' => $rate->get_method_id(),
            'instance_id' => $rate->get_instance_id(),
            'label' => $rate->get_label(),
            'cost' => (float) $rate->get_cost(),
            'taxes' => array_map('floatval', (array) $rate->get_taxes()),
            'total_including_tax' =>
                (float) $rate->get_cost()
                +
                array_sum(array_map('floatval', (array) $rate->get_taxes())),
            'meta_data' => $rate->get_meta_data(),
        ];
    } // END foreach
} // END foreach

$shipping_data =
    function_exists('free_shipment_progressbar_get_shipping_data')
    ? free_shipment_progressbar_get_shipping_data()
    : [];

$paid_wbsng_rate =
    (
        function_exists('free_shipment_progressbar_get_wbsng_paid_rate_for_total')
        &&
        isset($eligible_totals['eligible_total'])
    )
    ? free_shipment_progressbar_get_wbsng_paid_rate_for_total(
        [],
        (float) $eligible_totals['eligible_total']
    )
    : null;

$paid_wbsng_taxes =
    (
        $paid_wbsng_rate !== null
        &&
        function_exists('free_shipment_progressbar_calculate_restored_shipping_taxes')
    )
    ? free_shipment_progressbar_calculate_restored_shipping_taxes($paid_wbsng_rate)
    : [];

$paid_wbsng_breakdown =
    (
        $paid_wbsng_rate !== null
        &&
        function_exists('free_shipment_progressbar_calculate_restored_shipping_breakdown')
    )
    ? free_shipment_progressbar_calculate_restored_shipping_breakdown($paid_wbsng_rate)
    : [];

$wbsng_charge_candidates = [];

if(
    !empty($shipping_data['debug_methods'])
    &&
    is_array($shipping_data['debug_methods'])
){
    foreach(
        $shipping_data['debug_methods'] as $method
    ){
        if(
            ($method['id'] ?? '') !== 'wbsng'
            ||
            empty($method['config']['methods'])
            ||
            !is_array($method['config']['methods'])
        ){
            continue;
        } // END if

        foreach(
            $method['config']['methods'] as $shipping_method
        ){
            foreach(
                ($shipping_method['rules'] ?? []) as $rule
            ){
                $wbsng_charge_candidates[] = [
                    'name' => $shipping_method['name'] ?? '',
                    'price' => $rule['price'] ?? [],
                    'charge' => $rule['charge'] ?? [],
                    'matches_eligible_total' =>
                        function_exists('free_shipment_progressbar_wbsng_rule_matches_total')
                        &&
                        isset($eligible_totals['eligible_total'])
                        ? free_shipment_progressbar_wbsng_rule_matches_total(
                            $rule,
                            (float) $eligible_totals['eligible_total']
                        )
                        : null,
                    'parsed_charge_amount' =>
                        function_exists('free_shipment_progressbar_get_wbsng_rule_charge_amount')
                        ? free_shipment_progressbar_get_wbsng_rule_charge_amount($rule)
                        : null,
                ];
            } // END foreach
        } // END foreach
    } // END foreach
} // END if

$output = [
    'success' => true,
    'plugin_version' => defined('FREE_SHIPMENT_PROGRESSBAR_PATH') ? 'loaded' : 'unknown',
    'cart_totals' => WC()->cart->get_totals(),
    'cart_items' => $cart_items,
    'eligible_totals' => $eligible_totals,
    'shipping_data' => $shipping_data,
    'paid_wbsng_rate_for_eligible_total' => $paid_wbsng_rate,
    'paid_wbsng_taxes_for_eligible_total' => $paid_wbsng_taxes,
    'paid_wbsng_breakdown_for_eligible_total' => $paid_wbsng_breakdown,
    'wbsng_charge_candidates' => $wbsng_charge_candidates,
    'packages' => $package_summary,
    'calculated_rates' => $rates,
];

echo json_encode(
    $output,
    JSON_PRETTY_PRINT
    |
    JSON_UNESCAPED_SLASHES
);

if(
    $is_cli
){
    echo PHP_EOL;
} // END if
