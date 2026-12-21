# Free Shipping and Progressbar PRO

Technical documentation for the WooCommerce plugin **Free Shipping and Progressbar PRO**.

Current plugin version: `2.4.2`

## Release 2.4.2: Empty-Cart Request Guard

The progress scheduler no longer calls the `get_free_shipping_progress` endpoint
when the browser carries neither the `woocommerce_items_in_cart` nor the
`woocommerce_cart_hash` cookie. WooCommerce sets these cookies as soon as the
session cart has items and removes them when it is emptied, so without them the
endpoint can only answer `empty_cart`. The scheduler applies that answer locally
(cart counter 0, bar hidden) and stores the state signature. When a cookie
appears later, for example after add to cart, the signature changes and the bar
loads exactly once as before. Carts with items, the cart page, checkout,
pickup handling and the PHP handler are unchanged.

Effect: visitors with an empty cart, and crawlers, no longer cause an uncached
`admin-ajax.php` request on every page view. On shared hosting with a low
database connection limit this removes most progress requests.

The 2.4.0 crawler user-agent guard is removed. Full-page caches (for example
WP-Optimize) store one HTML copy for crawlers and browsers alike; a crawler that
generated a page first left it without the bar for every visitor until the cache
expired. Crawlers carry no WooCommerce cart cookies, so the new guard already
keeps them away from the endpoint while the cached HTML stays the same for all
agents. Purge the page cache after deploying.

Tests: `tests/js-scheduler.js` adds five empty-cart scenarios (no cookies, unrelated
cookies, add to cart after an empty start, a single `items_in_cart` cookie,
emptying the cart); `tests/asset-order.php` now requires identical assets for all
13 agents and a missing header; `tests/negative-checks.php` adds two defects
(guard removed, user-agent guard reintroduced). The bar-footer fixture is
`tests/fixtures/frontend-2.4.2.json`; backend and other footers still match 2.1.3.

## Release 2.4.1: State-Aware Progress Scheduler

All progress refresh triggers now use one trailing debounce (default 300 ms;
cart DOM changes 400 ms, upsell success 500 ms, address edits 1200 ms). Duplicate
WooCommerce refresh event handlers are merged. A successful response is reused
while the observed cart/address/shipping/language state remains unchanged.
There is still one initial request; reliable empty-cart startup suppression is
not part of this release. The existing startup Blocks-store invalidation remains.

The signature includes Blocks product/variation IDs, quantities, line prices and
totals, item data/extensions, coupons, addresses and shipping rates, plus Classic
cart DOM rows/totals, selected shipping methods, the WooCommerce cart-hash cookie,
pickup state and document language. Products with equal totals are not treated
as identical. Third-party changes invisible to these inputs cannot be detected
without an observable update. No PHP handler, calculation or response is changed.

Only one progress request runs per bar instance. Updates during a request are
re-evaluated after completion; obsolete responses are not published. Returning
from pickup to delivery refreshes the hidden bar. Failed requests do not start a
retry loop and can be retried by a subsequent trigger. No shared cart response
cache, new setting or migration is introduced. The 2.4.0 crawler guard is retained.

Run `node tests/js-scheduler.js` for deterministic scenarios using the real bar
script and fake browser/timers/network. This does not replace live Classic,
Blocks, WPML, Sydney and WP-Optimize staging checks. Existing backend fixtures
stay on 2.1.3; only the intentionally changed bar-footer hash uses a 2.4.1 fixture.

## Release 2.4.0: Crawler Asset Guard

`free_shipment_progressbar_enqueue_bar_assets()` in `includes/frontend/display.php`
now checks `HTTP_USER_AGENT` before enqueuing any bar assets. Matching is
case-insensitive, using `/bot|spider|crawl|bingbot|googlebot|applebot|baiduspider|adsbot/i`.
Recognized crawlers receive neither the bar stylesheet, its six scripts nor the
inline arrow labels from this function, preventing those scripts from initiating
the progress AJAX request on freshly generated pages. Normal browser user-agents,
empty headers and missing headers retain the existing asset loading behavior.

The AJAX handler, shipping calculations, upsell rules, giftcard handling, WPML
integration, options and database schema are unchanged. The separate inline
`fsb_ajax` configuration and subtotal/VAT display script remain unchanged too.
No migration or new setting is required.

This is a user-agent loading guard, not endpoint protection or verified bot
identification: spoofed agents and direct AJAX requests are not blocked, and
unusual visitor agents containing a matching substring are excluded. Purge old
page caches when deploying. Full-page caching must keep bot/browser variants
separate or avoid sharing these pages; otherwise a bot may receive cached scripts
or a browser may receive HTML without the bar. No cache variation is configured
by this release. Real browser and hosting cache behavior must be checked on staging.

