<?php
/**
 * CLI-only characterization tests of the real plugin functions, without WP-CLI.
 * php tests/architecture-regression.php
 * --root=<directory> loads an alternative release in a separate PHP process.
 * --capture prints observations for deliberate baseline maintenance only.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

set_error_handler(static function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$args = getopt('', ['root:', 'capture']);
$root = $args['root'] ?? dirname(__DIR__);
define('ABSPATH', __DIR__ . '/');
$hooks = [];
$options = $meta = $terms = $products = [];
$wpml = false;
$nonce_valid = true;
$logged_in = false;
$zone = null;

function add_action($name, $callback, $priority = 10, $accepted = 1) {
    $GLOBALS['hooks'][] = [$name, $callback, $priority, $accepted];
}
function add_filter($name, $callback, $priority = 10, $accepted = 1) {
    add_action($name, $callback, $priority, $accepted);
}
function has_filter($name) { return $GLOBALS['wpml'] && strpos($name, 'wpml_') === 0; }
function has_action($name) { return has_filter($name); }
function apply_filters($name, $value, ...$args) {
    if (!$GLOBALS['wpml']) { return $value; }
    if ($name === 'wpml_current_language') { return 'nl'; }
    if ($name === 'wpml_element_language_code') {
        return ($args[0]['element_id'] ?? 0) >= 1000 ? 'nl' : 'en';
    }
    if ($name === 'wpml_object_id') {
        return $args[2] === 'nl' ? $value + 1000 : ($value >= 1000 ? $value - 1000 : $value);
    }
    return $value;
}
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function update_option($key, $value, $autoload = null) { $GLOBALS['options'][$key] = $value; }
function delete_option($key) { unset($GLOBALS['options'][$key]); }
function absint($value) { return abs((int) $value); }
function metadata_exists($type, $id, $key) { return array_key_exists($key, $GLOBALS['meta'][$id] ?? []); }
function get_post_meta($id, $key, $single = false) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function get_the_terms($id, $type) { return $GLOBALS['terms'][$id] ?? []; }
function is_wp_error($value) { return false; }
function wc_get_product($id) { return $GLOBALS['products'][$id] ?? null; }
function wc_get_shipping_zone($package) { return $GLOBALS['zone']; }
function wc_load_cart() {}
function wc_get_price_decimals() { return 2; }
function wc_add_number_precision($value) { return round($value * 100); }
function wc_price($value) { return 'EUR ' . number_format((float) $value, 2, '.', ''); }
function wp_strip_all_tags($value) { return strip_tags($value); }
function wp_get_attachment_image_url($id, $size) { return $id ? '/image/' . $id : false; }
function get_post_thumbnail_id($id) { return $id; }
function sanitize_text_field($value) { return trim(strip_tags($value)); }
function sanitize_key($value) { return strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', $value)); }
function wp_unslash($value) { return $value; }
function remove_accents($value) { return $value; }
function get_current_user_id() { return 0; }
function get_user_meta($id, $key, $single) { return ''; }
function is_user_logged_in() { return $GLOBALS['logged_in']; }
function current_user_can($capability) { return true; }
function is_admin() { return false; }
function is_account_page() { return false; }
function is_order_received_page() { return false; }
function get_bloginfo($key) { return 'UTF-8'; }
function __($value, $domain = '') { return $value; }
function esc_attr__($value, $domain = '') { return htmlspecialchars($value, ENT_QUOTES); }
function esc_js($value) { return addslashes($value); }
function wp_create_nonce($action) { return 'nonce-' . $action; }
function check_ajax_referer($action, $key, $die = true) { return $GLOBALS['nonce_valid']; }
function admin_url($path) { return '/wp-admin/' . $path; }
function plugin_dir_path($file) { return dirname($file) . '/'; }
function plugin_dir_url($file) { return '/wp-content/plugins/free-shipping-and-progressbar-pro/'; }
function wp_json_encode($value, $flags = 0) { return json_encode($value, $flags); }
function wp_script_is($handle, $state) { return false; }
$enqueued = ['styles' => [], 'scripts' => [], 'inline' => []];
function wp_enqueue_style($handle, $src = '', $deps = [], $ver = false, $media = 'all') {
    $GLOBALS['enqueued']['styles'][$handle] = compact('src', 'deps', 'ver');
}
function wp_enqueue_script($handle, $src = '', $deps = [], $ver = false, $in_footer = false) {
    $GLOBALS['enqueued']['scripts'][$handle] = compact('src', 'deps', 'ver', 'in_footer');
}
function wp_add_inline_script($handle, $data, $position = 'after') {
    $GLOBALS['enqueued']['inline'][$handle][$position][] = $data;
}
/**
 * 2.3.0 moved the bar CSS/JS from an inline footer block to enqueued files.
 * Rebuild the former inline block from those files (dropping wrapper lines
 * marked fsb-wrapper and resolving the label placeholders) so the delivered
 * code is compared with an explicit footer fixture. Since 2.4.1 (now 2.4.2) only the bar
 * footer has a new fixture; all backend and other footer observations use 2.1.3.
 */
