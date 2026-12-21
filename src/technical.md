# Technical Notes

Current plugin version: `2.4.2`

## Empty-Cart Request Guard (2.4.2)

`scheduleBarUpdate()` checks `hasCartCookie()` after the pickup and signature
checks and before `loadBar()`. The helper matches `woocommerce_items_in_cart` or
`woocommerce_cart_hash` with a non-empty value in `document.cookie`. Without
either cookie it calls `setCartCounterValue(0)` and `hideBar()`, exactly what the
`empty_cart` response branch does, and stores the signature so unchanged events
do not repeat the work. The signature already contains the cart-hash cookie, so a
later add to cart triggers one normal request. The PHP endpoint still answers
direct calls unchanged.

The 2.4.0 user-agent check in `free_shipment_progressbar_enqueue_bar_assets()` is
removed: assets no longer depend on the request agent, which keeps full-page
cache output identical for crawlers and browsers. `tests/asset-order.php` asserts
equal enqueues for all agents; `tests/negative-checks.php` fails if a user-agent
guard returns or the cookie guard is disabled.

## Central Progress Scheduler (2.4.1)

`assets/js/free-shipping-bar-6-bar.js` routes every progress trigger through
`scheduleBarUpdate(reason, delay)`. A single timer coalesces events. `loadBar(state)`
is now private transport called only by this scheduler; the unused `force` flag
and unconditional `pendingLoad` retry are removed. A canonical state signature
includes line identity/variation/quantity/prices/totals/data/extensions, coupons,
Blocks addresses/rates/totals, Classic row identity/text/quantities/totals,
cart-hash cookie, selected shipping fields, pickup, language and resolved AJAX
address/account-address mode. Unchanged successful state does not refetch.

Store subscriptions compare full signatures rather than totals alone. Mutation
triggers now use the same scheduler, as do the merged WooCommerce events, upsell
success, shipping switches and address input/change/blur. Default debounce is
300 ms, cart DOM 400 ms, upsell 500 ms and address 1200 ms. One request can run
per initialized instance; after completion changed state gets re-evaluated, and
stale responses do not update globals, emit progress events or render the bar.
Pickup hides the bar and invalidates the last successful signature so returning
to delivery refreshes. Errors do not cause unconditional retries.

Initial loading and the existing startup Store API invalidation are retained.
No backend endpoint, options or calculation changes. This is observation-based
deduplication, not cross-tab coordination, bot protection or caching of server
changes invisible to the browser. Third-party integrations need staging coverage.
`node tests/js-scheduler.js` exercises the real script with deterministic clocks
and mocked HTTP. The bar output hash intentionally uses `frontend-2.4.2.json` (2.4.1 originally);
backend and other footer observations still use `behavior-2.1.3.json` unchanged.

## Crawler Asset Loading (2.4.0, removed in 2.4.2)

Historical; see the 2.4.2 section above.


The first operation in `free_shipment_progressbar_enqueue_bar_assets()` reads
`$_SERVER['HTTP_USER_AGENT'] ?? ''` and returns for a case-insensitive match of
`/bot|spider|crawl|bingbot|googlebot|applebot|baiduspider|adsbot/i`. This runs before
the asset manifest lookup, stylesheet enqueue, six script enqueues and inline
arrow labels. The existing footer callback, hooks and script dependencies remain.

Nonmatching, empty and missing agents follow the unchanged asset path. The
separate footer config and subtotal/VAT script are unaffected. Backend AJAX,
shipping, WPML synchronization, sessions, options and response schemas are not
modified. This does not prevent direct AJAX calls or spoofed browser agents.
Broad substring matching can exclude unusual legitimate agents. Cached HTML can
bypass this PHP decision: purge existing page caches and verify bot/browser
cache separation on staging. This release adds no cache variation logic.

`tests/asset-order.php` tests 13 supplied user-agents plus a missing header against
the real enqueue function and asserts exact equality of normal enqueue arguments.
Matching agents must enqueue no styles, scripts or arrow-label snippets. These
are local test-double checks, not live crawler/browser or hosting-cache certification.

## Architecture

`free-shipping-and-progressbar-pro.php` bootstraps the plugin after WooCommerce is available and loads the admin and frontend modules.

`includes/free-shipping-bar.php` is the compatibility loader for the 14 runtime modules documented in `ARCHITECTURE.md`. It loads them in their original sequence. Public functions and callbacks are retained; 2.4.0 changed bar asset output for matching crawler user-agents; 2.4.2 removes that exception again.