`php tests/asset-order.php` now also checks 13 bot/browser/empty user-agents plus
a missing header. The existing release checks below remain applicable.

## Maintenance Release 2.3.1

No functional changes; adds observability and stronger release tests for the 2.3.0 asset split.

- Browser self-check: scripts 4, 5 and 6 verify on load that every helper they need
  from earlier scripts is present. If not, they log one console error naming the
  missing helpers and the file each should come from, and do not start (before, a
  wrong load order surfaced as an unspecific TypeError or later as a missing function).
- `tests/asset-order.php`: explicit check of stylesheet, script order, dependency
  chain, footer placement, labels, and that helpers only flow from earlier to later
  scripts. Prints expected vs actual order on failure.
- `tests/negative-checks.php`: copies the plugin to a temporary folder, introduces
  six deliberate defects and requires the tests to fail on each (and pass unchanged).
- `tests/js-load-order.js` (optional, Node.js): loads the six scripts in a minimal
  fake browser; normal order must start cleanly, broken orders must be reported.

Run all checks:

```bash
php tests/structure-check.php
php tests/architecture-regression.php
php tests/asset-order.php
php tests/negative-checks.php
php tests/pro-rata-shipping-vat-test.php
node tests/js-load-order.js   # optional
```

## Release 2.3.0

The bar CSS and JavaScript are no longer printed inline by `includes/frontend/display.php`
(2,938 lines, now 93). They are enqueued as one stylesheet and six scripts, loaded in
the footer in this order (each script depends on the previous one):

- `assets/css/free-shipping-bar.css` (handle `free-shipment-progressbar-bar`)
- `assets/js/free-shipping-bar-1-core.js`: debug flag, logging, HTML/image escaping, hiding the bar
- `assets/js/free-shipping-bar-2-address-storage.js`: per-visitor cart address in sessionStorage
- `assets/js/free-shipping-bar-3-cart-state.js`: cart item counts and Blocks cart data
- `assets/js/free-shipping-bar-4-checkout-address.js`: address from the Blocks store or checkout fields
- `assets/js/free-shipping-bar-5-sydney-counter.js`: Sydney cart counter synchronisation
- `assets/js/free-shipping-bar-6-bar.js`: bar, upsell carousel, AJAX loading, cart/checkout observers

The code itself is unchanged: concatenating the files (without the lines marked
`/* fsb-wrapper */`) reproduces the 2.1.3 inline block byte for byte, which
`tests/architecture-regression.php` checks against the 2.1.3 footer fixture.
The wrapper lines pass helper functions between the files through a temporary
`window.free_shipment_progressbar_bar` object that the last script deletes again.
The translated arrow labels are passed in `window.free_shipment_progressbar_bar_labels`.
Files are versioned by modification time for cache busting. The subtotal/VAT display
script (`includes/frontend/subtotals.php`) and the `fsb_ajax` configuration remain inline.

## Maintenance Release 2.2.1

Cleanup release on top of 2.2.0. Runtime code, hooks, options, AJAX responses and
frontend output are unchanged.

- Removed the unused historical files in `assets/js/`. They were never enqueued;
  the active frontend is the inline code in `includes/frontend/`.
- Replaced the byte-for-byte source reconstruction test (`tests/source-integrity.php`
  and `tests/fixtures/source-2.1.3.json`) with `tests/structure-check.php`, so
  module code can be refactored in later releases while behavior stays guarded by
  `tests/architecture-regression.php`.

## Maintenance Release 2.2.0

This release separates the existing runtime into responsibility-based PHP modules.
The public function names, hook order, option formats, shipping calculations, AJAX
responses and active inline frontend implementation are preserved. No migration
is required. `includes/free-shipping-bar.php` remains the compatibility entry point.

See `ARCHITECTURE.md` for module ownership, risks and the phased roadmap, and
`CONTRACT.md` for the external contracts and compatibility matrix. Earlier file
structure descriptions below describe the legacy layout; the compatibility entry
point now loads the modules listed in `ARCHITECTURE.md`.

Run the new tests without WordPress or WP-CLI:

```bash
php tests/structure-check.php
php tests/architecture-regression.php
php tests/pro-rata-shipping-vat-test.php
```

The regression suite exercises real plugin functions with deterministic WordPress
and WooCommerce test doubles against a captured pre-refactor 2.1.3 fixture. It does
not certify the behavior of real third-party plugins. The existing authenticated
browser diagnostic script is retained unchanged for staging verification.

## Purpose

This plugin adds a sticky free shipping and upsell bar to a WooCommerce storefront.

The plugin has two related frontend responsibilities:

- Show a free shipping progress message only when the current shipping zone has a free shipping threshold.
- Show an upsell product carousel whenever there are products in the cart, independent of the free shipping threshold.