function fsb_inline_equivalent_of_enqueued_bar($root) {
    $e = $GLOBALS['enqueued'];
    if (empty($e['styles']['free-shipment-progressbar-bar'])) { return ''; }
    $assets = free_shipment_progressbar_get_bar_assets();
    $read = function ($rel) use ($root) { return str_replace("\r\n", "\n", file_get_contents($root . '/' . $rel)); };
    $previous = [];
    foreach ($assets['scripts'] as $part => $rel) {
        $handle = 'free-shipment-progressbar-bar-' . $part;
        $s = $e['scripts'][$handle] ?? null;
        if (!$s || $s['deps'] !== $previous || $s['in_footer'] !== true
            || $s['src'] !== FREE_SHIPMENT_PROGRESSBAR_URL . $rel) {
            throw new RuntimeException('Bar script not enqueued as expected: ' . $handle);
        }
        $previous = [$handle];
    }
    if (!preg_match('/^window\.free_shipment_progressbar_bar_labels = (\{.*\});$/', $e['inline']['free-shipment-progressbar-bar-core']['before'][0] ?? '', $m)) {
        throw new RuntimeException('Bar labels inline script missing.');
    }
    $labels = json_decode($m[1], true);
    $js = '';
    foreach ($assets['scripts'] as $rel) {
        $content = $read($rel);
        if (substr($content, -1) === "\n") { $content = substr($content, 0, -1); }
        foreach (explode("\n", $content) as $line) {
            if (substr($line, -strlen('/* fsb-wrapper */')) === '/* fsb-wrapper */') { continue; }
            $js .= $line . "\n";
        }
    }
    foreach (['previous' => 'Previous', 'next' => 'Next'] as $key => $default) {
        $js = str_replace("\${(window.free_shipment_progressbar_bar_labels || {}).{$key} || '{$default}'}", $labels[$key], $js);
    }
    // Legacy inline envelope of the 2.2.x footer block.
    return "\n<style>\n" . $read($assets['style']) . "</style>\n\t\n<script>\n" . $js . "</script>\n\n";
}

class FsbJsonResponse extends RuntimeException {
    public $data;
    public function __construct($data) { parent::__construct(); $this->data = $data; }
}
function wp_send_json($data) { throw new FsbJsonResponse($data); }
function wp_send_json_error() { wp_send_json(['success' => false]); }
function fsb_response($callback) {
    try { $callback(); } catch (FsbJsonResponse $response) { return $response->data; }
    throw new RuntimeException('Endpoint did not send a JSON response.');
}

