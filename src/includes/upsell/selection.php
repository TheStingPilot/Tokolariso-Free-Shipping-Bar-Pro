<?php
function free_shipment_progressbar_prepare_upsell_product(
    $product
){

    if(
        !$product
        || free_shipment_progressbar_is_giftcard_product($product)
        || free_shipment_progressbar_is_wcpos_pos_only_product($product)
        || !$product->is_in_stock()
        || (float) $product->get_price() <= 0.01
    ){
        return null;
    } // END if

    $image_id =
        $product->get_image_id();

    if(
        !$image_id
        && $product->get_parent_id()
    ){
        $image_id =
            get_post_thumbnail_id(
                $product->get_parent_id()
            );
    } // END if

    return [
        'id' => $product->get_id(),
        'name' => free_shipment_progressbar_get_carousel_product_name($product),
        'price' => html_entity_decode(
            wp_strip_all_tags(
                wc_price(
                    $product->get_price()
                )
            )
        ),
        'image' => wp_get_attachment_image_url(
            $image_id,
            'thumbnail'
        ),
    ];
} // END function free_shipment_progressbar_prepare_upsell_product()

function free_shipment_progressbar_get_carousel_product_name(
    $product
){

    if(
        !$product
    ){
        return '';
    } // END if

    $name =
        wp_strip_all_tags(
            $product->get_name()
        );

    if(
        !$product->is_type('variation')
    ){
        return $name;
    } // END if

    if(
        !preg_match(
            '/^(.*?)\s*\((.*)\)\s*-\s*(.+)$/u',
            $name,
            $matches
        )
    ){
        return $name;
    } // END if

    $base_name =
        trim($matches[1]);

    $variation_label =
        trim($matches[3]);

    if(
        $base_name === ''
        || $variation_label === ''
    ){
        return $name;
    } // END if

    return $base_name . ' (' . $variation_label . ')';
} // END function free_shipment_progressbar_get_carousel_product_name()