The plugin also adds a WooCommerce admin page where upsell rules can be managed without editing code.

## Main Features

- Free shipping progress bar based on the detected WooCommerce shipping zone.
- Support for native WooCommerce free shipping methods.
- Support for Weight Based Shipping / WBSNG-style rule configuration.
- Smart upsells based on source categories, target categories, source products, and target products.
- Product-based upsell rules.
- Category-to-category upsell rules.
- Rule priorities.
- Fallback upsells when no rule-based upsell products are found.
- Product and variation filtering for stock, price, WCPOS POS-only visibility, and gift card products.
- Excludes Toko Lariso giftcard purchases from free-shipping threshold totals.
- WooCommerce Cart and Checkout Blocks support.
- Classic WooCommerce cart and checkout fallback support.
- Sydney theme cart counter synchronization.
- WPML-aware product and category ID translation.
- Admin-managed import/export for upsell rules.
- Admin product search with token matching and search aliases.
- Admin autocomplete fields that automatically add the selected product's categories to the same rule panel.
- Desktop carousel autoplay with an admin-managed interval.
- Shortened variation names in the frontend carousel.

## Requirements

- WordPress with WooCommerce active.
- PHP 8.3 compatible codebase.
- WooCommerce Cart and Checkout Blocks are supported.
- Classic WooCommerce cart and checkout are still supported.
- WPML is supported when present, but the plugin also works without WPML.

## Installation

Upload the plugin folder or zip so WordPress sees this structure:

```text
wp-content/plugins/free-shipping-and-progressbar-pro/
    free-shipping-and-progressbar-pro.php
    includes/
        free-shipping-bar.php
        admin/
            menu.php
            settings.php
    tests/
        giftcard-shipping-diagnostics.php
        pro-rata-shipping-vat-test.php
    README.md
    technical.md
```

Activate **Free Shipping and Progressbar PRO** in WordPress Admin > Plugins.

## File Structure

```text
free-shipping-and-progressbar-pro.php
```

Main plugin bootstrap. It checks for WooCommerce and loads the admin and frontend modules.

```text
includes/free-shipping-bar.php
```

Main frontend and WooCommerce integration file. It contains shipping zone detection, upsell selection, frontend CSS/JS output, AJAX endpoints, add-to-cart handling, Blocks compatibility, and Store API shipping adjustments.

```text
includes/admin/menu.php
```

Registers the WooCommerce submenu page for the plugin settings.

```text
includes/admin/settings.php
```

Renders and saves the admin settings page. It handles upsell rules, product/category selectors, product search AJAX, import/export, debug mode, WPML source language setting, and carousel autoplay interval.

```text
technical.md
```

Technical architecture and integration notes for maintainers.

## WordPress Hooks

The plugin uses these important WordPress and WooCommerce hooks:

- `plugins_loaded`: initializes the plugin after WooCommerce is available.
- `admin_menu`: adds the settings page below WooCommerce.
- `admin_enqueue_scripts`: loads SelectWoo/Select2 assets for the admin rule editor.
- `wp_footer`: outputs frontend configuration, CSS, and JavaScript.
- `wp_enqueue_scripts`: patches a known WooCommerce Blocks dependency warning for the Mollie/Inpsyde handle when possible.
- `wp_ajax_get_free_shipping_progress`: authenticated free shipping and upsell AJAX endpoint.
- `wp_ajax_nopriv_get_free_shipping_progress`: guest free shipping and upsell AJAX endpoint.
- `wp_ajax_free_shipment_progressbar_add_upsell_to_cart`: authenticated add-to-cart endpoint for carousel products.
- `wp_ajax_nopriv_free_shipment_progressbar_add_upsell_to_cart`: guest add-to-cart endpoint for carousel products.
- `wp_ajax_free_shipment_progressbar_search_products`: admin product search endpoint.
- `woocommerce_package_rates`: forces WBSNG shipping rates to free when the free shipping threshold is reached.
- `woocommerce_store_api_cart_shipping_rates`: adjusts Store API shipping rates for WooCommerce Blocks.

## Stored Options

The plugin stores settings in the WordPress options table:

```text
free_shipment_progressbar_debug
```

`yes` or `no`. Enables debug logging in browser console and selected PHP logging.

```text
free_shipment_progressbar_wpml_source_language
```

Currently forced to `en` from the settings page so WPML treats the plugin strings and rule storage as English-source content. Admin product selectors still follow the requested product language, such as `lang=nl`, `lang=it`, or any other WPML product language.

```text
free_shipment_progressbar_upsell_rules
```

Array of admin-managed upsell rules.

```text
free_shipment_progressbar_carousel_interval
```

Autoplay interval for the desktop upsell carousel, in seconds. Default is `30`. Set to `0` to disable autoplay. Values above `300` are capped.

