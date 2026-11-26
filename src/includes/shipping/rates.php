<?php
function free_shipment_progressbar_should_remove_native_free_shipping(
    $minimum,
    $eligible_totals
){

    $minimum =
        (float) $minimum;

    if(
        $minimum <= 0
        ||
        empty($eligible_totals['excluded_giftcard_total'])
    ){
        return false;
    } // END if

    $eligible_total =
        (float) ($eligible_totals['eligible_total'] ?? 0);

    $excluded_giftcard_total =
        (float) ($eligible_totals['excluded_giftcard_total'] ?? 0);

    return
        $eligible_total < $minimum
        &&
        ($eligible_total + $excluded_giftcard_total) >= $minimum;
} // END function free_shipment_progressbar_should_remove_native_free_shipping()

function free_shipment_progressbar_is_native_free_shipping_rate(
    $rate,
    $rate_id = ''
){

    if(
        $rate instanceof WC_Shipping_Rate
    ){
        return $rate->get_method_id() === 'free_shipping';
    } // END if

    if(
        !is_array($rate)
    ){
        return false;
    } // END if

    $method_id =
        (string) ($rate['method_id'] ?? '');

    $store_api_rate_id =
        (string) ($rate['rate_id'] ?? $rate_id);

    return
        $method_id === 'free_shipping'
        ||
        strpos($store_api_rate_id, 'free_shipping:') === 0;
} // END function free_shipment_progressbar_is_native_free_shipping_rate()

function free_shipment_progressbar_remove_native_free_shipping_rates(
    $rates,
    $reindex = false
){

    foreach(
        $rates as $rate_id => $rate
    ){
        if(
            free_shipment_progressbar_is_native_free_shipping_rate($rate, $rate_id)
        ){
            unset($rates[$rate_id]);
        } // END if
    } // END foreach

    return $reindex
        ? array_values($rates)
        : $rates;
} // END function free_shipment_progressbar_remove_native_free_shipping_rates()

add_filter(
    'woocommerce_cart_shipping_packages',
    'free_shipment_progressbar_adjust_shipping_package_contents_cost',
    9999
);

function free_shipment_progressbar_adjust_shipping_package_contents_cost(
    $packages
){

    if(
        empty($packages)
        ||
        !is_array($packages)
        ||
        !WC()->cart
    ){
        return $packages;
    } // END if

    $eligible_totals =
        free_shipment_progressbar_get_shipping_eligible_cart_totals();

    if(
        empty($eligible_totals['excluded_giftcard_total'])
    ){
        return $packages;
    } // END if

    foreach(
        $packages as &$package
    ){
        if(
            !is_array($package)
        ){
            continue;
        } // END if

        if(
            !empty($package['contents'])
            &&
            is_array($package['contents'])
        ){
            foreach(
                $package['contents'] as $cart_item_key => $cart_item
            ){
                if(
                    free_shipment_progressbar_is_giftcard_cart_item($cart_item)
                ){
                    unset($package['contents'][$cart_item_key]);
                } // END if
            } // END foreach
        } // END if

        $package['contents_cost'] =
            max(
                0,
                (float) $eligible_totals['eligible_total']
            );

        $package['free_shipment_progressbar_eligible_total'] =
            (float) $eligible_totals['eligible_total'];

        $package['free_shipment_progressbar_excluded_giftcard_total'] =
            (float) $eligible_totals['excluded_giftcard_total'];
    } // END foreach

    unset($package);

    return $packages;
} // END function free_shipment_progressbar_adjust_shipping_package_contents_cost()

function free_shipment_progressbar_parse_shipping_amount(
    $value
){

    if(
        is_numeric($value)
    ){
        return (float) $value;
    } // END if

    $value =
        trim((string) $value);

    if(
        $value === ''
    ){
        return null;
    } // END if

    $value =
        preg_replace(
            '/[^0-9,\.\-]/',
            '',
            $value
        );

    if(
        $value === ''
        ||
        $value === '-'
    ){
        return null;
    } // END if

    if(
        strpos($value, ',') !== false
        &&
        strpos($value, '.') !== false
    ){
        $value =
            str_replace('.', '', $value);
    } // END if

    $value =
        str_replace(',', '.', $value);

    return is_numeric($value)
        ? (float) $value
        : null;
} // END function free_shipment_progressbar_parse_shipping_amount()

