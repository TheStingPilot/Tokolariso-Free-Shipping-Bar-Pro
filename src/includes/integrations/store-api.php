<?php
add_filter(
    'woocommerce_store_api_cart_shipping_rates',
    'free_shipment_progressbar_fix_store_api_shipping_rates',
    9999,
    2
);

function free_shipment_progressbar_fix_store_api_shipping_rates(
    $shipping_rates,
    $cart
){

    if (
        empty($shipping_rates)
        ||
        !WC()->cart
    ) {
        return $shipping_rates;
    } // END else

    $minimum =
        free_shipment_progressbar_get_shipping_data()['minimum']
        ?? 0;

    $eligible_totals =
        free_shipment_progressbar_get_shipping_eligible_cart_totals();

    $total =
        (float) $eligible_totals['eligible_total'];

    $is_free =
        $minimum > 0
        &&
        $total >= $minimum;

    if (
        !$is_free
    ) {
        $paid_wbsng_rate =
            free_shipment_progressbar_get_wbsng_paid_rate_for_total(
                [],
                $total
            );

        if(
            free_shipment_progressbar_should_remove_native_free_shipping(
                $minimum,
                $eligible_totals
            )
        ){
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

                $package['shipping_rates'] =
                    free_shipment_progressbar_remove_native_free_shipping_rates(
                        $package['shipping_rates'],
                        true
                    );
            } // END foreach
        } // END if

        if(
            $paid_wbsng_rate !== null
            &&
            $paid_wbsng_rate > 0
        ){
            $shipping_rates =
                free_shipment_progressbar_restore_store_api_paid_shipping_rates(
                    $shipping_rates,
                    $paid_wbsng_rate
                );
        } // END if

        return $shipping_rates;
    } // END if

    foreach (
        $shipping_rates as &$package
    ) {

        if (
            empty($package['shipping_rates'])
        ) {
            continue;
        } // END if

        foreach (
            $package['shipping_rates']
            as &$rate
        ) {

            /*
             * Gratis maken
             */

            $rate['price'] = '0';

            if (
                isset($rate['prices'])
            ) {

                $rate['prices']['price'] = '0';

                $rate['prices']['raw_prices']['price']
                    = '0';

                $rate['prices']['raw_prices']['precision']
                    = 6;

            } /* END if prices */

            /*
             * Taxes resetten
             */

            if (
                isset($rate['taxes'])
            ) {

                $rate['taxes'] = [];

            } /* END if taxes */

            /*
             * Label fix
             */

            if (
                !str_contains(
                    strtolower($rate['name'] ?? ''),
                    'gratis'
                )
            ) {

                $rate['name'] .= ' (Gratis)';

            } /* END if label */

        } /* END foreach rate */

    } /* END foreach package */

    return $shipping_rates;

} // END function free_shipment_progressbar_fix_store_api_shipping_rates()
/* =========================
  SUBTOTALS FIX
========================= */