## Upsell Rule Data Model

Each upsell rule has this structure:

```php
[
    'enabled' => true,
    'priority' => 100,
    'source_categories' => [59],
    'target_categories' => [1880, 35],
    'source_products' => [],
    'target_products' => [],
]
```

Rule behavior:

- A rule matches when at least one source category or source product is in the cart.
- Matching rules contribute target categories and target products.
- Higher priority rules are shown first.
- Product IDs and category IDs are normalized to integers.
- WPML object IDs are translated to the current frontend language where possible.
- If no matching products are found, the plugin falls back to random sellable online products.

## Admin Rule Editor

The admin page is located under WooCommerce.

The editor supports:

- Adding new rules.
- Removing rules.
- Enabling/disabling rules.
- Setting priority.
- Selecting source categories.
- Selecting target categories.
- Searching and selecting source products.
- Searching and selecting target products.
- Importing/exporting rule JSON.
- Resetting default rules.
- Setting carousel autoplay interval.

Product selection behavior:

- Product search uses a custom AJAX endpoint.
- Every typed token must match product title, slug, or SKU.
- Additional aliases help searches such as `cap lang` find products like `Cap Lang Kayu Putih`.
- When a product is selected, its categories are automatically selected in the same source or target panel.
- Selected products and categories can be removed from the selector.

## Frontend Flow

On page load, the plugin:

1. Outputs the `fsb_ajax` configuration object in the footer.
2. Detects whether the current cart has products.
3. Reads the best available shipping address:
   - WooCommerce Blocks cart/checkout address.
   - Classic WooCommerce address fields.
   - Logged-in customer account address on account pages.
   - Customer city fallback where appropriate.
4. Calls `get_free_shipping_progress` through `admin-ajax.php`.
5. Receives progress data, shipping zone data, cart count, and upsells.
6. Renders the sticky bar when upsells or free shipping progress are available.
7. Keeps the Sydney cart counter synchronized with WooCommerce cart updates.

The free shipping progress section is shown only when a free shipping threshold exists for the detected zone.

The upsell carousel is shown when the cart contains products and upsell products are available.

## Shipping Zone Detection

The central function is:

```php
free_shipment_progressbar_get_shipping_data($package = [])
```

It:

- Loads WooCommerce cart if needed.
- Builds a package destination.
- Uses `wc_get_shipping_zone()` to detect the zone.
- Reads enabled native `free_shipping` methods.
- Reads enabled WBSNG methods and their rule configuration.
- Returns the lowest free shipping threshold found.

## Shipping Savings Calculation

The function:

```php
free_shipment_progressbar_get_shipping_saving_amount($package = [])
```

calculates the lowest paid shipping amount for the detected package using WooCommerce calculated shipping rates. The returned amount includes shipping tax, because the configured shipping method prices are usually stored excluding tax.

The progress message can therefore show:

```text
Add € X for free shipping and save € Y
```

On mobile, the shorter message is:

```text
€ X left for free shipping. Save € Y
```

## Product Carousel

The carousel receives products from `free_shipment_progressbar_get_upsells()`.

Products are filtered before display:

- Must exist.
- Must be in stock.
- Must have a price above `0.01`.
- Must not be WCPOS POS-only.
- Must not already be in the cart.

Variable products:

- Variable products are expanded to their variations.
- The add-to-cart button uses the variation product ID.
- The frontend name is shortened for readability.

Variation title normalization:

```text
ABC zoete sojasaus (275 ml / 600 ml) - 600 ml
```

is displayed as:

```text
ABC zoete sojasaus (600 ml)
```

This only changes the displayed title in the carousel. It does not change product IDs, cart behavior, or WooCommerce product data.

Autoplay:

- Desktop carousel advances automatically.
- Default interval is 30 seconds.
- The interval is configurable in the admin page.
- The previous and next buttons still work manually.
- Mobile remains swipe/scroll based.

## WooCommerce Blocks Support

The plugin supports WooCommerce Cart and Checkout Blocks by:

- Reading cart data through `wp.data.select('wc/store/cart')` when available.
- Invalidating the Store API cart resolution after add-to-cart actions.
- Listening for Store API cart changes.
- Supporting Blocks shipping method changes.
- Adjusting Store API shipping rate output through `woocommerce_store_api_cart_shipping_rates`.

Defensive checks are used before accessing Blocks data so the plugin does not crash when Blocks are unavailable.

## Classic WooCommerce Support

The plugin keeps compatibility with classic WooCommerce pages by:

- Listening to classic WooCommerce jQuery events such as `added_to_cart`, `removed_from_cart`, `updated_cart_totals`, `updated_wc_div`, and `updated_checkout`.
- Refreshing WooCommerce fragments after carousel add-to-cart.
- Falling back to classic address fields such as billing and shipping postcode/city/country fields.