class WooCommerce {}
class WC_AJAX { public static function get_endpoint($name) { return '/wc-ajax/' . $name; } }
class WC_Tax {
    public static function get_shipping_tax_rates($class = '') {
        $rate = $class === 'high' ? 21 : 9;
        return [$rate => ['rate' => $rate]];
    }
}
class FsbProduct {
    public $id, $type, $parent, $price, $stock, $name, $children, $tax_class;
    public function __construct($id, $type = 'simple', $parent = 0, $price = 5, $stock = true, $name = 'Product', $children = [], $tax_class = '') {
        foreach (get_defined_vars() as $key => $value) { $this->$key = $value; }
    }
    public function get_id() { return $this->id; }
    public function get_type() { return $this->type; }
    public function get_parent_id() { return $this->parent; }
    public function get_price() { return $this->price; }
    public function is_in_stock() { return $this->stock; }
    public function get_name() { return $this->name; }
    public function get_sku() { return 'SKU' . $this->id; }
    public function get_slug() { return strtolower(str_replace(' ', '-', $this->name)); }
    public function get_image_id() { return $this->id; }
    public function is_type($type) { return $this->type === $type; }
    public function get_children() { return $this->children; }
    public function is_taxable() { return !in_array($this->type, ['tokolarisogiftcard', 'wxgiftcard'], true); }
    public function get_tax_class() { return $this->tax_class; }
    public function get_variation_attributes() { return ['attribute_size' => 'small']; }
}
class WC_Product_Query {
    private $args;
    public function __construct($args) { $this->args = $args; }
    public function get_products() {
        $args = $this->args;
        $result = [];
        foreach ($GLOBALS['products'] as $id => $product) {
            if (in_array($id, $args['exclude'] ?? [], true) || $product->is_type('variation')) { continue; }
            $wanted = $args['tax_query'][0]['terms'] ?? [];
            $categories = array_map(static function ($term) { return $term->term_id; }, $GLOBALS['terms'][$id] ?? []);
            if ($wanted && !array_intersect($wanted, $categories)) { continue; }
            $result[] = $product;
        }
        return array_slice($result, 0, $args['limit']);
    }
}
class FsbCart {
    public $items = [], $added = [], $calculations = 0;
    public function get_cart() { return $this->items; }
    public function is_empty() { return !$this->items; }
    public function get_cart_contents_count() { return array_sum(array_column($this->items, 'quantity')); }
    public function get_shipping_packages() { return [['destination' => ['country' => 'NL'], 'contents' => $this->items]]; }
    public function add_to_cart(...$args) { $this->added[] = $args; return true; }
    public function calculate_totals() { $this->calculations++; }
}
class FsbShipping {
    public function calculate_shipping($packages) {
        return [['rates' => [new WC_Shipping_Rate('wbsng', 6.376146789, [9 => 0.573853211])]]];
    }
}
class FsbZone {
    public $methods;
    public function __construct($methods) { $this->methods = $methods; }
    public function get_shipping_methods($enabled) { return $this->methods; }
}
class WC_Shipping_Rate {
    public $method_id, $cost, $taxes, $label, $meta = [];
    public function __construct($method_id, $cost = 0, $taxes = [], $label = 'Delivery (Gratis)') {
        $this->method_id = $method_id; $this->cost = $cost; $this->taxes = $taxes; $this->label = $label;
    }
    public function get_method_id() { return $this->method_id; }
    public function get_cost() { return $this->cost; }
    public function get_taxes() { return $this->taxes; }
    public function get_label() { return $this->label; }
    public function set_cost($value) { $this->cost = $value; }
    public function set_taxes($value) { $this->taxes = $value; }
    public function set_label($value) { $this->label = $value; }
    public function add_meta_data($key, $value, $unique) { $this->meta[$key] = $value; }
}
$wc = new class {
    public $cart, $customer = null;
    public function shipping() { return new FsbShipping(); }
};
$wc->cart = new FsbCart();
function WC() { return $GLOBALS['wc']; }
function fsb_line($product, $net, $tax = 0, $quantity = 1, $extra = []) {
    return array_merge([
        'data' => $product, 'product_id' => $product->get_parent_id() ?: $product->get_id(),
        'variation_id' => $product->is_type('variation') ? $product->get_id() : 0,
        'quantity' => $quantity, 'line_subtotal' => $net, 'line_subtotal_tax' => $tax,
        'line_total' => $net / 2, 'line_tax' => $tax / 2,
    ], $extra);
}
function fsb_shipping_methods($minimum = 45) {
    return [
        (object) ['id' => 'free_shipping', 'instance_id' => 1, 'enabled' => 'yes', 'min_amount' => $minimum, 'title' => 'Native'],
        (object) ['id' => 'wbsng', 'instance_id' => 2, 'enabled' => 'yes', 'title' => 'WBSNG'],
    ];
}

