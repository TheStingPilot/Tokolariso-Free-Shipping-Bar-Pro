<?php
function free_shipment_progressbar_get_customer_address(){

    $address = [
        'country' => '',
        'postcode' => '',
        'city' => '',
        'state' => '',
    ];

    $customer =
        function_exists('WC') && WC()->customer
        ? WC()->customer
        : null;

    if ($customer) {

        $address['country'] =
            $customer->get_shipping_country()
            ?: $customer->get_billing_country()
            ?: '';

        $address['postcode'] =
            $customer->get_shipping_postcode()
            ?: $customer->get_billing_postcode()
            ?: '';

        $address['city'] =
            $customer->get_shipping_city()
            ?: $customer->get_billing_city()
            ?: '';

        $address['state'] =
            $customer->get_shipping_state()
            ?: $customer->get_billing_state()
            ?: '';
    } // END if

    $user_id =
        get_current_user_id();

    if ($user_id > 0) {

        if (!$address['country']) {

            $address['country'] =
                get_user_meta($user_id, 'shipping_country', true)
                ?: get_user_meta($user_id, 'billing_country', true)
                ?: '';
        } // END if

        if (!$address['postcode']) {

            $address['postcode'] =
                get_user_meta($user_id, 'shipping_postcode', true)
                ?: get_user_meta($user_id, 'billing_postcode', true)
                ?: '';
        } // END if

        if (!$address['city']) {

            $address['city'] =
                get_user_meta($user_id, 'shipping_city', true)
                ?: get_user_meta($user_id, 'billing_city', true)
                ?: '';
        } // END if

        if (!$address['state']) {

            $address['state'] =
                get_user_meta($user_id, 'shipping_state', true)
                ?: get_user_meta($user_id, 'billing_state', true)
                ?: '';
        } // END if
    } // END if

    $address['country'] =
        $address['country'] ?: 'NL';

    return array_map(
        'sanitize_text_field',
        $address
    );
} // END function free_shipment_progressbar_get_customer_address()



/* =========================================================
 * CENTRAL SHIPPING DATA
========================================================= */

function free_shipment_progressbar_get_shipping_data(
    $package = []
){

    /*
     * WooCommerce check
     */

    if(
        !class_exists('WooCommerce')
    ){
        return [
            'zone' => null,
            'minimum' => 0,
            'has_free_shipping' => false
        ];
    } // END if

    /*
     * Cart check
     */

    if(
        is_null(WC()->cart)
    ){
        wc_load_cart();
    } // END if

    /*
     * Default package
     */

    if(
        empty($package)
    ){

        $address =
            free_shipment_progressbar_get_customer_address();

        $package = [

            'destination' => [

                'country'  => $address['country'],
                'postcode' => $address['postcode'],
                'city'     => $address['city'],
                'state'    => $address['state'],
            ]
        ];
    } // END if

    /*
     * Shipping zone
     */

$zone =
    wc_get_shipping_zone($package);

    if(
        !$zone
    ){
        return [
            'zone' => null,
            'minimum' => 0,
            'has_free_shipping' => false
        ];
    } // END if

    /*
     * Find lowest free shipping threshold
     */

    $min = 0;

    foreach(
        $zone->get_shipping_methods(true)
        as $method
    ){

        /*
         * Native WooCommerce free shipping
         */

        if(
            $method->id === 'free_shipping'
            && $method->enabled === 'yes'
        ){

            $minimum =
                isset($method->min_amount)
                ? (float) $method->min_amount
                : 0;

            if(
                $minimum > 0
                && (
                    $min <= 0
                    || $minimum < $min
                )
            ){
                $min = $minimum;
            } // END if

            continue;
        } // END if

        /*
         * WBSNG
         */

        if(
            $method->id !== 'wbsng'
            || $method->enabled !== 'yes'
        ){
            continue;
        } // END if

        $config =
            get_option(
                'wbsng_' .
                $method->instance_id .
                '_config'
            );

        free_shipment_progressbar_debug_log(
            'WBSNG CONFIG:',
            $config
        );

        free_shipment_progressbar_debug_log(
            'WBSNG METHOD ID:',
            $method->instance_id
        );

        free_shipment_progressbar_debug_log(
            'WBSNG METHOD OBJECT:',
            $method
        );
		
        if(
            empty($config['methods'])
            || !is_array($config['methods'])
        ){
            continue;
        } // END if

        foreach(
            $config['methods']
            as $shipping_method
        ){

            if(
                empty($shipping_method['rules'])
                || !is_array($shipping_method['rules'])
            ){
                continue;
            } // END if

            foreach(
    $shipping_method['rules']
    as $rule
){

    free_shipment_progressbar_debug_log(
        'FREE SHIPPING RULE:',
        $rule
    );

/*
 * Gratis verzending detecteren
 */

$is_free_shipping = false;

/*
 * Expliciet gratis
 */

if(
    isset($rule['charge'])
    && isset($rule['charge']['rate'])
){

    $rate =
        trim(
            (string) $rule['charge']['rate']
        );

    if(
        $rate === '0'
        || $rate === '0.0'
    ){
        $is_free_shipping = true;
    } // END if
} // END if

/*
 * OF:
 * geen charge aanwezig
 * = gratis verzending
 */

if(
    !isset($rule['charge'])
){
    $is_free_shipping = true;
} // END if

if(
    !$is_free_shipping
){
    continue;
} // END if

/*
 * Minimum threshold
 */

$minimum =
    isset($rule['price']['min'])
    ? (float) $rule['price']['min']
    : 0;

    free_shipment_progressbar_debug_log(
        'FREE SHIPPING MINIMUM:',
        $minimum
    );

    if(
        $minimum <= 0
    ){
        continue;
    } // END if

    /*
     * Save lowest threshold
     */

    if(
        $min <= 0
        || $minimum < $min
    ){

        $min = $minimum;

        free_shipment_progressbar_debug_log(
            'FREE SHIPPING FOUND:',
            $min
        );
    } // END if

            } // END foreach
        } // END foreach
    } // END foreach

$debug_methods = [];

foreach(
    $zone->get_shipping_methods(true)
    as $method
){
$config =
    get_option(
        'wbsng_' .
        $method->instance_id .
        '_config'
    );
$debug_methods[] = [

    'id' => $method->id ?? '',

    'instance_id' => $method->instance_id ?? '',

    'title' => $method->title ?? '',

    'enabled' => $method->enabled ?? '',

    'config' => json_decode(
    json_encode($config),
    true
)
];
} // END foreach
	
return [

    'zone' => [],

    'minimum' => $min,

    'has_free_shipping' => $min > 0,

    'debug_methods' => $debug_methods
];
} // END function free_shipment_progressbar_get_shipping_data()