## Sydney Theme Integration

The plugin includes specific cart counter synchronization for the Sydney/Sydney Pro header:

- Updates `.cart-count .count`.
- Updates `.cart-count .count-number`.
- Creates a badge when the wrapper exists but the badge is missing.
- Forces zero when the cart is empty.
- Avoids unstable repeated updates where possible.

## WPML Behavior

The admin settings force the source language for plugin strings and stored rule IDs to English:

```text
en
```

Rules are stored against source-language IDs. On the frontend, category and product IDs are translated to the current language with WPML filters when WPML is available.

Admin product selectors are language-independent. They read the requested product language from the admin request, for example `lang=nl` or `lang=it`, and only return products whose WPML product language matches that requested language. This keeps the plugin usable on shops where the WPML interface/source language differs from the product catalog language.

From version 1.2.0.24, existing WPML String Translation records for the `free_shipment_progressbar` text domain are synchronized to English (`en`) as source language in the WordPress admin. This prevents WPML from continuing to treat the plugin strings as Dutch source strings after scanning.

## WCPOS Visibility

The plugin checks POS-only visibility before showing upsell products.

It reads:

- Legacy `_pos_visibility` post meta.
- `woocommerce_pos_settings_visibility` from the options table.

Products or variations marked POS-only are excluded from frontend upsells.

## Gift Card Behavior

From version 2.1.0, gift cards are excluded from all free-shipping threshold logic.

The plugin supports WPC Gift Cards for WooCommerce by detecting gift-card style product types and common gift-card metadata.

From version 2.1.3, it also explicitly supports **Toko Lariso Giftcards**. Products with type `tokolarisogiftcard` and cart items carrying `tokolariso_giftcard` purchase data are treated as giftcards for this plugin.

Gift cards are:

- excluded from the amount required for free shipping;
- excluded from the progress-bar percentage;
- prevented from making native WooCommerce `free_shipping` available when the regular merchandise total is still below the threshold;
- passed a giftcard-excluded `contents_cost` to WooCommerce shipping packages so dynamic shipping plugins can calculate paid rates from the regular merchandise total;
- removed giftcard cart items from WooCommerce shipping packages while keeping them visible in the actual cart and order totals;
- restores the matching paid WBSNG shipping rate when WBSNG still returns a free rate below the giftcard-excluded threshold;
- excluded from the Store API shipping-rate override that makes WBSNG rates free after the threshold;
- excluded from source products and source categories for upsell matching;
- excluded from frontend upsell products;
- excluded from admin upsell product search results;
- unable to trigger the free shipping bar when the cart contains only gift cards.

The free-shipping calculation is based on shipping-eligible merchandise only. For example, if the free shipping threshold is EUR 50 and the cart contains EUR 25 of regular products plus a EUR 50 giftcard purchase, the progress total is EUR 25, not EUR 75.

The normal WooCommerce cart counter still shows the real cart quantity, including gift cards. Only the free-shipping and upsell logic excludes them.

## Security Notes

The plugin uses these protections:

- Capability check `manage_woocommerce` for the admin settings page.
- Nonce check for settings saves.
- Nonce check for write actions such as add-to-cart.
- Product and category IDs are normalized with `absint`.
- Admin product search is restricted to WooCommerce managers.
- Frontend output is escaped in JavaScript before insertion.
- Product prices are generated through WooCommerce formatting.
- The free shipping progress endpoint is read-only tolerant to avoid stale cached nonce failures.

## Debugging

Debug mode can be enabled from the plugin admin page.

When enabled, the browser console can show:

- AJAX responses.
- Detected totals.
- Detected free shipping threshold.
- Remaining amount.
- Shipping zone/debug data.
- Address source.
- Cart counter updates.
- Gift card totals excluded from the free shipping calculation.
- Shipping-eligible cart totals after gift cards are excluded.

Debug mode should normally be disabled on production.

## Packaging

The installable zip should contain only:

```text
free-shipping-and-progressbar-pro/
    free-shipping-and-progressbar-pro.php
    includes/
        free-shipping-bar.php
        admin/
            menu.php
            settings.php
    tests/
        giftcard-shipping-diagnostics.php
        pro-rata-shipping-vat-test.php
    README.md
    technical.md
```

Do not include historical zip files inside the installable zip.

## Changelog

### 2.4.2 - 2026-12-21

- Skip the progress request when no WooCommerce cart cookie is present (empty cart); apply the empty-cart result locally.
- Removed the 2.4.0 crawler user-agent asset guard, so full-page caches serve the same HTML to crawlers and browsers; crawlers have no cart cookies and no longer reach the endpoint.
- Added five scheduler scenarios and two negative checks; asset-order test now requires equal assets for every user-agent.
- New bar-footer fixture `frontend-2.4.2.json`; backend behaviour, AJAX handler, options and calculations unchanged.