require $root . '/free-shipping-and-progressbar-pro.php';
free_shipment_progressbar_init();
$observed = [];
$observed['hooks'] = array_map(static function ($hook) {
    return [$hook[0], is_string($hook[1]) ? $hook[1] : 'Closure', $hook[2], $hook[3]];
}, $hooks);
$observed['default_rules'] = free_shipment_progressbar_get_upsell_rules();
$observed['normalized_rules'] = free_shipment_progressbar_normalize_upsell_rules([
    ['source_categories' => '3,3;4|0', 'target_products' => [2, -7], 'priority' => 8],
    ['source_categories' => [], 'target_categories' => [38]],
    ['source_products' => [5], 'enabled' => false, 'priority' => 9],
    'invalid',
]);
foreach ([0, 1, 5, 30, 400] as $interval) {
    $options['free_shipment_progressbar_carousel_interval'] = $interval;
    $observed['intervals'][$interval] = free_shipment_progressbar_get_carousel_interval_seconds();
}
unset($options['free_shipment_progressbar_carousel_interval']);
$observed['format'] = free_shipment_progressbar_safe_sprintf('100% %2$s %1$s %s', 'one', 'two');

foreach (['simple', 'tokolarisogiftcard', 'wxgiftcard', 'wpc_gift_card', 'giftcard', 'gift_card', 'wgm_gift_card', 'pw-gift-card', 'yith_gift_card'] as $type) {
    $observed['giftcard_types'][$type] = free_shipment_progressbar_get_giftcard_excluded_reason(new FsbProduct(10, $type));
}
foreach (['_wpcgc_amounts', '_wpcgc_header_images', '_wpcgc_allow_custom', '_wpcgc_individual_use', '_wpcgc_allow_upload', '_wpcgc_custom_min', '_wpcgc_custom_max', '_wpcgc_expires_days'] as $key) {
    $meta = [10 => [$key => '']];
    $observed['giftcard_meta'][$key] = free_shipment_progressbar_get_giftcard_excluded_reason(new FsbProduct(11, 'variation', 10));
}
$meta = [10 => ['_tokolariso_is_giftcard' => 'yes']];
$observed['legacy_meta'] = free_shipment_progressbar_get_giftcard_excluded_reason(new FsbProduct(10));
$meta = [];
$observed['name_not_marker'] = free_shipment_progressbar_get_giftcard_excluded_reason(new FsbProduct(10, 'simple', 0, 5, true, 'Gift card Cadeaukaart'));
$observed['cart_marker'] = free_shipment_progressbar_get_giftcard_cart_item_excluded_reason(['tokolariso_giftcard' => ['amount' => 50]]);
$observed['invalid_marker'] = free_shipment_progressbar_get_giftcard_cart_item_excluded_reason(['tokolariso_giftcard' => 'yes']);