function free_shipment_progressbar_wbsng_rule_matches_total(
    $rule,
    $total
){

    if(
        !is_array($rule)
    ){
        return false;
    } // END if

    $price =
        $rule['price'] ?? [];

    if(
        !is_array($price)
    ){
        return true;
    } // END if

    $min =
        array_key_exists('min', $price)
        ? free_shipment_progressbar_parse_shipping_amount($price['min'])
        : null;

    $max =
        array_key_exists('max', $price)
        ? free_shipment_progressbar_parse_shipping_amount($price['max'])
        : null;

    if(
        $min !== null
        &&
        $total < $min
    ){
        return false;
    } // END if

    if(
        $max !== null
        &&
        $max > 0
        &&
        $total > $max
    ){
        return false;
    } // END if

    return true;
} // END function free_shipment_progressbar_wbsng_rule_matches_total()

function free_shipment_progressbar_get_wbsng_rule_charge_amount(
    $rule
){

    if(
        !is_array($rule)
    ){
        return null;
    } // END if

    $charge =
        $rule['charge'] ?? [];

    if(
        !is_array($charge)
    ){
        return null;
    } // END if

    $base =
        array_key_exists('base', $charge)
        ? free_shipment_progressbar_parse_shipping_amount($charge['base'])
        : null;

    $rate =
        array_key_exists('rate', $charge)
        ? free_shipment_progressbar_parse_shipping_amount($charge['rate'])
        : null;

    if(
        $base !== null
        &&
        $base > 0
    ){
        return $base;
    } // END if

    if(
        $rate !== null
        &&
        $rate > 0
    ){
        return $rate;
    } // END if

    return null;
} // END function free_shipment_progressbar_get_wbsng_rule_charge_amount()

function free_shipment_progressbar_get_wbsng_paid_rate_for_total(
    $package,
    $total
){

    if(
        !class_exists('WooCommerce')
    ){
        return null;
    } // END if

    if(
        empty($package)
        ||
        !is_array($package)
    ){
        $address =
            free_shipment_progressbar_get_customer_address();

        $package = [
            'destination' => [
                'country'  => $address['country'],
                'postcode' => $address['postcode'],
                'city'     => $address['city'],
                'state'    => $address['state'],
            ],
        ];
    } // END if

    $zone =
        wc_get_shipping_zone($package);

    if(
        !$zone
    ){
        return null;
    } // END if

    $fallback_rate = null;
    $matched_rate = null;

    foreach(
        $zone->get_shipping_methods(true)
        as $method
    ){
        if(
            $method->id !== 'wbsng'
            ||
            $method->enabled !== 'yes'
        ){
            continue;
        } // END if

        $config =
            get_option(
                'wbsng_' .
                $method->instance_id .
                '_config'
            );

        if(
            empty($config['methods'])
            ||
            !is_array($config['methods'])
        ){
            continue;
        } // END if

        foreach(
            $config['methods'] as $shipping_method
        ){
            if(
                empty($shipping_method['rules'])
                ||
                !is_array($shipping_method['rules'])
            ){
                continue;
            } // END if

            foreach(
                $shipping_method['rules'] as $rule
            ){
                $rate =
                    free_shipment_progressbar_get_wbsng_rule_charge_amount($rule);

                if(
                    $rate === null
                    ||
                    $rate <= 0
                ){
                    continue;
                } // END if

                if(
                    $fallback_rate === null
                    ||
                    $rate < $fallback_rate
                ){
                    $fallback_rate = $rate;
                } // END if

                if(
                    !free_shipment_progressbar_wbsng_rule_matches_total(
                        $rule,
                        $total
                    )
                ){
                    continue;
                } // END if

                if(
                    $matched_rate === null
                    ||
                    $rate < $matched_rate
                ){
                    $matched_rate = $rate;
                } // END if
            } // END foreach
        } // END foreach
    } // END foreach

    return $matched_rate !== null
        ? $matched_rate
        : $fallback_rate;
} // END function free_shipment_progressbar_get_wbsng_paid_rate_for_total()

function free_shipment_progressbar_is_paid_shipping_restore_candidate(
    $rate
){

    if(
        !($rate instanceof WC_Shipping_Rate)
    ){
        return false;
    } // END if

    if(
        in_array(
            $rate->get_method_id(),
            [
                'free_shipping',
                'local_pickup',
                'pickup_location',
            ],
            true
        )
    ){
        return false;
    } // END if

    $current_amount =
        (float) $rate->get_cost()
        +
        array_sum(
            array_map(
                'floatval',
                (array) $rate->get_taxes()
            )
        );

    return $current_amount <= 0;
} // END function free_shipment_progressbar_is_paid_shipping_restore_candidate()