### 2.4.1 - 2026-12-10

- Merged duplicate WooCommerce progress-refresh handlers into one event handler.
- Routed progress triggers through one debounced scheduler with state-based deduplication.
- Detect equal-total product replacements, coupon, address, shipping and language changes; preserve a follow-up for changed state during in-flight requests and discard stale responses.
- Retained initial cart loading, Blocks startup invalidation, crawler asset guard and backend shipping/AJAX behavior.
- Added deterministic scheduler tests and an explicit new bar-footer fixture without replacing the backend baseline.

### 2.4.0 - 2026-12-09

- Added a case-insensitive crawler user-agent guard before bar asset enqueueing.
- Skip the stylesheet, six bar scripts and inline arrow labels for matching agents without changing the AJAX handler.
- Preserve existing asset loading for normal browser, empty and missing user-agent headers.
- Extended asset-order tests with crawler and desktop/mobile browser cases.
- Documented substring false positives, spoofing/direct-request limitations and full-page cache requirements; no settings or database migration is introduced.

### 2.3.1 - 2026-11-27

- Added a load-time self-check to the bar scripts that names missing helpers and their source file in the console.
- Added `tests/asset-order.php`, `tests/negative-checks.php` and optional `tests/js-load-order.js`; `structure-check.php` accepts `--root`.
- Release script runs the new tests. No changes to shipping, AJAX, hooks, options or rendered behaviour.

### 2.3.0 - 2026-11-27

- Moved the inline bar CSS from `includes/frontend/display.php` to `assets/css/free-shipping-bar.css`.
- Moved the inline bar JavaScript to six ordered footer scripts in `assets/js/` (core, address storage, cart state, checkout address, Sydney counter, bar).
- Added `free_shipment_progressbar_get_bar_assets()`, `free_shipment_progressbar_bar_asset_version()` and `free_shipment_progressbar_enqueue_bar_assets()`.
- Arrow labels are passed via `window.free_shipment_progressbar_bar_labels` instead of PHP inside the script.
- Regression test now rebuilds the former inline block from the files and compares it with the 2.1.3 footer fixture; structure check also verifies `assets/...` paths.
- No changes to shipping, AJAX, hooks, options or the subtotal/VAT script.

### 2.2.1 - 2026-11-26

- Removed unused historical frontend files `assets/js/free-shipping-bar.js` and `assets/js/subtotals.js` (never enqueued).
- Replaced `tests/source-integrity.php` and its source fixture with `tests/structure-check.php` (bootstrap entry points, module registration order, required files, referenced assets).
- No runtime, hook, option or output changes. Verified on staging: 2.2.0 matches the 2.1.3 baseline (see `staging-tests/` in the repository).

### 2.2.0 - 2026-11-11

- Split the legacy runtime into 14 responsibility-based PHP modules while retaining the original compatibility entry point and global function interfaces.
- Preserved shipping thresholds, giftcard exclusions, upsell selection, AJAX and Store API behavior, hook registration order, settings and frontend output.
- Added CLI-only characterization tests using real plugin functions and a captured 2.1.3 behavior baseline.
- Added source reconstruction checks to verify unchanged runtime logic, admin code and historical frontend assets.
- Documented external contracts, integration verification status, module ownership, regression risks and the phased architecture roadmap.
- Kept the stable inline frontend active; no asset-loading or settings migration is introduced.

### 2.1.3 - 2026-09-11

- Added explicit support for the Toko Lariso Giftcards product type `tokolarisogiftcard`.
- Excluded cart items containing `tokolariso_giftcard` purchase data from free-shipping threshold totals.
- Removed native WooCommerce `free_shipping` rates when only excluded giftcard value makes the raw cart total reach the threshold.
- Adjusted WooCommerce shipping package `contents_cost` to the giftcard-excluded merchandise total so dynamic shipping plugins keep returning their normal paid rates below the threshold.
- Removed giftcard line items from WooCommerce shipping package `contents` so shipping plugins that sum package contents also ignore giftcard value.
- Restored a matching paid WBSNG rate from the WBSNG rule configuration when WBSNG or a related shipping/VAT integration still returns a zero-cost non-pickup rate while the regular merchandise total is below the threshold.
- Restored paid WBSNG shipping as an inclusive amount and split it pro rata across cart tax classes, so giftcards remain 0% and the shipping VAT table stays balanced.
- Rounded restored paid shipping cost and shipping tax to store currency precision before passing them back to WooCommerce, preventing fractional-cent drift in VAT specification displays.
- Added a frontend-only VAT specification display correction for giftcard carts, keeping the 0% goods row equal to the excluded giftcard value while moving rounding cents to the 0% shipping row.
- Added `tests/giftcard-shipping-diagnostics.php` to inspect cart giftcard exclusion, shipping packages, calculated rates, and WBSNG paid-rate detection on a test site.
- Added `tests/pro-rata-shipping-vat-test.php` to verify the EUR 100.00 giftcard, EUR 2.75 regular product, and EUR 6.95 shipping scenario.
- Documented that giftcard purchases do not count toward free delivery eligibility.