$normal = new FsbProduct(1);
$gift = new FsbProduct(2, 'tokolarisogiftcard');
$options['wbsng_2_config'] = ['methods' => [['rules' => [
    ['price' => ['max' => 44.99], 'charge' => ['base' => '6,376146789']],
    ['price' => ['min' => 45]],
]]]];
$zone = new FsbZone(fsb_shipping_methods());
$carts = [
    'empty' => [],
    'gift_only' => [fsb_line($gift, 100)],
    'normal' => [fsb_line($normal, 2.52293578, 0.22706422)],
    'mixed' => [fsb_line($normal, 2.52293578, 0.22706422), fsb_line($gift, 100)],
    'mixed_discount' => [fsb_line($normal, 11.35321101, 1.02178899, 6), fsb_line($gift, 50)],
    'at_threshold' => [fsb_line($normal, 45), fsb_line($gift, 50)],
    'below_threshold' => [fsb_line($normal, 44.99), fsb_line($gift, 50)],
    'above_threshold' => [fsb_line($normal, 45.01), fsb_line($gift, 50)],
    'high_tax' => [fsb_line(new FsbProduct(3, 'simple', 0, 5, true, 'High', [], 'high'), 10, 2.1), fsb_line($gift, 50)],
];
foreach ($carts as $name => $items) {
    $wc->cart->items = $items;
    $observed['cart'][$name]['totals'] = free_shipment_progressbar_get_shipping_eligible_cart_totals();
    $observed['cart'][$name]['vat'] = free_shipment_progressbar_calculate_restored_shipping_breakdown(6.376146789);
    $observed['cart'][$name]['packages'] = free_shipment_progressbar_adjust_shipping_package_contents_cost($wc->cart->get_shipping_packages());
    $observed['cart'][$name]['classic_rates'] = free_shipment_progressbar_force_wbsng_free_shipping([
        'free_shipping:1' => new WC_Shipping_Rate('free_shipping'),
        'wbsng:2' => new WC_Shipping_Rate('wbsng'),
        'local_pickup:3' => new WC_Shipping_Rate('local_pickup'),
    ], ['destination' => ['country' => 'NL']]);
    $observed['cart'][$name]['store_rates'] = free_shipment_progressbar_fix_store_api_shipping_rates([
        ['shipping_rates' => array_map(static function ($id) {
            return ['rate_id' => $id . ':1', 'method_id' => $id, 'price' => '0', 'taxes' => [], 'name' => 'Delivery (Gratis)',
                'prices' => ['price' => '0', 'raw_prices' => ['price' => 0, 'precision' => 6]]];
        }, ['free_shipping', 'wbsng', 'local_pickup'])],
    ], $wc->cart);
    $options['free_shipment_progressbar_debug'] = 'no';
    $_GET = [];
    $observed['cart'][$name]['ajax'] = fsb_response('free_shipment_progressbar_get_free_shipping_progress');
}
$wc->cart->items = $carts['mixed'];
$options['free_shipment_progressbar_debug'] = 'yes';
$observed['debug_exclusions'] = free_shipment_progressbar_get_debug_excluded_cart_items();
$options['free_shipment_progressbar_debug'] = 'no';
foreach ([null, new FsbZone([]), new FsbZone(fsb_shipping_methods(60))] as $index => $test_zone) {
    $zone = $test_zone;
    $observed['zones'][$index] = free_shipment_progressbar_get_shipping_data();
}
$zone = new FsbZone(fsb_shipping_methods());
foreach (['', 'EUR 6,95', '1.234,56', '-', 0, '0.0'] as $value) {
    $observed['amounts'][(string) $value] = free_shipment_progressbar_parse_shipping_amount($value);
}
foreach ([44.99, 45, 45.01] as $value) {
    $observed['rule_boundaries'][(string) $value] = free_shipment_progressbar_wbsng_rule_matches_total(['price' => ['min' => 45, 'max' => 45]], $value);
}
$observed['paid_fallback'] = free_shipment_progressbar_get_wbsng_paid_rate_for_total([], 99);