function free_shipment_progressbar_get_primary_shipping_tax_rate_for_product(
    $product
){

    if(
        !class_exists('WC_Tax')
        ||
        !$product
        ||
        !method_exists($product, 'is_taxable')
        ||
        !$product->is_taxable()
    ){
        return null;
    } // END if

    $tax_class =
        method_exists($product, 'get_tax_class')
        ? $product->get_tax_class()
        : '';

    $rates =
        WC_Tax::get_shipping_tax_rates($tax_class);

    if(
        empty($rates)
        ||
        !is_array($rates)
    ){
        return null;
    } // END if

    foreach(
        $rates as $tax_rate_id => $tax_rate
    ){
        if(
            !isset($tax_rate['rate'])
        ){
            continue;
        } // END if

        return [
            'id' => $tax_rate_id,
            'percent' => (float) $tax_rate['rate'],
        ];
    } // END foreach

    return null;
} // END function free_shipment_progressbar_get_primary_shipping_tax_rate_for_product()

function free_shipment_progressbar_get_reference_shipping_tax_rates(){

    if(
        !WC()->cart
    ){
        return null;
    } // END if

    foreach(
        WC()->cart->get_cart() as $cart_item
    ){
        if(
            free_shipment_progressbar_is_giftcard_cart_item($cart_item)
        ){
            continue;
        } // END if

        $rate =
            free_shipment_progressbar_get_primary_shipping_tax_rate_for_product(
                $cart_item['data'] ?? null
            );

        if(
            $rate
            &&
            (float) $rate['percent'] > 0
        ){
            return $rate;
        } // END if
    } // END foreach

    return null;
} // END function free_shipment_progressbar_get_reference_shipping_tax_rates()

function free_shipment_progressbar_calculate_restored_shipping_breakdown(
    $paid_rate
){

    if(
        !WC()->cart
    ){
        return [
            'cost' => (float) $paid_rate,
            'taxes' => [],
            'total' => (float) $paid_rate,
        ];
    } // END if

    $reference_tax_rate =
        free_shipment_progressbar_get_reference_shipping_tax_rates();

    $gross_shipping =
        (float) $paid_rate;

    if(
        $reference_tax_rate
        &&
        (float) $reference_tax_rate['percent'] > 0
    ){
        $gross_shipping =
            (float) $paid_rate
            *
            (
                1
                +
                (
                    (float) $reference_tax_rate['percent']
                    /
                    100
                )
            );
    } // END if

    $cart_subtotal =
        0.0;

    foreach(
        WC()->cart->get_cart() as $cart_item
    ){
        $cart_subtotal +=
            (float) ($cart_item['line_subtotal'] ?? 0);
    } // END foreach

    if(
        $cart_subtotal <= 0
    ){
        return [
            'cost' => (float) $paid_rate,
            'taxes' => [],
            'total' => $gross_shipping,
        ];
    } // END if

    $shipping_cost =
        0.0;

    $shipping_taxes = [];

    foreach(
        WC()->cart->get_cart() as $cart_item
    ){
        $line_subtotal =
            (float) ($cart_item['line_subtotal'] ?? 0);

        $line_subtotal_tax =
            (float) ($cart_item['line_subtotal_tax'] ?? 0);

        if(
            $line_subtotal <= 0
        ){
            continue;
        } // END if

        $allocated_gross =
            $gross_shipping
            *
            (
                $line_subtotal
                /
                $cart_subtotal
            );

        if(
            $line_subtotal_tax <= 0
        ){
            $shipping_cost += $allocated_gross;
            continue;
        } // END if

        $tax_rate =
            free_shipment_progressbar_get_primary_shipping_tax_rate_for_product(
                $cart_item['data'] ?? null
            );

        if(
            !$tax_rate
            ||
            (float) $tax_rate['percent'] <= 0
        ){
            $shipping_cost += $allocated_gross;
            continue;
        } // END if

        $allocated_cost =
            $allocated_gross
            /
            (
                1
                +
                (
                    (float) $tax_rate['percent']
                    /
                    100
                )
            );

        $allocated_tax =
            $allocated_gross
            -
            $allocated_cost;

        $shipping_cost += $allocated_cost;

        $tax_id =
            (string) $tax_rate['id'];

        $shipping_taxes[$tax_id] =
            ($shipping_taxes[$tax_id] ?? 0)
            +
            $allocated_tax;
    } // END foreach

    $decimals =
        function_exists('wc_get_price_decimals')
        ? wc_get_price_decimals()
        : 2;

    $gross_shipping =
        round(
            $gross_shipping,
            $decimals
        );

    foreach(
        $shipping_taxes as $tax_id => $shipping_tax
    ){
        $shipping_taxes[$tax_id] =
            round(
                (float) $shipping_tax,
                $decimals
            );
    } // END foreach

    $shipping_cost =
        round(
            $gross_shipping
            -
            array_sum($shipping_taxes),
            $decimals
        );

    return [
        'cost' => $shipping_cost,
        'taxes' => $shipping_taxes,
        'total' => $gross_shipping,
    ];
} // END function free_shipment_progressbar_calculate_restored_shipping_breakdown()