### 2.1.2 - 2026-09-10

- Excluded products with WooCommerce product type `wxgiftcard` from free-shipping progress totals and upsell logic.
- Kept the existing WPC gift card metadata detection and other gift-card fallback checks unchanged.

### 2.1.1 - 2026-09-05

- Improved WPC Gift Cards for WooCommerce detection by checking technical `_wpcgc_*` product metadata instead of product names.
- Kept WPC gift cards excluded from free-shipping progress totals, cart-source upsell matching, fallback upsells, and carousel products.
- Added debug-only excluded cart item details with `excluded_reason: wpc_gift_card_meta` for WPC gift cards.

### 2.1.0 - 2026-09-04

- Added gift card exclusion for WPC Gift Cards for WooCommerce.
- Excluded gift cards from free shipping threshold totals, progress percentages, and Store API shipping-rate overrides.
- Excluded gift cards from upsell matching, fallback upsells, frontend carousel output, and admin product search results.
- Added debug response fields for `eligible_cart_count`, `excluded_giftcard_count`, `excluded_giftcard_total`, and `has_only_giftcards`.
- Kept the regular cart counter unchanged so it still reflects the actual WooCommerce cart quantity.

### 2.0.2 - 2026-07-14

- Kept the plugin string/rule source language as English (`en`).
- Made admin product selectors follow the requested product language from `lang`.
- Added `lang` to admin product search AJAX requests.
- Added a hard WPML product-language check before admin product search results are returned.
- Corrected the 2.0.1 behavior that was too specific to Dutch-only product catalogs.

### 2.0.1 - 2026-07-14

- Superseded by 2.0.2 because this build incorrectly tied admin product search to a fixed Dutch product language.

### 2.0.0 - 2026-07-08

- Rebranded the plugin to **Free Shipping and Progressbar PRO**.
- Replaced plugin function prefixes, AJAX actions, nonces, admin slugs, CSS classes, JS globals, and WPML context with `free_shipment_progressbar` naming.
- Renamed the main plugin file and package folder to remove the old project-specific plugin slug.

### 1.2.0.25 - 2026-07-08

- Removed the old default category `38` upsell seed rule.
- Filters the matching legacy empty category `38` default rules out of existing stored upsell settings.

### 1.2.0.24 - 2026-07-08

- Changed the plugin source language to English for WPML.
- Synchronized existing WPML String Translation records for the `free_shipment_progressbar` text domain to English (`en`) in the WordPress admin.
- Translated frontend and admin plugin strings from Dutch to English.

### 1.2.0.23 - 2026-07-08

- Fixed WooCommerce Blocks checkout address detection when the visible checkout country changes before a postcode or city is entered.
- Added fallback reads for the Blocks checkout store, cart customer data, and hyphenated Blocks field IDs such as `shipping-country`.
- Prevented stale saved checkout addresses from overriding a fresh country selection.

### 1.2.0.22 - 2026-07-08

- Synchronized existing WPML String Translation source-language records for the `free_shipment_progressbar` text domain to Dutch in the WordPress admin.

### 1.2.0.21 - 2026-07-06

- Shortened variation names in the free shipping upsell carousel, for example `ABC zoete sojasaus (275 ml / 600 ml) - 600 ml` now displays as `ABC zoete sojasaus (600 ml)`.
- Added an admin setting for the upsell carousel autoplay interval.
- Added desktop carousel autoplay so the visible upsell products advance automatically.

### 1.2.0.20 - 2026-07-05

- Added product category metadata to admin product search results.
- Automatically selects a product's categories in the same source or target panel when a product is chosen.
- Improved selected item remove buttons in the admin upsell rule editor.

### 1.2.0.19 - 2026-07-05

- Restored the plugin's own admin product search for upsell rule product fields.
- Improved product search so every typed word must match the product title, slug, or SKU.
- Added direct database candidate matching to find products beyond WooCommerce's broad default search result set.
- Fixed searches such as `cap lang` returning broad `cap` matches without the intended Cap Lang products.

### 1.2.0.18 - 2026-07-05

- Added SelectWoo stylesheet loading when available in WooCommerce admin.
- Added fallback overlay CSS for SelectWoo, Select2 v4, and older Select2 v3 dropdown classes.
- Prevented admin search results from flowing through upsell rule cards when Select2 library CSS is missing or overridden.

