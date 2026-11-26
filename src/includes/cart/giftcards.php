<?php
function free_shipment_progressbar_get_giftcard_excluded_reason(
    $product
){

    if(
        !$product
    ){
        return '';
    } // END if

    $product_type =
        method_exists($product, 'get_type')
        ? strtolower((string) $product->get_type())
        : '';

    if(
        $product_type === 'tokolarisogiftcard'
    ){
        return 'tokolariso_giftcard_product_type';
    } // END if

    $giftcard_types = [
        'giftcard',
        'gift_card',
        'wpc_gift_card',
        'wxgiftcard',
        'wgm_gift_card',
        'pw-gift-card',
        'yith_gift_card',
    ];

    if(
        in_array($product_type, $giftcard_types, true)
    ){
        return 'giftcard_product_type';
    } // END if

    $product_id =
        $product->get_id();

    $parent_id =
        $product->get_parent_id();

    $product_ids =
        array_values(
            array_filter(
                array_unique(
                    array_map(
                        'absint',
                        [
                            $product_id,
                            $parent_id,
                        ]
                    )
                )
            )
        );

    $wpcgc_meta_keys = [
        '_wpcgc_amounts',
        '_wpcgc_header_images',
        '_wpcgc_allow_custom',
        '_wpcgc_individual_use',
        '_wpcgc_allow_upload',
        '_wpcgc_custom_min',
        '_wpcgc_custom_max',
        '_wpcgc_expires_days',
    ];

    foreach(
        $product_ids as $meta_product_id
    ){
        foreach(
            $wpcgc_meta_keys as $meta_key
        ){
            if(
                metadata_exists(
                    'post',
                    $meta_product_id,
                    $meta_key
                )
            ){
                return 'wpc_gift_card_meta';
            } // END if
        } // END foreach
    } // END foreach

    foreach(
        ['is_giftcard_product', 'is_gift_card_product'] as $callback
    ){
        if(
            !function_exists($callback)
        ){
            continue;
        } // END if

        try {

            if(
                $callback($product)
                ||
                $callback($product_id)
                ||
                (
                    $parent_id
                    &&
                    $callback($parent_id)
                )
            ){
                return 'giftcard_callback';
            } // END if
        } catch (Throwable $error) {

            continue;
        } // END try/catch
    } // END foreach

    $meta_keys = [
        '_giftcard',
        '_gift_card',
        '_tokolariso_is_giftcard',
        '_tokolariso_giftcard_amount',
        '_wpc_gift_card',
        '_wgm_giftcard',
        '_wgm_gift_card',
        'tokolariso_giftcard',
        'wpc_gift_card',
        'wgm_giftcard',
        'wgm_gift_card',
    ];

    foreach(
        $product_ids as $meta_product_id
    ){
        foreach(
            $meta_keys as $meta_key
        ){
            $value =
                get_post_meta(
                    $meta_product_id,
                    $meta_key,
                    true
                );

            if(
                $value
                &&
                $value !== 'no'
            ){
                return 'giftcard_meta';
            } // END if
        } // END foreach
    } // END foreach

    return '';
} // END function free_shipment_progressbar_get_giftcard_excluded_reason()

function free_shipment_progressbar_is_giftcard_product(
    $product
){

    return
        free_shipment_progressbar_get_giftcard_excluded_reason($product)
        !== '';
} // END function free_shipment_progressbar_is_giftcard_product()

function free_shipment_progressbar_get_giftcard_cart_item_excluded_reason(
    $cart_item
){

    if(
        !is_array($cart_item)
    ){
        return '';
    } // END if

    if(
        !empty($cart_item['tokolariso_giftcard'])
        &&
        is_array($cart_item['tokolariso_giftcard'])
    ){
        return 'tokolariso_giftcard_cart_item';
    } // END if

    $product =
        $cart_item['data'] ?? null;

    return free_shipment_progressbar_get_giftcard_excluded_reason($product);
} // END function free_shipment_progressbar_get_giftcard_cart_item_excluded_reason()

function free_shipment_progressbar_is_giftcard_cart_item(
    $cart_item
){

    return
        free_shipment_progressbar_get_giftcard_cart_item_excluded_reason($cart_item)
        !== '';
} // END function free_shipment_progressbar_is_giftcard_cart_item()

function free_shipment_progressbar_get_debug_excluded_cart_items(){

    if(
        get_option('free_shipment_progressbar_debug', 'no') !== 'yes'
        ||
        !WC()->cart
    ){
        return [];
    } // END if

    $items = [];

    foreach(
        WC()->cart->get_cart() as $cart_item_key => $cart_item
    ){
        $product =
            $cart_item['data'] ?? null;

        $excluded_reason =
            free_shipment_progressbar_get_giftcard_cart_item_excluded_reason($cart_item);

        if(
            $excluded_reason === ''
        ){
            continue;
        } // END if

        $items[] = [
            'cart_item_key' => $cart_item_key,
            'product_id' => absint($cart_item['product_id'] ?? 0),
            'variation_id' => absint($cart_item['variation_id'] ?? 0),
            'quantity' => absint($cart_item['quantity'] ?? 0),
            'name' => $product ? $product->get_name() : '',
            'excluded_reason' => $excluded_reason,
        ];
    } // END foreach

    return $items;
} // END function free_shipment_progressbar_get_debug_excluded_cart_items()