function free_shipment_progressbar_calculate_restored_shipping_taxes(
    $paid_rate
){

    $breakdown =
        free_shipment_progressbar_calculate_restored_shipping_breakdown($paid_rate);

    return $breakdown['taxes'];
} // END function free_shipment_progressbar_calculate_restored_shipping_taxes()

function free_shipment_progressbar_restore_paid_shipping_rates(
    $rates,
    $paid_rate
){

    $paid_rate =
        (float) $paid_rate;

    if(
        $paid_rate <= 0
    ){
        return $rates;
    } // END if

    foreach(
        $rates as $rate_id => $rate
    ){
        if(
            !free_shipment_progressbar_is_paid_shipping_restore_candidate($rate)
        ){
            continue;
        } // END if

        $shipping_breakdown =
            free_shipment_progressbar_calculate_restored_shipping_breakdown(
                $paid_rate
            );

        $rate->set_cost($shipping_breakdown['cost']);
        $rate->set_taxes($shipping_breakdown['taxes']);

        if(
            str_contains(
                strtolower($rate->get_label()),
                'gratis'
            )
        ){
            $rate->set_label(
                trim(
                    str_ireplace(
                        [
                            '(Gratis)',
                            'Gratis',
                        ],
                        '',
                        $rate->get_label()
                    )
                )
            );
        } // END if

        $rate->add_meta_data(
            'free_shipment_progressbar_paid_shipping_restored',
            'yes',
            true
        );

        $rate->add_meta_data(
            'free_shipment_progressbar_restored_cost',
            $shipping_breakdown['cost'],
            true
        );

        $rate->add_meta_data(
            'free_shipment_progressbar_restored_taxes',
            $shipping_breakdown['taxes'],
            true
        );

        $rate->add_meta_data(
            'free_shipment_progressbar_restored_total',
            $shipping_breakdown['total'],
            true
        );

        $rates[$rate_id] = $rate;
    } // END foreach

    return $rates;
} // END function free_shipment_progressbar_restore_paid_shipping_rates()

function free_shipment_progressbar_get_store_api_rate_price(
    $rate
){

    if(
        !is_array($rate)
    ){
        return null;
    } // END if

    if(
        isset($rate['prices']['raw_prices']['price'])
    ){
        return (float) $rate['prices']['raw_prices']['price'];
    } // END if

    if(
        isset($rate['prices']['price'])
    ){
        return (float) $rate['prices']['price'];
    } // END if

    if(
        isset($rate['price'])
    ){
        return (float) $rate['price'];
    } // END if

    return null;
} // END function free_shipment_progressbar_get_store_api_rate_price()

function free_shipment_progressbar_is_store_api_restore_candidate(
    $rate,
    $rate_id = ''
){

    if(
        !is_array($rate)
    ){
        return false;
    } // END if

    $method_id =
        (string) ($rate['method_id'] ?? '');

    $store_api_rate_id =
        (string) ($rate['rate_id'] ?? $rate_id);

    if(
        $method_id === 'free_shipping'
        ||
        $method_id === 'local_pickup'
        ||
        $method_id === 'pickup_location'
        ||
        strpos($store_api_rate_id, 'free_shipping:') === 0
        ||
        strpos($store_api_rate_id, 'local_pickup:') === 0
        ||
        strpos($store_api_rate_id, 'pickup_location:') === 0
    ){
        return false;
    } // END if

    $price =
        free_shipment_progressbar_get_store_api_rate_price($rate);

    return
        $price !== null
        &&
        $price <= 0;
} // END function free_shipment_progressbar_is_store_api_restore_candidate()

