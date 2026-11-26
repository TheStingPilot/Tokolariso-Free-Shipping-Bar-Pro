<?php
function free_shipment_progressbar_id_in_wcpos_list(
    $value,
    $product_id
){

    if(
        is_array($value)
    ){
        foreach(
            $value as $item
        ){
            if(
                free_shipment_progressbar_id_in_wcpos_list(
                    $item,
                    $product_id
                )
            ){
                return true;
            } // END if
        } // END foreach

        return false;
    } // END if

    return absint($value) === absint($product_id);
} // END function free_shipment_progressbar_id_in_wcpos_list()

function free_shipment_progressbar_wcpos_visibility_has_pos_only(
    $value,
    $product_id,
    $key_hint = ''
){

    if(
        is_array($value)
    ){
        foreach(
            $value as $key => $item
        ){
            $key_string =
                strtolower(
                    (string) $key
                );

            $combined_key =
                trim($key_hint . ' ' . $key_string);

            if(
                (
                    $key_string === (string) absint($product_id)
                    || $key === absint($product_id)
                )
                && is_string($item)
                && $item === 'pos_only'
            ){
                return true;
            } // END if

            if(
                strpos($combined_key, 'pos_only') !== false
                &&
                free_shipment_progressbar_id_in_wcpos_list(
                    $item,
                    $product_id
                )
            ){
                return true;
            } // END if

            if(
                free_shipment_progressbar_wcpos_visibility_has_pos_only(
                    $item,
                    $product_id,
                    $combined_key
                )
            ){
                return true;
            } // END if
        } // END foreach
    } // END if

    return false;
} // END function free_shipment_progressbar_wcpos_visibility_has_pos_only()

function free_shipment_progressbar_is_wcpos_pos_only_product_id(
    $product_id
){

    $product_id =
        absint($product_id);

    if(
        !$product_id
    ){
        return false;
    } // END if

    $legacy_visibility =
        get_post_meta(
            $product_id,
            '_pos_visibility',
            true
        );

    if(
        $legacy_visibility === 'pos_only'
    ){
        return true;
    } // END if

    $visibility_options =
        get_option(
            'woocommerce_pos_settings_visibility',
            []
        );

    if(
        empty($visibility_options)
    ){
        return false;
    } // END if

    if(
        !empty($visibility_options['products']['pos_only']['ids'])
        &&
        is_array($visibility_options['products']['pos_only']['ids'])
        &&
        in_array(
            $product_id,
            array_map('absint', $visibility_options['products']['pos_only']['ids']),
            true
        )
    ){
        return true;
    } // END if

    if(
        !empty($visibility_options['variations']['pos_only']['ids'])
        &&
        is_array($visibility_options['variations']['pos_only']['ids'])
        &&
        in_array(
            $product_id,
            array_map('absint', $visibility_options['variations']['pos_only']['ids']),
            true
        )
    ){
        return true;
    } // END if

    return free_shipment_progressbar_wcpos_visibility_has_pos_only(
        $visibility_options,
        $product_id
    );
} // END function free_shipment_progressbar_is_wcpos_pos_only_product_id()

function free_shipment_progressbar_is_wcpos_pos_only_product(
    $product
){

    if(
        !$product
    ){
        return false;
    } // END if

    if(
        free_shipment_progressbar_is_wcpos_pos_only_product_id(
            $product->get_id()
        )
    ){
        return true;
    } // END if

    $parent_id =
        $product->get_parent_id();

    if(
        $parent_id
        &&
        free_shipment_progressbar_is_wcpos_pos_only_product_id($parent_id)
    ){
        return true;
    } // END if

    return false;
} // END function free_shipment_progressbar_is_wcpos_pos_only_product()