$products = [
    10 => new FsbProduct(10, 'simple', 0, 5, true, 'Zulu'),
    11 => new FsbProduct(11, 'simple', 0, 5, true, 'Alpha'),
    12 => new FsbProduct(12, 'wxgiftcard'),
    13 => new FsbProduct(13, 'simple', 0, 0.01),
    14 => new FsbProduct(14, 'simple', 0, 5, false),
    15 => new FsbProduct(15),
    16 => new FsbProduct(16, 'variable', 0, 5, true, 'Variable', [17]),
    17 => new FsbProduct(17, 'variation', 16, 5, true, 'Sauce (small / large) - small'),
];
$meta = [15 => ['_pos_visibility' => 'pos_only']];
$terms = [1 => [(object) ['term_id' => 59]], 10 => [(object) ['term_id' => 35]], 11 => [(object) ['term_id' => 35]]];
$observed['upsells']['defaults'] = free_shipment_progressbar_get_upsells();
$options['free_shipment_progressbar_upsell_rules'] = [
    ['source_products' => [1], 'target_products' => [10, 11, 12, 13, 14, 15, 16], 'priority' => 100],
    ['source_categories' => [59], 'target_products' => [10], 'priority' => 200],
];
$observed['upsells']['priorities_variations'] = free_shipment_progressbar_get_upsells();
$observed['upsells']['limit'] = free_shipment_progressbar_get_upsells(1);
$options['free_shipment_progressbar_upsell_rules'] = [['source_products' => [999], 'target_products' => [10]]];
$observed['upsells']['fallback'] = free_shipment_progressbar_get_upsells();
$wc->cart->items = $carts['gift_only'];
$observed['upsells']['gift_only'] = free_shipment_progressbar_get_upsells();
$wc->cart->items = $carts['mixed'];
$wpml = true;
$observed['wpml']['context'] = free_shipment_progressbar_get_cart_context();
$observed['wpml']['language'] = free_shipment_progressbar_get_current_language();
$observed['wpml']['admin_en'] = free_shipment_progressbar_admin_product_has_language($normal, 'en');
$observed['wpml']['admin_nl'] = free_shipment_progressbar_admin_product_has_language($normal, 'nl');
$_REQUEST = ['lang' => 'it'];
$observed['wpml']['requested'] = free_shipment_progressbar_admin_get_requested_product_language();
$wpml = false;
$observed['admin_search_tokens'] = [
    free_shipment_progressbar_admin_product_matches_search(new FsbProduct(90, 'simple', 0, 5, true, 'Tjing Tjau balm'), 'tiger balsem'),
    free_shipment_progressbar_admin_product_matches_search($normal, 'missing token'),
];
$_GET = ['country' => 'BE', 'postcode' => '1000', 'city' => 'Brussels'];
$nonce_valid = false;
$observed['ajax_stale_progress_nonce'] = fsb_response('free_shipment_progressbar_get_free_shipping_progress');
$observed['ajax_invalid_write_nonce'] = fsb_response('free_shipment_progressbar_add_upsell_to_cart');
$nonce_valid = true;
$_POST = ['product_id' => 17];
$observed['ajax_variation_add'] = fsb_response('free_shipment_progressbar_add_upsell_to_cart');
$observed['added_arguments'] = $wc->cart->added;
$observed['recalculations'] = $wc->cart->calculations;

$wc->cart = null;
$observed['no_cart']['totals'] = free_shipment_progressbar_get_shipping_eligible_cart_totals();
$observed['no_cart']['ajax'] = fsb_response('free_shipment_progressbar_get_free_shipping_progress');
foreach ($hooks as $index => $hook) {
    if ($hook[0] !== 'wp_footer') { continue; }
    ob_start();
    $enqueued = ['styles' => [], 'scripts' => [], 'inline' => []];
    $hook[1]();
    $html = str_replace("\r\n", "\n", ob_get_clean()) . fsb_inline_equivalent_of_enqueued_bar($root);
    $observed['footer'][$index] = ['bytes' => strlen($html), 'sha256' => hash('sha256', $html)];
}

// Normalize objects and floating-point serialization exactly as the fixture.
$json = json_encode($observed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
if (isset($args['capture'])) {
    echo $json . PHP_EOL;
    exit(0);
}
$expected = json_decode(file_get_contents(__DIR__ . '/fixtures/behavior-2.1.3.json'), true, 512, JSON_THROW_ON_ERROR);
$frontend = json_decode(file_get_contents(__DIR__ . '/fixtures/frontend-2.4.2.json'), true, 512, JSON_THROW_ON_ERROR);
$expected['footer'][9] = $frontend['bar_footer'];
$actual = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
// Independent money checks supplement the differential baseline.
foreach (['normal' => [6.38, 0.57], 'mixed' => [6.94, 0.01], 'mixed_discount' => [6.84, 0.11]] as $name => $money) {
    $vat = $actual['cart'][$name]['vat'];
    if (abs($vat['cost'] - $money[0]) > 0.000001
        || abs(array_sum($vat['taxes']) - $money[1]) > 0.000001
        || abs($vat['total'] - 6.95) > 0.000001) {
        throw new RuntimeException('Independent shipping VAT check failed: ' . $name);
    }
}
$failed = [];
foreach (array_unique(array_merge(array_keys($expected), array_keys($actual))) as $key) {
    if (($expected[$key] ?? null) !== ($actual[$key] ?? null)) { $failed[] = $key; }
}
if ($failed) {
    fwrite(STDERR, 'FAIL: ' . implode(', ', $failed) . PHP_EOL);
    exit(1);
}
echo 'PASS: ' . count($actual) . ' characterization groups; backend/other footers match 2.1.3, bar footer matches 2.4.2.' . PHP_EOL;