function free_shipment_progressbar_restore_store_api_paid_shipping_rates(
    $shipping_rates,
    $paid_rate
){

    $paid_rate =
        (float) $paid_rate;

    if(
        $paid_rate <= 0
    ){
        return $shipping_rates;
    } // END if

    $shipping_breakdown =
        free_shipment_progressbar_calculate_restored_shipping_breakdown(
            $paid_rate
        );

    $minor_price =
        function_exists('wc_add_number_precision')
        ? (string) wc_add_number_precision($shipping_breakdown['cost'])
        : (string) round($shipping_breakdown['cost'] * 100);

    foreach(
        $shipping_rates as &$package
    ){
        if(
            empty($package['shipping_rates'])
            ||
            !is_array($package['shipping_rates'])
        ){
            continue;
        } // END if

        foreach(
            $package['shipping_rates'] as $rate_index => $rate
        ){
            if(
                !free_shipment_progressbar_is_store_api_restore_candidate(
                    $rate,
                    (string) $rate_index
                )
            ){
                continue;
            } // END if

            $rate['price'] = $minor_price;

            if(
                isset($rate['prices'])
                &&
                is_array($rate['prices'])
            ){
                $rate['prices']['price'] = $minor_price;

                if(
                    isset($rate['prices']['raw_prices'])
                    &&
                    is_array($rate['prices']['raw_prices'])
                ){
                    $rate['prices']['raw_prices']['price'] =
                        (float) $paid_rate;

                    $rate['prices']['raw_prices']['precision'] =
                        6;
                } // END if
            } // END if

            if(
                isset($rate['taxes'])
            ){
                $rate['taxes'] = $shipping_breakdown['taxes'];
            } // END if

            if(
                !empty($rate['name'])
                &&
                str_contains(
                    strtolower((string) $rate['name']),
                    'gratis'
                )
            ){
                $rate['name'] =
                    trim(
                        str_ireplace(
                            [
                                '(Gratis)',
                                'Gratis',
                            ],
                            '',
                            (string) $rate['name']
                        )
                    );
            } // END if

            $rate['free_shipment_progressbar_paid_shipping_restored'] = true;
            $rate['free_shipment_progressbar_restored_cost'] =
                $shipping_breakdown['cost'];
            $rate['free_shipment_progressbar_restored_taxes'] =
                $shipping_breakdown['taxes'];
            $rate['free_shipment_progressbar_restored_total'] =
                $shipping_breakdown['total'];

            $package['shipping_rates'][$rate_index] = $rate;
        } // END foreach
    } // END foreach

    unset($package);

    return $shipping_rates;
} // END function free_shipment_progressbar_restore_store_api_paid_shipping_rates()


/* =========================================================
 * FILTER SHIPPING RATES
========================================================= */

add_filter(
    'woocommerce_package_rates',
    'free_shipment_progressbar_force_wbsng_free_shipping',
    9999,
    2
);

function free_shipment_progressbar_force_wbsng_free_shipping(
    $rates,
    $package
){

    if (
        !WC()->cart
    ) {
        return $rates;
    } // END if

    $shipping_data =
        free_shipment_progressbar_get_shipping_data(
            $package
        );

    $minimum =
        (float) (
            $shipping_data['minimum']
            ?? 0
        );

    if (
        $minimum <= 0
    ) {
        return $rates;
    } // END if

    $eligible_totals =
        free_shipment_progressbar_get_shipping_eligible_cart_totals();

    $total =
        (float) $eligible_totals['eligible_total'];

    if (
        $total < $minimum
    ) {
        if(
            free_shipment_progressbar_should_remove_native_free_shipping(
                $minimum,
                $eligible_totals
            )
        ){
            $rates =
                free_shipment_progressbar_remove_native_free_shipping_rates($rates);
        } // END if

        $paid_wbsng_rate =
            free_shipment_progressbar_get_wbsng_paid_rate_for_total(
                $package,
                $total
            );

        if(
            $paid_wbsng_rate !== null
            &&
            $paid_wbsng_rate > 0
        ){
            $rates =
                free_shipment_progressbar_restore_paid_shipping_rates(
                    $rates,
                    $paid_wbsng_rate
                );
        } // END if

        return $rates;
    } // END if

    foreach (
        $rates as $rate_id => $rate
    ) {

        /*
         * Alleen WBSNG
         */

        if (
            $rate->method_id !== 'wbsng'
        ) {
            continue;
        } // END if

        /*
         * Hard override
         */

        $rate->cost = 0;

        /*
         * Taxes reset
         */

        $rate->taxes = [];

        /*
         * Label aanpassen
         */

        if (
            !str_contains(
                strtolower($rate->label),
                'gratis'
            )
        ) {

            $rate->label .= ' (Gratis)';
        } // END if

        /*
         * Meta data
         */

        $rate->add_meta_data(
            'free_shipment_progressbar_free_shipping',
            'yes',
            true
        );

        /*
         * Overschrijven
         */

        $rates[$rate_id] = $rate;

    } // END foreach

    return $rates;

} // END function

/* =========================================================
 * FRONTEND BAR
========================================================= */