function free_shipment_progressbar_get_upsells(
    $limit = 15
){

    if(
        is_null(WC()->cart)
        && function_exists('wc_load_cart')
    ){
        wc_load_cart();
    } // END if

    if(
        !WC()->cart
        || WC()->cart->is_empty()
    ){
        return [];
    } // END if

    $eligible_totals =
        free_shipment_progressbar_get_shipping_eligible_cart_totals();

    if(
        !empty($eligible_totals['has_only_giftcards'])
        ||
        (int) $eligible_totals['eligible_cart_count'] <= 0
    ){
        return [];
    } // END if

    $language =
        free_shipment_progressbar_get_current_language();

    $context =
        free_shipment_progressbar_get_cart_context();

    $exclude_ids =
        $context['product_ids'];

    $target_categories = [];
    $target_products = [];
    $candidate_priority = [];
    $category_priority = [];

    foreach(
        free_shipment_progressbar_get_upsell_rules() as $rule
    ){
        if(
            empty($rule['enabled'])
        ){
            continue;
        } // END if

        $category_match =
            !empty($rule['source_categories'])
            && array_intersect(
                $rule['source_categories'],
                $context['category_ids']
            );

        $product_match =
            !empty($rule['source_products'])
            && array_intersect(
                $rule['source_products'],
                $context['product_ids']
            );

        if(
            !$category_match
            && !$product_match
        ){
            continue;
        } // END if

        foreach(
            $rule['target_categories'] as $category_id
        ){
            $translated_id =
                free_shipment_progressbar_translate_object_id(
                    $category_id,
                    'product_cat',
                    $language
                );

            $target_categories[] = $translated_id;
            $category_priority[$translated_id] =
                max(
                    $category_priority[$translated_id] ?? PHP_INT_MIN,
                    (int) $rule['priority']
                );
        } // END foreach

        foreach(
            $rule['target_products'] as $product_id
        ){
            $translated_id =
                free_shipment_progressbar_translate_object_id(
                    $product_id,
                    'product',
                    $language
                );

            if(
                in_array($translated_id, $exclude_ids, true)
            ){
                continue;
            } // END if

            $target_products[] = $translated_id;
            $candidate_priority[$translated_id] =
                max(
                    $candidate_priority[$translated_id] ?? PHP_INT_MIN,
                    (int) $rule['priority']
                );
        } // END foreach
    } // END foreach

    $products_by_id = [];

    foreach(
        array_values(array_unique($target_products)) as $product_id
    ){
        $product =
            wc_get_product($product_id);

        if(
            !$product
        ){
            continue;
        } // END if

        if(
            $product->is_type('variable')
        ){
            foreach(
                $product->get_children() as $variation_id
            ){
                if(
                    in_array($variation_id, $exclude_ids, true)
                ){
                    continue;
                } // END if

                $variation =
                    wc_get_product($variation_id);

                if(
                    $variation
                ){
                    $products_by_id[$variation->get_id()] = $variation;
                    $candidate_priority[$variation->get_id()] =
                        $candidate_priority[$product->get_id()] ?? 0;
                } // END if
            } // END foreach
        }else{
            $products_by_id[$product->get_id()] = $product;
        } // END if
    } // END foreach

    $target_categories =
        array_values(
            array_unique(
                array_filter(
                    array_map('absint', $target_categories)
                )
            )
        );

    if(
        $target_categories
    ){
        $query = new WC_Product_Query([
            'status' => 'publish',
            'limit' => 40,
            'stock_status' => 'instock',
            'exclude' => $exclude_ids,
            'return' => 'objects',
            'tax_query' => [
                [
                    'taxonomy' => 'product_cat',
                    'field' => 'term_id',
                    'terms' => $target_categories,
                    'operator' => 'IN',
                ],
            ],
        ]);

        foreach(
            $query->get_products() as $product
        ){
            if(
                $product->is_type('variable')
            ){
                foreach(
                    $product->get_children() as $variation_id
                ){
                    if(
                        in_array($variation_id, $exclude_ids, true)
                    ){
                        continue;
                    } // END if

                    $variation =
                        wc_get_product($variation_id);

                    if(
                        $variation
                    ){
                        $products_by_id[$variation->get_id()] = $variation;
                    } // END if
                } // END foreach
            }else{
                $products_by_id[$product->get_id()] = $product;
            } // END if

            $terms =
                get_the_terms(
                    $product->get_id(),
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
                $term_id =
                    free_shipment_progressbar_translate_object_id(
                        $term->term_id,
                        'product_cat',
                        $language
                    );

                if(
                    !isset($category_priority[$term_id])
                ){
                    continue;
                } // END if

                $matched_priority =
                    $category_priority[$term_id];

                $candidate_priority[$product->get_id()] =
                    max(
                        $candidate_priority[$product->get_id()] ?? PHP_INT_MIN,
                        $matched_priority
                    );

                if(
                    $product->is_type('variable')
                ){
                    foreach(
                        $product->get_children() as $variation_id
                    ){
                        $candidate_priority[$variation_id] =
                            max(
                                $candidate_priority[$variation_id] ?? PHP_INT_MIN,
                                $matched_priority
                            );
                    } // END foreach
                } // END if
            } // END foreach
        } // END foreach
    } // END if

    $products =
        array_values($products_by_id);

    usort(
        $products,
        function($a, $b) use ($candidate_priority){
            $a_priority =
                $candidate_priority[$a->get_id()] ?? 0;

            $b_priority =
                $candidate_priority[$b->get_id()] ?? 0;

            if(
                $a_priority === $b_priority
            ){
                return strcasecmp(
                    $a->get_name(),
                    $b->get_name()
                );
            } // END if

            return $b_priority <=> $a_priority;
        }
    );

    $upsells = [];

    foreach(
        $products as $product
    ){
        $prepared =
            free_shipment_progressbar_prepare_upsell_product($product);

        if(
            !$prepared
        ){
            continue;
        } // END if

        $upsells[] = $prepared;

        if(
            count($upsells) >= $limit
        ){
            break;
        } // END if
    } // END foreach

    if(
        empty($upsells)
    ){
        $upsells =
            free_shipment_progressbar_get_fallback_upsells(
                $limit,
                $exclude_ids
            );
    } // END if

    return $upsells;
} // END function free_shipment_progressbar_get_upsells()

function free_shipment_progressbar_get_fallback_upsells(
    $limit = 15,
    $exclude_ids = []
){

    /*
     * If no rule-based upsells match, keep the bar useful by showing
     * random sellable online products. Product preparation still filters
     * out POS-only products, out-of-stock products, and zero-price items.
     */

    $query = new WC_Product_Query([
        'status' => 'publish',
        'limit' => max(30, $limit * 3),
        'stock_status' => 'instock',
        'exclude' => array_values(array_unique(array_map('absint', $exclude_ids))),
        'orderby' => 'rand',
        'return' => 'objects',
    ]);

    $upsells = [];

    foreach(
        $query->get_products() as $product
    ){

        if(
            $product->is_type('variable')
        ){
            foreach(
                $product->get_children() as $variation_id
            ){

                if(
                    in_array($variation_id, $exclude_ids, true)
                ){
                    continue;
                } // END if

                $prepared =
                    free_shipment_progressbar_prepare_upsell_product(
                        wc_get_product($variation_id)
                    );

                if(
                    !$prepared
                ){
                    continue;
                } // END if

                $upsells[] = $prepared;

                if(
                    count($upsells) >= $limit
                ){
                    return $upsells;
                } // END if
            } // END foreach

            continue;
        } // END if

        $prepared =
            free_shipment_progressbar_prepare_upsell_product($product);

        if(
            !$prepared
        ){
            continue;
        } // END if

        $upsells[] = $prepared;

        if(
            count($upsells) >= $limit
        ){
            break;
        } // END if
    } // END foreach

    return $upsells;
} // END function free_shipment_progressbar_get_fallback_upsells()