`includes/admin/settings.php` contains the WooCommerce admin settings page, upsell rule editor, admin product search endpoint, WPML-aware product lookups, and debug settings.

Since 2.3.0 the bar CSS/JS live in `assets/css/free-shipping-bar.css` and six ordered footer scripts `assets/js/free-shipping-bar-1-core.js` ... `free-shipping-bar-6-bar.js`, enqueued from the `wp_footer` callback in `includes/frontend/display.php`. The `fsb_ajax` configuration (`frontend/config.php`) and the subtotal/VAT display script (`frontend/subtotals.php`) remain inline. The unused historical files in `assets/js/` were removed in 2.2.1. The historical behavior and integration notes below still apply. See `CONTRACT.md` for the current contract inventory and verification matrix.

## Architecture Regression Tests (2.2.0, updated 2.2.1)

Run `php tests/structure-check.php` and `php tests/architecture-regression.php` without WordPress or WP-CLI. The first checks bootstrap entry points, the module registration order, required files and referenced assets (it replaced the 2.2.0 byte-for-byte source reconstruction in 2.2.1). The second loads the actual plugin with test doubles and compares behavior against the captured 2.1.3 fixture, including shipping, VAT, giftcards, upsells, WPML helpers, AJAX and rendered footer hashes.

Since 2.3.1 also run `php tests/asset-order.php` (asset order, dependency chain, helper flow between scripts), `php tests/negative-checks.php` (deliberate defects must make the tests fail) and optionally `node tests/js-load-order.js`. Scripts 4-6 contain a load-time self-check that logs `[Free Shipping Bar] ... did not start. Missing helpers: ...` to the console when the load order is broken.

These tests characterize existing behavior, including intentional compatibility quirks; they do not assert that third-party integrations are correct on every installed version. Real WordPress, WooCommerce, Blocks, WPML, Sydney and WBSNG staging checks remain necessary. Existing diagnostic and standalone VAT scripts are retained unchanged.

## Free Shipping Basis

The free-shipping progress amount is intentionally not the raw WooCommerce cart total. It is the cart total for shipping-eligible merchandise only:

- regular product line subtotal plus line subtotal tax;
- excluding giftcard product purchases;
- excluding cart items that are only store-credit/voucher value.

This means a giftcard purchase cannot push a shopper over the free-delivery threshold.

The same rule is applied to shipping rates. If WooCommerce exposes a native `free_shipping` rate only because the raw cart total includes excluded giftcard value, the plugin removes that native free-shipping rate from both classic package rates and Store API shipping-rate output.

Example with a EUR 50 free-shipping threshold:

- Regular goods: EUR 25.00 including VAT
- Toko Lariso giftcard purchase: EUR 50.00
- Cart display total: EUR 75.00
- Free-shipping progress total: EUR 25.00
- Remaining for free delivery: EUR 25.00

## Giftcard Detection

The central product helper is:

```php
free_shipment_progressbar_get_giftcard_excluded_reason($product)
```

It detects known giftcard products using product type, technical metadata, and known giftcard callbacks.

Version `2.1.3` adds explicit support for Toko Lariso Giftcards:

- product type `tokolarisogiftcard`;
- cart item data key `tokolariso_giftcard`;
- related `_tokolariso_*` metadata where present.

Cart-level calculations use:

```php
free_shipment_progressbar_get_giftcard_cart_item_excluded_reason($cart_item)
free_shipment_progressbar_is_giftcard_cart_item($cart_item)
```

These cart helpers are used for:

- free-shipping progress totals;
- excluded giftcard debug data;
- source product/category collection for upsell rules.

Product-level filtering still uses `free_shipment_progressbar_is_giftcard_product()` for admin search results and upsell candidates, where no cart item data is available.

## Shipping Hooks

The plugin reads configured free-shipping thresholds through:

```php
free_shipment_progressbar_get_shipping_data($package = [])
```

The threshold logic supports native WooCommerce `free_shipping` methods and WBSNG-style rules.

The paid shipping saving shown in the bar is calculated by:

```php
free_shipment_progressbar_get_shipping_saving_amount($package = [])
```

This returns the lowest paid shipping amount including shipping tax.

When the shipping-eligible merchandise total reaches the threshold, the plugin can force matching WBSNG rates to zero through:

- `woocommerce_package_rates`
- `woocommerce_store_api_cart_shipping_rates`