### 1.2.0.17 - 2026-07-05

- Switched admin product selectors to WooCommerce's native `wc-product-search` enhanced select.
- Product search now uses WooCommerce's standard product and variation search endpoint.
- Removed custom product Select2 initialization from the admin rule editor to fix misplaced search results.
- Kept category selectors on the plugin's local SelectWoo/Select2 initialization.

### 1.2.0.16 - 2026-07-05

- Fixed Select2/SelectWoo dropdown positioning in the admin upsell rule editor.
- Restored body-level dropdown rendering to prevent product search results from appearing at the bottom of the page.
- Inserted newly created upsell rules at the top of the rules list, directly below the toolbar.
- Automatically scrolls to a newly created rule so product entry starts near the "New rule" button.

### 1.2.0.15 - 2026-07-04

- Improved the admin upsell rule editor with larger multi-select fields.
- Kept product search dropdowns attached to the correct rule panel.
- Returned plain product labels in AJAX search results to prevent raw HTML from appearing in the dropdown.
- Added stronger Select2/SelectWoo styling for selected products, selected categories, and search input fields.

### 1.2.0.14 - 2026-06-08

- Replaced `sprintf()` in the free shipping progress messages with a safe formatter.
- Prevented PHP 8 `ValueError` fatals when translated strings contain stray percent signs.
- Applied the safe formatter to both desktop and mobile progress messages.

### 1.2.0.13 - 2026-05-21

- Removed the plugin's Sydney mobile header size overrides.
- Restored the mobile masthead height to the theme's original behavior.
- Kept only the sticky offset needed for the free shipping / upsell bar.

### 1.2.0.12 - 2026-05-20

- Stabilized upsell card height when product titles wrap to two lines.
- Reserved two-line title space in each upsell card to prevent the bar height from changing between slider pages.
- Re-measured the bar height after desktop slider navigation.

### 1.2.0.11 - 2026-05-20

- Stabilized the sticky header offset when the WordPress admin bar is visible.
- Re-measured the bar height after text fitting and upsell rendering to prevent a white gap between the plugin bar and the menu.
- Rounded the measured bar height up to avoid sub-pixel layout gaps.

### 1.2.0.10 - 2026-05-20

- Added fallback upsells when no rule-based products are found.
- Added a shorter mobile progress message: `X left for free shipping. Save Y`.
- Added automatic font-size fitting for the mobile progress message.
- Tightened the Sydney mobile header logo limits for narrow screens.

### 1.2.0.9 - 2026-05-20

- Added dynamic shipping savings to the progress message: `Add X for free shipping and save Y`.
- Shipping savings are calculated from WooCommerce shipping rates for the detected zone and include shipping tax.
- No shipping amounts are hardcoded.
- Kept the mobile progress message on a single line with overflow ellipsis.
- Translated the changelog to English.

### 1.2.0.8 - 2026-05-19

- Adjusted the Sydney mobile header from the plugin CSS.
- Limited the mobile logo width and height so the menu bar is no longer stretched.
- Prevented mobile header icons from shrinking unnecessarily.
- Scoped the change to `#masthead-mobile` and screens up to 1024px wide.

### 1.2.0.7 - 2026-05-19

- Made the progress AJAX endpoint read-only tolerant so expired or cached nonces no longer cause `400 Bad Request`.
- Kept the add-to-cart nonce validation for write actions.
- Moved `fsb_ajax` to the footer directly before the frontend bar code.
- Added a dependency correction for the known Mollie/Inpsyde handle `inpsyde-blocks`.
- Kept the stable `1.2.0.3` base and did not reintroduce the broken external JS refactor from `1.2.0.4/1.2.0.5`.

### 1.2.0.6 - 2026-05-19

- Restored the working `1.2.0.3` base from the zip archive.
- Excluded the `1.2.0.4` script refactor because it caused AJAX 400 errors.
- Added a WordPress admin bar offset for logged-in administrators.
- Kept the free shipping / upsell bar below `#wpadminbar`.
- Made the Sydney desktop and mobile headers move below the admin bar and plugin bar.
- Added this changelog to the build.

### 1.2.0.5 - 2026-05-19

- Built on `1.2.0.4`; superseded by `1.2.0.6` because of a frontend bar regression.

### 1.2.0.4 - 2026-05-18

- Moved frontend JavaScript to separate asset files.
- Declared WooCommerce Blocks dependencies explicitly.
- Loaded scripts through the WordPress enqueue system in the footer.
- Added defensive checks around WooCommerce Blocks data.
- Preserved backward compatibility with the classic WooCommerce checkout.

### 1.2.0.3 - 2026-05-18

- Last known stable base for the free shipping / upsell bar.
