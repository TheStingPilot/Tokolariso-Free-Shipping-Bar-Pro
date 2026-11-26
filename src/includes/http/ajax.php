<?php
add_action(
    'wp_ajax_get_free_shipping_progress',
    'free_shipment_progressbar_get_free_shipping_progress'
);

add_action(
    'wp_ajax_nopriv_get_free_shipping_progress',
    'free_shipment_progressbar_get_free_shipping_progress'
);

function free_shipment_progressbar_get_free_shipping_progress(){

    /*
     * Deze endpoint is read-only: hij leest winkelwagen- en verzendzone-data
     * en wijzigt niets. Een verlopen/cached nonce mag daarom de frontend bar
     * niet breken. De schrijfactie add-to-cart houdt wel een harde nonce-check.
     */

    check_ajax_referer(
        'free_shipment_progressbar_progress',
        'security',
        false
    );

    /*
     * WooCommerce loaded?
     */

if(
    !class_exists('WooCommerce')
){

    wp_send_json([
        'show' => false
    ]);

    return;
} // END function free_shipment_progressbar_get_free_shipping_progress()

    /*
     * Cart loaded?
     */

    if(
        is_null(WC()->cart)
        && function_exists('wc_load_cart')
    ){
        wc_load_cart();
    } // END catch

    if(
        !WC()->cart
    ){
        wp_send_json([
            'show' => false
        ]);

        return;
    } // END if

    /*
     * Empty cart?
     */

    if(
        WC()->cart->is_empty()
    ){

        wp_send_json([
            'show' => false,
            'empty_cart' => true,
            'cart_count' => 0
        ]);

        return;
    } // END try


/*
 * Adres uit AJAX
 */

$country =
    sanitize_text_field(
        $_GET['country'] ?? ''
    );

$postcode =
    sanitize_text_field(
        $_GET['postcode'] ?? ''
    );

$city =
    sanitize_text_field(
        $_GET['city'] ?? ''
    );

$has_ajax_address =
    $country !== ''
    ||
    $postcode !== ''
    ||
    $city !== '';

$saved_address =
    free_shipment_progressbar_get_customer_address();

$use_customer_address =
    is_user_logged_in()
    &&
    !empty($_GET['use_customer_address']);

$address_source =
    'ajax';

if (
    $use_customer_address
    ||
    (
        !$has_ajax_address
        &&
        !$country
    )
) {

    $country =
        $saved_address['country'];

    $address_source =
        $use_customer_address
        ? 'account_customer_address'
        : 'customer_country_fallback';
} // END if

if (
    $use_customer_address
    ||
    (
        !$has_ajax_address
        &&
        !$postcode
    )
) {

    $postcode =
        $saved_address['postcode'];

    $address_source =
        $use_customer_address
        ? 'account_customer_address'
        : 'customer_postcode_fallback';
} // END if

if (
    $use_customer_address
    ||
    (
        !$has_ajax_address
        &&
        !$city
    )
) {

    $city =
        $saved_address['city'];

    $address_source =
        $use_customer_address
        ? 'account_customer_address'
        : 'customer_city_fallback';
} // END if

$country =
    $country ?: 'NL';

/*
 * Package opbouwen
 */

$package = [

    'destination' => [

        'country'  => $country,
        'postcode' => $postcode,
        'city'     => $city,
        'state'    => $has_ajax_address
            ? ''
            : $saved_address['state'],
    ]
];

/*
 * Shipping data
 */

$shipping_data =
    free_shipment_progressbar_get_shipping_data(
        $package
    );

$shipping_saving =
    free_shipment_progressbar_get_shipping_saving_amount(
        $package
    );

$upsells =
    free_shipment_progressbar_get_upsells(15);

$eligible_totals =
    free_shipment_progressbar_get_shipping_eligible_cart_totals();

$debug_excluded_cart_items =
    free_shipment_progressbar_get_debug_excluded_cart_items();

	/*
 * Geen gratis verzending beschikbaar?
 */

if(
    empty($shipping_data['minimum'])
    ||
    (float) $shipping_data['minimum'] <= 0
){

    wp_send_json([
        'show' => !empty($upsells),
        'show_progress' => false,
        'percent' => 0,
        'message' => '',
        'total' => $eligible_totals['eligible_total'],
        'minimum' => 0,
        'remaining' => 0,
        'cart_count' => WC()->cart->get_cart_contents_count(),
        'eligible_cart_count' => $eligible_totals['eligible_cart_count'],
        'excluded_giftcard_count' => $eligible_totals['excluded_giftcard_count'],
        'excluded_giftcard_total' => $eligible_totals['excluded_giftcard_total'],
        'has_only_giftcards' => $eligible_totals['has_only_giftcards'],
        'address_source' => $address_source,
        'address' => [
            'country' => $country,
            'postcode' => $postcode,
            'city' => $city,
        ],
        'upsells' => $upsells,
        'debug_shipping_data' => $shipping_data,
        'debug_excluded_cart_items' => $debug_excluded_cart_items,
    ]);

    return;
} // END if

    $total =
        (float) $eligible_totals['eligible_total'];

    if(
        (int) $eligible_totals['eligible_cart_count'] <= 0
    ){
        wp_send_json([
            'show' => false,
            'show_progress' => false,
            'percent' => 0,
            'message' => '',
            'total' => 0,
            'minimum' => (float) $shipping_data['minimum'],
            'remaining' => 0,
            'cart_count' => WC()->cart->get_cart_contents_count(),
            'eligible_cart_count' => 0,
            'excluded_giftcard_count' => $eligible_totals['excluded_giftcard_count'],
            'excluded_giftcard_total' => $eligible_totals['excluded_giftcard_total'],
            'has_only_giftcards' => $eligible_totals['has_only_giftcards'],
            'address_source' => $address_source,
            'address' => [
                'country' => $country,
                'postcode' => $postcode,
                'city' => $city,
            ],
            'upsells' => [],
            'debug_shipping_data' => $shipping_data,
            'debug_excluded_cart_items' => $debug_excluded_cart_items,
        ]);

        return;
    } // END if

    /*
     * Minimum
     */

    $minimum =
        (float) $shipping_data['minimum'];

    /*
     * Remaining
     */

    $remaining =
        max(
            0,
            $minimum - $total
        );

/*
 * SMART UPSELLS ENGINE
 * FREE SHIPPING AND PROGRESSBAR
 * WPML COMPATIBLE
========================================================= */

if(false){

/*
 * WPML taal
 */

$current_language = 'en';

if (
    has_filter('wpml_current_language')
) {

    $current_language =
        apply_filters(
            'wpml_current_language',
            null
        );
} // END function debugLog()

/*
 * CATEGORIEN
 *
 * Food:
 * Bakmix                    59
 * Drank                     32
 * Ingeblikt fruit          204
 * Ingeblikte groente       208
 * Jellies                  172
 * Ketjap                   157
 * Koffie                    30
 * Kruidenmix                21
 * Meel- en bakproducten   1880
 * Noedels                  224
 * Olie                    2019
 * Ongebakken kroepoek       19
 * Rijst                    177
 * Sambal / saus             38
 * Snacks                    34
 * Specerijen              1857
 * Thee                      35
 *
 * Non-Food:
 * Bamboeproducten         3477
 * Diversen                3478
 * Verzorgingsartikelen    3479
 * Vormen                  3480
 */

/*
 * UPSELL RULES
 */

$upsell_rules = [

    59   => [1880,35,30,32,3480,3477],
    32   => [34,35,30],
    204  => [172],
    208  => [34],
    172  => [3480],
    157  => [21,224,2019,19,177,38,1857],
    3478 => [3477,3479,3480]
];

/*
 * Wederkerig maken
 */

foreach ($upsell_rules as $source => $targets) {

    foreach ($targets as $target) {

        if (
            !isset($upsell_rules[$target])
        ) {
            $upsell_rules[$target] = [];
        } // END foreach

        if (
            !in_array(
                $source,
                $upsell_rules[$target]
            )
        ) {

            $upsell_rules[$target][] =
                $source;
        } // END foreach
    } // END foreach
} // END foreach

/*
 * Cart categorieën ophalen
 */

$cart_category_ids = [];

foreach (
    WC()->cart->get_cart() as $cart_item
) {

    $product_id =
        $cart_item['product_id'];

    $terms =
        get_the_terms(
            $product_id,
            'product_cat'
        );

    if (
        empty($terms)
        || is_wp_error($terms)
    ) {
        continue;
    } // END if

    foreach ($terms as $term) {

        $original_id =
            apply_filters(
                'wpml_object_id',
                $term->term_id,
                'product_cat',
                true,
                'en'
            );

        if ($original_id) {

            $cart_category_ids[] =
                (int) $original_id;
        } // END if
    } // END foreach
} // END foreach

$cart_category_ids =
    array_unique(
        $cart_category_ids
    );

/*
 * Gerelateerde categorieën
 */

$target_categories = [];

foreach (
    $cart_category_ids as $category_id
) {

    if (
        empty($upsell_rules[$category_id])
    ) {
        continue;
    } // END if

    $target_categories =
        array_merge(
            $target_categories,
            $upsell_rules[$category_id]
        );
} // END foreach

$target_categories =
    array_unique(
        $target_categories
    );

/*
 * Vertalen naar huidige taal
 */

$wpml_target_categories = [];

foreach (
    $target_categories as $category_id
) {

    $translated_id =
        apply_filters(
            'wpml_object_id',
            $category_id,
            'product_cat',
            true,
            $current_language
        );

    if ($translated_id) {

        $wpml_target_categories[] =
            $translated_id;
    } // END if
} // END foreach

/*
 * Product IDs reeds in cart
 */

$exclude_ids = [];

foreach (
    WC()->cart->get_cart() as $cart_item
) {

    $exclude_ids[] =
        $cart_item['product_id'];

    if (
        !empty($cart_item['variation_id'])
    ) {

        $exclude_ids[] =
            $cart_item['variation_id'];
    } // END if
} // END foreach

/*
 * Producten ophalen
 */

$query = new WC_Product_Query([

    'status' => 'publish',

    'limit' => 30,

    'stock_status' => 'instock',

    'exclude' => $exclude_ids,

    'return' => 'objects',

    'tax_query' => [

        [
            'taxonomy' => 'product_cat',

            'field' => 'term_id',

            'terms' => $wpml_target_categories,

            'operator' => 'IN'
        ]
    ]
]);

$products =
    $query->get_products();

/*
 * Variaties toevoegen
 */

$upsell_candidates = [];

foreach ($products as $product) {

    /*
     * Simpel product
     */

    if (
        $product->is_type('simple')
    ) {

        if (
            (float) $product->get_price() <= 0.01
        ) {
            continue;
        } // END foreach

        $upsell_candidates[] =
            $product;
    } // END if

    /*
     * Variabel product
     */

    elseif (
        $product->is_type('variable')
    ) {

        $variations =
            $product->get_available_variations();

        foreach (
            $variations as $variation_data
        ) {

            $variation =
                wc_get_product(
                    $variation_data['variation_id']
                );

            if (
                !$variation
            ) {
                continue;
            } // END if

            if (
                !$variation->is_in_stock()
            ) {
                continue;
            } // END if

            if (
                (float) $variation->get_price()
                <= 0.01
            ) {
                continue;
            } // END if

            $upsell_candidates[] =
                $variation;
        } // END foreach
    }
} // END foreach

/*
 * Shuffle
 */

shuffle(
    $upsell_candidates
);

/*
 * Maximaal 15
 */

$upsell_candidates =
    array_slice(
        $upsell_candidates,
        0,
        15
    );

/*
 * Frontend array
 */

$upsells = [];

foreach (
    $upsell_candidates as $product
) {

    $image_id =
        $product->get_image_id();

    if (
        !$image_id
        && $product->get_parent_id()
    ) {

        $image_id =
            get_post_thumbnail_id(
                $product->get_parent_id()
            );
    } // END if

    $upsells[] = [

        'id' => $product->get_id(),

        'name' => $product->get_name(),

'price' => html_entity_decode(
    wp_strip_all_tags(
        wc_price(
            $product->get_price()
        )
    )
),
        'image' =>
            wp_get_attachment_image_url(
                $image_id,
                'thumbnail'
            )
    ];
} // END foreach

/*
 * Admin-managed rules override the legacy hardcoded candidates.
 * When no rules are saved, free_shipment_progressbar_get_upsells() uses the
 * same legacy category mappings as its defaults.
 */

} // END if

    /*
     * Percentage
     */

/*
 * Percentage veilig berekenen
 */

if(
    $minimum > 0
){

    $percent = min(
        100,
        ($total / $minimum) * 100
    );

}else{

    $percent = 0;
} // END else

    /*
     * Message
     */

    if(
        $remaining > 0
    ){

        $message = free_shipment_progressbar_safe_sprintf(

            __(
                'Add %s for free shipping 🚚',
                'free_shipment_progressbar'
            ),

            wc_price($remaining)
        );

    }else{

        $message =
            __('You have free shipping 🎉', 'free_shipment_progressbar');
    } // END else

    if(
        $remaining > 0
        && $shipping_saving > 0
    ){
        $message = free_shipment_progressbar_safe_sprintf(

            __(
                'Add %1$s for free shipping and save %2$s 🚚',
                'free_shipment_progressbar'
            ),

            wc_price($remaining),
            wc_price($shipping_saving)
        );
    } // END if

    $mobile_message =
        $message;

    if(
        $remaining > 0
        && $shipping_saving > 0
    ){
        $mobile_message = free_shipment_progressbar_safe_sprintf(

            __(
                '%1$s left for free shipping. Save %2$s',
                'free_shipment_progressbar'
            ),

            wc_price($remaining),
            wc_price($shipping_saving)
        );
    } // END if

    /*
     * Response
     */

wp_send_json([

    'show' => true,

    'show_progress' => true,

    'percent' => round($percent),

    'message' => html_entity_decode(
        wp_strip_all_tags($message),
        ENT_QUOTES,
        get_bloginfo('charset')
    ),

    'mobile_message' => html_entity_decode(
        wp_strip_all_tags($mobile_message),
        ENT_QUOTES,
        get_bloginfo('charset')
    ),

    'total' => $total,

    'minimum' => $minimum,

    'remaining' => $remaining,
    'shipping_saving' => $shipping_saving,
    'cart_count' => WC()->cart->get_cart_contents_count(),
    'eligible_cart_count' => $eligible_totals['eligible_cart_count'],
    'excluded_giftcard_count' => $eligible_totals['excluded_giftcard_count'],
    'excluded_giftcard_total' => $eligible_totals['excluded_giftcard_total'],
    'has_only_giftcards' => $eligible_totals['has_only_giftcards'],
    'address_source' => $address_source,
    'address' => [
        'country' => $country,
        'postcode' => $postcode,
        'city' => $city,
    ],
	'upsells'   => $upsells,

    /*
     * DEBUG
     */

    'debug_shipping_data' => $shipping_data,
    'debug_excluded_cart_items' => $debug_excluded_cart_items
]);
} // END function free_shipment_progressbar_get_free_shipping_progress()

