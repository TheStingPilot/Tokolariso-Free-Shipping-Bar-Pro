<?php
/** Compatibility entry point. Module order preserves the 2.1.3 hook registration order. */
require_once __DIR__ . '/frontend/config.php';
require_once __DIR__ . '/support.php';
require_once __DIR__ . '/upsell/rules.php';
require_once __DIR__ . '/settings-language.php';
require_once __DIR__ . '/catalog/visibility.php';
require_once __DIR__ . '/cart/giftcards.php';
require_once __DIR__ . '/cart/context.php';
require_once __DIR__ . '/upsell/selection.php';
require_once __DIR__ . '/shipping/thresholds.php';
require_once __DIR__ . '/shipping/rates.php';
require_once __DIR__ . '/frontend/display.php';
require_once __DIR__ . '/http/ajax.php';
require_once __DIR__ . '/integrations/store-api.php';
require_once __DIR__ . '/frontend/subtotals.php';
