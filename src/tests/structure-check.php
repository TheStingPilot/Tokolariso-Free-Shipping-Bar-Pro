<?php
/**
 * Structural release guard (2.2.1+).
 *
 * Replaces the 2.2.0 byte-for-byte source reconstruction. Behavior is verified by
 * architecture-regression.php; this script only guards the plugin structure that
 * WordPress and the hook registration order depend on.
 * php tests/structure-check.php [--root=<plugin directory>]
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$args = getopt('', ['root:']);
$root = rtrim($args['root'] ?? dirname(__DIR__), '/\\');
$errors = [];

function fsb_structure_read($path) {
    return str_replace("\r\n", "\n", (string) file_get_contents($path));
}

// 1. Bootstrap header and entry points.
$bootstrap = fsb_structure_read($root . '/free-shipping-and-progressbar-pro.php');
if (!preg_match('/^ \* Version: (\d+\.\d+\.\d+)$/m', $bootstrap, $version)) {
    $errors[] = 'Bootstrap version header missing or malformed.';
}
foreach ([
    "'FREE_SHIPMENT_PROGRESSBAR_PATH'",
    "'FREE_SHIPMENT_PROGRESSBAR_URL'",
    "'plugins_loaded'",
    "'free_shipment_progressbar_init'",
    "'admin_init'",
    "'free_shipment_progressbar_sync_wpml_string_source_language'",
    "'includes/admin/menu.php'",
    "'includes/admin/settings.php'",
    "'includes/free-shipping-bar.php'",
] as $needle) {
    if (strpos($bootstrap, $needle) === false) {
        $errors[] = 'Bootstrap no longer references ' . $needle . '.';
    }
}

// 2. Compatibility loader: module order determines hook registration order.
$expected_modules = [
    'frontend/config.php',
    'support.php',
    'upsell/rules.php',
    'settings-language.php',
    'catalog/visibility.php',
    'cart/giftcards.php',
    'cart/context.php',
    'upsell/selection.php',
    'shipping/thresholds.php',
    'shipping/rates.php',
    'frontend/display.php',
    'http/ajax.php',
    'integrations/store-api.php',
    'frontend/subtotals.php',
];
$loader = fsb_structure_read($root . '/includes/free-shipping-bar.php');
preg_match_all("~require_once __DIR__ \\. '/([^']+)';~", $loader, $matches);
if ($matches[1] !== $expected_modules) {
    $errors[] = 'Module loading order changed: ' . implode(', ', $matches[1]);
}

// 3. Every required file exists.
$required = array_merge(
    ['includes/admin/menu.php', 'includes/admin/settings.php', 'includes/free-shipping-bar.php'],
    array_map(function ($module) { return 'includes/' . $module; }, $expected_modules)
);
foreach ($required as $file) {
    if (!is_file($root . '/' . $file)) {
        $errors[] = 'Missing file: ' . $file;
    }
}

// 4. Every plugin-relative asset that PHP references must exist.
$php_files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/includes', FilesystemIterator::SKIP_DOTS));
foreach ($php_files as $file) {
    if (substr($file->getFilename(), -4) !== '.php') {
        continue;
    }
    $content = fsb_structure_read($file->getPathname());
    if (preg_match_all("~FREE_SHIPMENT_PROGRESSBAR_URL\\s*\\.\\s*'([^']+)'|'(assets/[^']+)'~", $content, $assets)) {
        $assets[1] = array_filter(array_merge($assets[1], $assets[2]));
        foreach ($assets[1] as $asset) {
            if (!is_file($root . '/' . ltrim($asset, '/'))) {
                $errors[] = 'Referenced asset missing: ' . $asset . ' (in ' . substr($file->getPathname(), strlen($root) + 1) . ')';
            }
        }
    }
}

if ($errors) {
    fwrite(STDERR, 'FAIL:' . PHP_EOL . ' - ' . implode(PHP_EOL . ' - ', $errors) . PHP_EOL);
    exit(1);
}

echo 'PASS: version ' . $version[1] . '; bootstrap entry points, ' . count($expected_modules)
    . ' modules in registration order, required files and referenced assets verified.' . PHP_EOL;
