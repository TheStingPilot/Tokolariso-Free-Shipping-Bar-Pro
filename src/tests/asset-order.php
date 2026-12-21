<?php
/**
 * Explicit check of the bar asset loading contract (2.3.1+).
 * php tests/asset-order.php [--root=<plugin directory>]
 *
 * 1. The stylesheet and the six scripts are enqueued in the documented order,
 *    each script depending on exactly the previous one, in the footer.
 * 2. The translated arrow labels are added before the first script.
 * 3. Every helper a script imports from window.free_shipment_progressbar_bar is
 *    exported by an EARLIER script, the self-check names the right source file,
 *    and the last script removes the temporary namespace again.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$args = getopt('', ['root:']);
$root = rtrim($args['root'] ?? dirname(__DIR__), '/\\');
$errors = [];

define('ABSPATH', $root . '/');
define('FREE_SHIPMENT_PROGRESSBAR_PATH', $root . '/');
define('FREE_SHIPMENT_PROGRESSBAR_URL', '/wp-content/plugins/free-shipping-and-progressbar-pro/');

$enqueued = ['styles' => [], 'scripts' => [], 'inline' => []];
function add_action(...$args) {}
function add_filter(...$args) {}
function is_admin() { return false; }
function is_order_received_page() { return false; }
function esc_attr__($value, $domain = '') { return htmlspecialchars($value, ENT_QUOTES); }
function wp_json_encode($value, $flags = 0) { return json_encode($value, $flags); }
function wp_enqueue_style($handle, $src = '', $deps = [], $ver = false, $media = 'all') {
    $GLOBALS['enqueued']['styles'][$handle] = compact('src', 'deps', 'ver');
}
function wp_enqueue_script($handle, $src = '', $deps = [], $ver = false, $in_footer = false) {
    $GLOBALS['enqueued']['scripts'][$handle] = compact('src', 'deps', 'ver', 'in_footer');
}
function wp_add_inline_script($handle, $data, $position = 'after') {
    $GLOBALS['enqueued']['inline'][$handle][$position][] = $data;
}

require $root . '/includes/frontend/display.php';
unset($_SERVER['HTTP_USER_AGENT']);
free_shipment_progressbar_enqueue_bar_assets();

$expected_parts = ['core', 'address-storage', 'cart-state', 'checkout-address', 'sydney-counter', 'bar'];
$prefix = 'free-shipment-progressbar-bar-';

// 1. Order, dependency chain, footer placement, file names.
$actual_parts = array_map(function ($handle) use ($prefix) {
    return strpos($handle, $prefix) === 0 ? substr($handle, strlen($prefix)) : $handle;
}, array_keys($enqueued['scripts']));
if ($actual_parts !== $expected_parts) {
    $errors[] = "Script order differs.\n     Expected: " . implode(', ', $expected_parts)
        . "\n     Actual:   " . implode(', ', $actual_parts);
}
$assets = free_shipment_progressbar_get_bar_assets();
$previous = [];
foreach ($expected_parts as $number => $part) {
    $handle = $prefix . $part;
    $script = $enqueued['scripts'][$handle] ?? null;
    if (!$script) {
        $errors[] = 'Script not enqueued: ' . $handle;
        continue;
    }
    if ($script['deps'] !== $previous) {
        $errors[] = $handle . ' must depend on [' . implode(', ', $previous) . '], has [' . implode(', ', $script['deps']) . '].';
    }
    if ($script['in_footer'] !== true) {
        $errors[] = $handle . ' must load in the footer.';
    }
    $file = 'assets/js/free-shipping-bar-' . ($number + 1) . '-' . $part . '.js';
    if ($script['src'] !== FREE_SHIPMENT_PROGRESSBAR_URL . $file) {
        $errors[] = $handle . ' must load ' . $file . ', loads ' . $script['src'] . '.';
    }
    if (!is_file($root . '/' . $file)) {
        $errors[] = 'Missing file: ' . $file;
    }
    $previous = [$handle];
}
if (empty($enqueued['styles']['free-shipment-progressbar-bar'])) {
    $errors[] = 'Stylesheet free-shipment-progressbar-bar not enqueued.';
}

// 2. Labels before the first script.
$labels = $enqueued['inline'][$prefix . 'core']['before'][0] ?? '';
if (!preg_match('/^window\.free_shipment_progressbar_bar_labels = \{.*"previous".*"next".*\};$/', $labels)) {
    $errors[] = 'Arrow labels must be added before ' . $prefix . 'core.';
}

// 3. Namespace chain between the files.
$marker = '/* fsb-wrapper */';
$ns = 'window.free_shipment_progressbar_bar';
$exported_by = [];
foreach (array_values($assets['scripts']) as $index => $rel) {
    $name = basename($rel);
    $content = str_replace("\r\n", "\n", (string) @file_get_contents($root . '/' . $rel));
    $imports = $from = $exports = [];
    $deletes = false;
    foreach (explode("\n", $content) as $line) {
        if (substr($line, -strlen($marker)) !== $marker) { continue; }
        if (preg_match('/^const __fsbNs = .*const __fsbFrom = (\{.*?\}); /', $line, $m)) {
            $from = json_decode($m[1], true) ?: [];
        }
        if (preg_match('/^const \{ (.*) \} = __fsbNs;/', $line, $m)) {
            $imports = explode(', ', $m[1]);
            $deletes = strpos($line, 'delete ' . $ns . ';') !== false;
        }
        if (preg_match('/^Object\.assign\(' . preg_quote($ns, '/') . ' = ' . preg_quote($ns, '/') . ' \|\| \{\}, \{ (.*) \}\);/', $line, $m)) {
            $exports = explode(', ', $m[1]);
        }
    }
    if ($imports && array_keys($from) !== $imports) {
        $errors[] = $name . ': self-check list differs from imports.';
    }
    foreach ($imports as $helper) {
        if (!isset($exported_by[$helper])) {
            $errors[] = $name . ' imports ' . $helper . ', which no earlier script exports.';
        } elseif (($from[$helper] ?? '') !== $exported_by[$helper]) {
            $errors[] = $name . ': self-check says ' . $helper . ' comes from ' . ($from[$helper] ?? '?') . ', it comes from ' . $exported_by[$helper] . '.';
        }
    }
    foreach ($exports as $helper) {
        $exported_by[$helper] = $name;
    }
    $is_last = $index === count($assets['scripts']) - 1;
    if ($is_last && !$deletes) {
        $errors[] = $name . ' must delete ' . $ns . ' after importing.';
    }
    if (!$is_last && $deletes) {
        $errors[] = $name . ' deletes ' . $ns . ' too early.';
    }
}