/* =========================
   AJAX ADD TO CART
========================= */

add_action(
    'wp_ajax_free_shipment_progressbar_add_upsell_to_cart',
    'free_shipment_progressbar_add_upsell_to_cart'
);

add_action(
    'wp_ajax_nopriv_free_shipment_progressbar_add_upsell_to_cart',
    'free_shipment_progressbar_add_upsell_to_cart'
);

function free_shipment_progressbar_add_upsell_to_cart(){

    if(
        !check_ajax_referer(
            'free_shipment_progressbar_cart',
            'security',
            false
        )
    ){
        wp_send_json([
            'success' => false,
            'message' => 'Ongeldige sessie'
        ]);

        return;
    } // END if

    if(
        is_null(WC()->cart)
        && function_exists('wc_load_cart')
    ){
        wc_load_cart();
    } // END if

    if(
        !WC()->cart
    ){
        wp_send_json([
            'success' => false,
            'message' => 'Winkelwagen niet beschikbaar'
        ]);

        return;
    } // END if

    /*
     * Product ID
     */

    $product_id =
        isset($_POST['product_id'])
        ? absint($_POST['product_id'])
        : 0;

    if(
        !$product_id
    ){

        wp_send_json([
            'success' => false,
            'message' => 'Geen product ID'
        ]);

        return;

    } // END if (!$product_id)

    /*
     * Product ophalen
     */

    $product =
        wc_get_product(
            $product_id
        );

    if(
        !$product
    ){

        wp_send_json([
            'success' => false,
            'message' => 'Product niet gevonden'
        ]);

        return;

    } // END if (!$product)

    /*
     * Variatie?
     */

    $added = false;

    if(
        $product->is_type('variation')
    ){

        $added =
            WC()->cart->add_to_cart(
                $product->get_parent_id(),
                1,
                $product_id,
                $product->get_variation_attributes()
            );

    }else{

        $added =
            WC()->cart->add_to_cart(
                $product_id,
                1
            );

    } // END if variation

    /*
     * Mislukt?
     */

    if(
        !$added
    ){

        wp_send_json([
            'success' => false,
            'message' => 'Add to cart failed'
        ]);

        return;

    } // END if (!$added)

    /*
     * Totals opnieuw berekenen
     */

    WC()->cart->calculate_totals();

    /*
     * Success
     */

    wp_send_json([
        'success' => true
    ]);

} // END function free_shipment_progressbar_add_upsell_to_cart()

/* =========================
   STORE API SHIPPING FIX
========================= */

