<?php
function free_shipment_progressbar_get_shipping_eligible_cart_totals(){

    $totals = [
        'eligible_total' => 0.0,
        'eligible_subtotal' => 0.0,
        'eligible_subtotal_tax' => 0.0,
        'excluded_giftcard_total' => 0.0,
        'excluded_giftcard_subtotal' => 0.0,
        'excluded_giftcard_subtotal_tax' => 0.0,
        'eligible_cart_count' => 0,
        'excluded_giftcard_count' => 0,
        'has_only_giftcards' => false,
    ];

    if(
        !WC()->cart
    ){
        return $totals;
    } // END if

    foreach(
        WC()->cart->get_cart() as $cart_item
    ){
        $product =
            $cart_item['data'] ?? null;

        $quantity =
            isset($cart_item['quantity'])
            ? (int) $cart_item['quantity']
            : 0;

        $line_subtotal =
            isset($cart_item['line_subtotal'])
            ? (float) $cart_item['line_subtotal']
            : 0.0;

        $line_subtotal_tax =
            isset($cart_item['line_subtotal_tax'])
            ? (float) $cart_item['line_subtotal_tax']
            : 0.0;

        $line_total =
            $line_subtotal
            +
            $line_subtotal_tax;

        if(
            free_shipment_progressbar_is_giftcard_cart_item($cart_item)
        ){
            $totals['excluded_giftcard_subtotal'] += $line_subtotal;
            $totals['excluded_giftcard_subtotal_tax'] += $line_subtotal_tax;
            $totals['excluded_giftcard_total'] += $line_total;
            $totals['excluded_giftcard_count'] += max(0, $quantity);

            continue;
        } // END if

        $totals['eligible_subtotal'] += $line_subtotal;
        $totals['eligible_subtotal_tax'] += $line_subtotal_tax;
        $totals['eligible_total'] += $line_total;
        $totals['eligible_cart_count'] += max(0, $quantity);
    } // END foreach

    $totals['has_only_giftcards'] =
        $totals['excluded_giftcard_count'] > 0
        &&
        $totals['eligible_cart_count'] <= 0;

    return $totals;
} // END function free_shipment_progressbar_get_shipping_eligible_cart_totals()

function free_shipment_progressbar_get_cart_context(){

    $category_ids = [];
    $product_ids = [];

    foreach(
        WC()->cart->get_cart() as $cart_item
    ){
        $product_id = absint($cart_item['product_id'] ?? 0);
        $variation_id = absint($cart_item['variation_id'] ?? 0);
        $product =
            $cart_item['data'] ?? null;

        if(
            free_shipment_progressbar_is_giftcard_cart_item($cart_item)
        ){
            continue;
        } // END if

        if(
            $product_id
        ){
            $product_ids[] = $product_id;
            $product_ids[] =
                free_shipment_progressbar_translate_object_id(
                    $product_id,
                    'product',
                    free_shipment_progressbar_get_source_language()
                );
        } // END if

        if(
            $variation_id
        ){
            $product_ids[] = $variation_id;
            $product_ids[] =
                free_shipment_progressbar_translate_object_id(
                    $variation_id,
                    'product_variation',
                    free_shipment_progressbar_get_source_language()
                );
        } // END if

        $terms =
            get_the_terms(
                $product_id,
                'product_cat'
            );

        if(
            empty($terms)
            || is_wp_error($terms)
        ){
            continue;
        } // END if

        foreach(
            $terms as $term
        ){
            $category_ids[] =
                free_shipment_progressbar_translate_object_id(
                    $term->term_id,
                    'product_cat',
                    free_shipment_progressbar_get_source_language()
                );
        } // END foreach
    } // END foreach

    return [
        'category_ids' => array_values(array_unique(array_map('absint', $category_ids))),
        'product_ids' => array_values(array_unique(array_map('absint', $product_ids))),
    ];
} // END function free_shipment_progressbar_get_cart_context()