// 4. Since 2.4.2 the user-agent never changes the assets (cache-safe): every agent,
//    crawlers included, and a missing header receive exactly the normal assets.
$normal_assets = $enqueued;
$agents = [
    'Baiduspider' => true,
    'Baiduspider-render' => true,
    'Mozilla/5.0 (compatible; bingbot/2.0)' => true,
    'Mozilla/5.0 (Applebot/0.1)' => true,
    'Mozilla/5.0 (compatible; Googlebot/2.1)' => true,
    'AdsBot-Google (+http://www.google.com/adsbot.html)' => true,
    'ExampleCrawler/1.0' => true,
    'EXAMPLESPIDER/1.0' => true,
    'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0.0.0 Safari/537.36' => false,
    'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0' => false,
    'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Version/18.0 Mobile/15E148 Safari/604.1' => false,
    'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/131.0.0.0 Mobile Safari/537.36' => false,
    '' => false,
];
foreach (array_keys($agents) as $agent) {
    $_SERVER['HTTP_USER_AGENT'] = $agent;
    $enqueued = ['styles' => [], 'scripts' => [], 'inline' => []];
    free_shipment_progressbar_enqueue_bar_assets();
    if ($enqueued !== $normal_assets) {
        $errors[] = 'Unexpected assets for user-agent: ' . ($agent ?: '(empty)');
    }
}
unset($_SERVER['HTTP_USER_AGENT']);
$enqueued = ['styles' => [], 'scripts' => [], 'inline' => []];
free_shipment_progressbar_enqueue_bar_assets();
if ($enqueued !== $normal_assets) {
    $errors[] = 'Missing user-agent must retain normal assets.';
}

if ($errors) {
    fwrite(STDERR, 'FAIL:' . PHP_EOL . ' - ' . implode(PHP_EOL . ' - ', $errors) . PHP_EOL);
    exit(1);
}
echo 'PASS: stylesheet, 6 scripts in order with dependency chain, labels, and '
    . count($exported_by) . ' helpers passed only from earlier to later scripts; '
    . count($agents) . ' user-agents plus missing header all receive the same assets.' . PHP_EOL;