function free_shipment_progressbar_get_shipping_saving_amount(
    $package = []
){

    /*
     * Shipping methods store their configured prices excluding tax.
     * WooCommerce calculated rates include the matching shipping taxes,
     * so this helper returns the lowest paid shipping amount including tax.
     */

    if(
        !class_exists('WooCommerce')
        || is_null(WC()->cart)
        || !WC()->shipping()
    ){
        return 0;
    } // END if

    $packages =
        WC()->cart->get_shipping_packages();

    if(
        empty($packages)
        || !is_array($packages)
    ){
        return 0;
    } // END if

    if(
        !empty($package['destination'])
        && is_array($package['destination'])
    ){
        foreach(
            $packages as $index => $cart_package
        ){
            $packages[$index]['destination'] =
                array_merge(
                    $cart_package['destination'] ?? [],
                    $package['destination']
                );
        } // END foreach
    } // END if

    $calculated_packages =
        WC()->shipping()->calculate_shipping(
            $packages
        );

    $lowest_amount = 0;

    foreach(
        $calculated_packages as $calculated_package
    ){

        if(
            empty($calculated_package['rates'])
            || !is_array($calculated_package['rates'])
        ){
            continue;
        } // END if

        foreach(
            $calculated_package['rates']
            as $rate
        ){

            if(
                !($rate instanceof WC_Shipping_Rate)
            ){
                continue;
            } // END if

            if(
                in_array(
                    $rate->get_method_id(),
                    [
                        'free_shipping',
                        'local_pickup',
                    ],
                    true
                )
            ){
                continue;
            } // END if

            $amount =
                (float) $rate->get_cost()
                +
                array_sum(
                    array_map(
                        'floatval',
                        (array) $rate->get_taxes()
                    )
                );

            if(
                $amount <= 0
            ){
                continue;
            } // END if

            if(
                $lowest_amount <= 0
                || $amount < $lowest_amount
            ){
                $lowest_amount = $amount;
            } // END if
        } // END foreach
    } // END foreach

    return $lowest_amount;
} // END function free_shipment_progressbar_get_shipping_saving_amount()

