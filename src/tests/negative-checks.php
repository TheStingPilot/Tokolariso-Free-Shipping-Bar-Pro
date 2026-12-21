<?php
/**
 * Proves the release tests can fail (2.3.1+): php tests/negative-checks.php
 *
 * Copies the plugin to a temporary folder, applies one deliberate defect per
 * case and runs the relevant test against that copy with --root. Every
 * defective copy must make its test FAIL; the unmodified copy must PASS.
 * The js-load-order check runs only when `node` is available.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$source = dirname(__DIR__);
$php = escapeshellarg(PHP_BINARY);
$node = trim((string) shell_exec(DIRECTORY_SEPARATOR === '\\' ? 'where node 2>NUL' : 'command -v node 2>/dev/null'));
$node = $node !== '' ? escapeshellarg(strtok($node, "\r\n")) : null;

function fsb_neg_copy($from, $to) {
    mkdir($to, 0777, true);
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($items as $item) {
        $target = $to . DIRECTORY_SEPARATOR . substr($item->getPathname(), strlen($from) + 1);
        $item->isDir() ? @mkdir($target, 0777, true) : copy($item->getPathname(), $target);
    }
}
function fsb_neg_remove($dir) {
    if (!is_dir($dir)) { return; }
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) { $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); }
    rmdir($dir);
}
function fsb_neg_replace($file, $search, $replace) {
    $content = file_get_contents($file);
    if (substr_count($content, $search) !== 1) {
        throw new RuntimeException('Negative check setup failed: text not found exactly once in ' . basename($file));
    }
    file_put_contents($file, str_replace($search, $replace, $content));
}
function fsb_neg_run($command) {
    exec($command . ' 2>&1', $output, $code);
    return $code;
}

$js = '/assets/js/';
$cases = [
    'unchanged copy passes all tests' => [null, ['structure', 'regression', 'order', 'js'], 0],
    'one extra space in the bar script' => [function ($r) use ($js) {
        fsb_neg_replace($r . $js . 'free-shipping-bar-6-bar.js', "function initBar() {", "function initBar()  {");
    }, ['regression'], 1],
    'one changed CSS rule' => [function ($r) {
        $file = $r . '/assets/css/free-shipping-bar.css';
        file_put_contents($file, preg_replace('/;/', ' ;', file_get_contents($file), 1));
    }, ['regression'], 1],
    'scripts 3 and 4 swapped in the load order' => [function ($r) {
        fsb_neg_replace($r . '/includes/frontend/display.php',
            "'cart-state'       => 'assets/js/free-shipping-bar-3-cart-state.js',\n            'checkout-address' => 'assets/js/free-shipping-bar-4-checkout-address.js',",
            "'checkout-address' => 'assets/js/free-shipping-bar-4-checkout-address.js',\n            'cart-state'       => 'assets/js/free-shipping-bar-3-cart-state.js',");
    }, ['order', 'regression'], 1],
    'helper no longer exported by script 2' => [function ($r) use ($js) {
        fsb_neg_replace($r . $js . 'free-shipping-bar-2-address-storage.js', '{ normalizeCartAddress, ', '{ ');
    }, ['order', 'js'], 1],
    'script 5 missing' => [function ($r) use ($js) {
        unlink($r . $js . 'free-shipping-bar-5-sydney-counter.js');
    }, ['structure', 'order'], 1],
    'module load order changed' => [function ($r) {
        fsb_neg_replace($r . '/includes/free-shipping-bar.php',
            "require_once __DIR__ . '/frontend/config.php';\nrequire_once __DIR__ . '/support.php';",
            "require_once __DIR__ . '/support.php';\nrequire_once __DIR__ . '/frontend/config.php';");
    }, ['structure'], 1],
    'empty-cart cookie guard removed (2.4.2)' => [function ($r) use ($js) {
        fsb_neg_replace($r . $js . 'free-shipping-bar-6-bar.js',
            'if (!hasCartCookie()) {', 'if (false) {');
    }, ['scheduler'], 1],
    'crawler user-agent guard reintroduced (2.4.2)' => [function ($r) {
        fsb_neg_replace($r . '/includes/frontend/display.php',
            '    $assets = free_shipment_progressbar_get_bar_assets();',
            "    if (preg_match('/bot/i', \$_SERVER['HTTP_USER_AGENT'] ?? '')) { return; }\n    \$assets = free_shipment_progressbar_get_bar_assets();");
    }, ['order'], 1],
    'scheduler state deduplication disabled' => [function ($r) use ($js) {
        fsb_neg_replace($r . $js . 'free-shipping-bar-6-bar.js',
            'loading || state.signature === lastLoadedSignature', 'loading');
    }, ['scheduler'], 1],
];
$tests = [
    'structure'  => function ($r) use ($php) { return $php . ' ' . escapeshellarg(__DIR__ . '/structure-check.php') . ' --root=' . escapeshellarg($r); },
    'regression' => function ($r) use ($php) { return $php . ' ' . escapeshellarg(__DIR__ . '/architecture-regression.php') . ' --root=' . escapeshellarg($r); },
    'order'      => function ($r) use ($php) { return $php . ' ' . escapeshellarg(__DIR__ . '/asset-order.php') . ' --root=' . escapeshellarg($r); },
    'js'         => function ($r) use ($node) { return $node ? $node . ' ' . escapeshellarg(__DIR__ . '/js-load-order.js') . ' ' . escapeshellarg($r) : null; },
    'scheduler'  => function ($r) use ($node) { return $node ? $node . ' ' . escapeshellarg(__DIR__ . '/js-scheduler.js') . ' ' . escapeshellarg($r) : null; },
];

$failures = [];
$ran = 0;
foreach ($cases as $name => [$mutate, $which, $expected_fail]) {
    $copy = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fsb-negative-' . bin2hex(random_bytes(4));
    fsb_neg_copy($source, $copy);
    // Normalise line endings so text replacements work on Windows checkouts too.
    foreach (['includes/frontend/display.php', 'includes/free-shipping-bar.php'] as $rel) {
        $file = $copy . '/' . $rel;
        file_put_contents($file, str_replace("\r\n", "\n", file_get_contents($file)));
    }
    try {
        if ($mutate) { $mutate($copy); }
        foreach ($which as $test) {
            $command = $tests[$test]($copy);
            if ($command === null) { continue; }
            $ran++;
            $failed = fsb_neg_run($command) !== 0;
            if ($failed !== (bool) $expected_fail) {
                $failures[] = $name . ': ' . $test . ($expected_fail ? ' did NOT fail' : ' failed');
            }
        }
    } finally {
        fsb_neg_remove($copy);
    }
}

if ($failures) {
    fwrite(STDERR, 'FAIL:' . PHP_EOL . ' - ' . implode(PHP_EOL . ' - ', $failures) . PHP_EOL);
    exit(1);
}
echo 'PASS: ' . (count($cases) - 1) . ' deliberate defects were all caught (' . $ran . ' test runs'
    . ($node ? '' : '; Node.js not found, JS load-order runs skipped') . ').' . PHP_EOL;