Because those filters use `free_shipment_progressbar_get_shipping_eligible_cart_totals()`, giftcard purchase value is not counted.

When the shipping-eligible merchandise total is still below the threshold, `free_shipment_progressbar_should_remove_native_free_shipping()` detects the specific case where excluded giftcard value would otherwise make the raw cart total appear eligible. In that case, native WooCommerce `free_shipping` rates are removed from classic shipping packages and Store API shipping packages.

## Blocks and AJAX Flow

The frontend calls `wp_ajax_get_free_shipping_progress` / `wp_ajax_nopriv_get_free_shipping_progress`.

The response includes:

- `total`: shipping-eligible total including VAT;
- `minimum`: detected free-shipping threshold;
- `remaining`: threshold minus shipping-eligible total;
- `eligible_cart_count`;
- `excluded_giftcard_count`;
- `excluded_giftcard_total`;
- `has_only_giftcards`;
- `debug_excluded_cart_items` when debug mode is enabled.

WooCommerce Cart and Checkout Blocks are refreshed by listening to Store API/cart data changes. Classic WooCommerce cart and checkout pages use the existing jQuery event fallbacks.

## WPML

The plugin text domain is `free_shipment_progressbar`.

The plugin forces its WPML string source language to English (`en`) and translates product/category IDs to the current frontend language where possible.

Giftcard exclusion does not depend on translated product names. It uses technical product type and cart item markers, so it remains stable across languages.

## Debugging

Enable debug mode in the plugin admin page.

Useful fields in the AJAX response:

- `eligible_cart_count`: number of non-giftcard cart items counted toward free shipping.
- `excluded_giftcard_count`: number of giftcard cart items excluded.
- `excluded_giftcard_total`: excluded giftcard value including tax.
- `debug_excluded_cart_items`: excluded item list with `excluded_reason`, such as `tokolariso_giftcard_cart_item` or `tokolariso_giftcard_product_type`.

## Manual Test Scenarios

1. Add only a Toko Lariso giftcard of EUR 50 to the cart. The free-shipping progress bar should not show progress toward free delivery and `has_only_giftcards` should be true in debug mode.
2. Add regular goods of EUR 25 and a Toko Lariso giftcard of EUR 50 with a EUR 50 free-shipping threshold. The bar should show EUR 25 remaining, not free delivery.
3. Add regular goods of EUR 50 and a Toko Lariso giftcard of EUR 50. Free delivery may be shown because the regular goods alone reached the threshold.
4. Add a WPC Gift Cards product and confirm it is still excluded from progress totals.
5. Open Cart Block and Checkout Block and confirm the same progress values appear after address/shipping changes.
6. Enable debug mode and confirm `debug_excluded_cart_items` contains the giftcard line with a Toko Lariso exclusion reason.

## Diagnostic Script

Version `2.1.3` includes:

```text
tests/giftcard-shipping-diagnostics.php
```

Use it on a test site while logged in as an administrator or shop manager, or through WP-CLI:

```bash
wp eval-file wp-content/plugins/free-shipping-and-progressbar-pro/tests/giftcard-shipping-diagnostics.php
```

It reports current cart lines, giftcard exclusion reasons, eligible totals, shipping packages, calculated shipping rates, rate metadata, the paid WBSNG rate detected for the giftcard-excluded merchandise total, and the restored pro-rata shipping cost/tax breakdown for that rate.

The standalone calculator test can be run without WordPress:

```bash
php tests/pro-rata-shipping-vat-test.php
```

It tests the known cases of EUR 100.00 at 0% plus EUR 2.52293578 at 9%, and EUR 50.00 at 0% plus EUR 11.35321101 at 9%, both with EUR 6.95 shipping including VAT. Restored shipping cost and tax are rounded to store currency precision before being passed back to WooCommerce, preventing fractional-cent drift in VAT specification displays.

The frontend also includes a display-only correction for the WooCommerce VAT specification when a giftcard cart causes rounding cents to be shown against the 0% goods/tax detail rows. The correction uses the AJAX `excluded_giftcard_total` value as its source, keeps the 0% goods row equal to the excluded giftcard value, moves the rounding cent to the 0% shipping row, and leaves WooCommerce cart totals unchanged.

## Packaging

The uploadable zip must contain the plugin folder:

```text
free-shipping-and-progressbar-pro/
    assets/
        css/
        js/
    includes/
    tests/
    free-shipping-and-progressbar-pro.php
    LICENSE.md
    README.md
    technical.md
```

Do not include old release zips inside the package.
