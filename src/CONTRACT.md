# External Contracts

Contract baseline: production source 2.1.3, retained by 2.2.0, 2.2.1, 2.3.0 and 2.3.1. Version 2.4.0 added the crawler asset-loading exception below; 2.4.2 removes it again and adds the empty-cart request guard.
This document records observed behavior, including compatibility quirks; it is
not a claim of exhaustive third-party certification. Changes require explicit
review, characterization tests and release notes.

## Empty-Cart Request Guard (2.4.2)

The frontend does not call `get_free_shipping_progress` when neither the
`woocommerce_items_in_cart` nor the `woocommerce_cart_hash` cookie has a value.
It then sets the cart counter to 0 and hides the bar, matching the endpoint's
`empty_cart` response. Endpoint, nonce, response schema and calculations are
unchanged and still serve direct requests. Bar assets are enqueued identically
for every user-agent again; the crawler exception below is withdrawn.

## Crawler Asset-Loading Exception (2.4.0, withdrawn in 2.4.2)


`free_shipment_progressbar_enqueue_bar_assets()` reads `HTTP_USER_AGENT`, defaults
to an empty string, and returns before all its enqueues when the following
case-insensitive pattern matches:

```text
/bot|spider|crawl|bingbot|googlebot|applebot|baiduspider|adsbot/i
```

Matching requests do not receive the bar stylesheet, its six scripts or its inline
arrow labels from this function. Nonmatching, empty and missing agents keep all
existing handles, ordering, dependencies and arguments. Hooks, AJAX registration,
nonce behavior, responses, shipping calculations and options are unchanged;
separate `fsb_ajax` and subtotal/VAT footer output is not suppressed.

This is substring-based presentation policy, not endpoint access control. Direct
requests and spoofed browser agents remain possible, and legitimate unusual
agents can match. Full-page cache delivery may bypass the guard or serve bot
HTML to visitors. Deployments must purge old pages and verify bot/browser cache
separation; the plugin adds no cache variation. Local `asset-order.php` tests
verify 13 agents plus a missing header; real cache/browser integration is not tested.

## Bootstrap and PHP Interfaces

### Progress Scheduling Exception (2.4.1)

Progress requests are now state-driven through one private trailing-debounce
scheduler, instead of every duplicate event forcing a request. Default delay is
300 ms, cart DOM 400 ms, upsell success 500 ms and address edits 1200 ms. Existing
WooCommerce event names remain consumed; their progress listeners are merged.
Initial loading and startup Blocks invalidation remain. Failed requests can retry
on a subsequent trigger, but unchanged successful state is not periodically
refetched. State includes product/variation identity, quantities/prices/totals,
item data/extensions, coupons, addresses/rates, Classic DOM/cart hash, pickup and
language. Returning to delivery refreshes; stale responses are not published.

The endpoint, payloads, nonce semantics, globals, selectors and custom event name
are retained. The custom event now occurs only for an accepted current-state
response. No new public scheduler API is introduced. Internal timers `fsbTimer`,
`fsbStoreTimer` and `free_shipment_progressbarCartTimer` are no longer used for
progress scheduling; external code must not rely on their timing. This is
per-instance browser-state deduplication, not endpoint protection or a server
cache. Changes invisible to the browser signature require integration testing.

- Plugin folder/basename: `free-shipping-and-progressbar-pro/free-shipping-and-progressbar-pro.php`.
- Constants: `FREE_SHIPMENT_PROGRESSBAR_PATH`, `FREE_SHIPMENT_PROGRESSBAR_URL`.
- Text domain and WPML string context: `free_shipment_progressbar`.
- `includes/free-shipping-bar.php` remains loadable through the bootstrap.
- All existing `free_shipment_progressbar_*` global functions retain names,
  positional parameters, default arguments and return structures. They are
  treated conservatively as externally callable even without known consumers.
- No new REST route, Store API extension namespace, table or migration is added.

## Registered Hooks

Unspecified priority/argument count means WordPress defaults: 10 / 1.
Registration order is captured in the behavior fixture.

| Hook | Callback (prefix `free_shipment_progressbar_`) | Priority / accepted args |
| --- | --- | --- |
| `plugins_loaded` | `init` | 10 / 1 |
| `admin_init` | `sync_wpml_string_source_language` | 10 / 1 |
| `admin_menu` | `admin_menu` | 10 / 1 |
| `admin_enqueue_scripts` | `admin_assets` | 10 / 1 |
| `wp_ajax_free_shipment_progressbar_search_products` | `search_products` | 10 / 1 |
| `wp_footer` | Configuration closure | 5 / 1 |
| `wp_enqueue_scripts` | `add_missing_blocks_dependencies` | 100 / 1 |
| `woocommerce_cart_shipping_packages` | `adjust_shipping_package_contents_cost` | 9999 / 1 |
| `woocommerce_package_rates` | `force_wbsng_free_shipping` | 9999 / 2 |
| `wp_footer` | Bar closure (since 2.3.0 enqueues the bar assets instead of printing them inline) | 10 / 1 |
| `wp_ajax_get_free_shipping_progress` | `get_free_shipping_progress` | 10 / 1 |
| `wp_ajax_nopriv_get_free_shipping_progress` | `get_free_shipping_progress` | 10 / 1 |
| `wp_ajax_free_shipment_progressbar_add_upsell_to_cart` | `add_upsell_to_cart` | 10 / 1 |
| `wp_ajax_nopriv_free_shipment_progressbar_add_upsell_to_cart` | `add_upsell_to_cart` | 10 / 1 |
| `woocommerce_store_api_cart_shipping_rates` | `fix_store_api_shipping_rates` | 9999 / 2 |
| `wp_footer` | Subtotal/VAT display closure | 999999 / 1 |

Consumed WPML interfaces include `wpml_current_language`, `wpml_object_id`,
`wpml_element_language_code`, `wpml_register_single_string` and
`wpml_translate_single_string`. The plugin applies its own
`free_shipment_progressbar_wpml_source_language` filter to the stored language.
The existing admin synchronization updates matching `icl_strings` context rows
to language `en`; this side effect is preserved.

## AJAX Contracts

Progress: `admin-ajax.php?action=get_free_shipping_progress` (guest/authenticated).
GET fields: `security`, `country`, `postcode`, `city`, `use_customer_address`.
The progress nonce action is `free_shipment_progressbar_progress`; an invalid
nonce is tolerated by the existing handler. It calls shipping calculation, so
"read-only" describes absence of explicit cart writes, not guaranteed absence
of third-party calculation side effects.

Responses are direct JSON, NOT a `wp_send_json_success` envelope. Branches differ:

- Missing WooCommerce/cart: `{ "show": false }`.
- Empty cart: `show: false`, `empty_cart: true`, `cart_count: 0`.
- No threshold: `show` depends on upsells, `show_progress: false`, numeric zero
  progress/minimum/remaining, empty message; retains cart, address and debug data.
- Giftcard-only with threshold: hidden bar/progress, no upsells, zero eligible
  total/count/remaining, actual cart count and giftcard values retained.
- Normal threshold: `show`, `show_progress`, rounded `percent`, decoded plain-text
  `message`, `mobile_message`, `total`, `minimum`, `remaining`, `shipping_saving`,
  `cart_count`, `eligible_cart_count`, `excluded_giftcard_count`,
  `excluded_giftcard_total`, `has_only_giftcards`, `address_source`, `address`,
  `upsells`, `debug_shipping_data`, `debug_excluded_cart_items`.

Address projection: `country`, `postcode`, `city`. Source strings include `ajax`,
`account_customer_address`, `customer_country_fallback`,
`customer_postcode_fallback`, `customer_city_fallback`.
Upsell objects: `id` (integer), `name` (plain text), `price` (formatted text),
`image` (URL or existing false result). Do not turn prices into raw numbers.
Debug shipping data remains in responses; excluded-item detail is debug-gated.
Do not unconditionally add missing branch keys or change scalar types.

Write action: `free_shipment_progressbar_add_upsell_to_cart`, guest/authenticated.
POST fields: `security`, `product_id`. Nonce action:
`free_shipment_progressbar_cart`. Invalid nonce is rejected. Existing responses:
`{ "success": true }`, or `success: false` with the original message strings
for invalid session, unavailable cart, missing/unknown product and failed add.
Variations pass parent ID, quantity 1, variation ID and attributes to WooCommerce.

Admin search: `free_shipment_progressbar_search_products`; requires
`manage_woocommerce` and nonce `free_shipment_progressbar_product_search` in
`security`. Input `term`, requested `lang`. Returns an array of
`{ id, text, categories: [{ id, text }] }`; existing error envelope is retained.
Product-language checks are distinct from the WPML UI/string source language.

## Options and Admin Inputs

| Option | Existing schema/default | Owner |
| --- | --- | --- |
| `free_shipment_progressbar_debug` | `yes` / `no`, default `no` | Plugin settings |
| `free_shipment_progressbar_carousel_interval` | Seconds; default 30; runtime 0 disables, positive values clamp to 5..300 | Plugin settings |
| `free_shipment_progressbar_wpml_source_language` | Default `en`; existing admin sync/save writes `en`; filter still applies on reads | Plugin / WPML integration |
| `free_shipment_progressbar_upsell_rules` | Array below; empty/invalid storage activates existing defaults | Plugin settings |
| `wbsng_{instance_id}_config` | External `methods[].rules[]`, `price.min/max`, `charge.base/rate` | WBSNG, read only here |
| `woocommerce_pos_settings_visibility` | External products/variations/recursive POS-only ID structures | WCPOS, read only here |

Rule example (import/export contract):

```php
[
    'enabled' => true,
    'priority' => 100,
    'source_categories' => [59],
    'target_categories' => [35],
    'source_products' => [],
    'target_products' => [],
]
```

Matching is source category OR source product. Priority sorts descending, with
case-insensitive product-name ordering for ties. Existing retired category-38
default filtering and bidirectional fallback defaults remain unchanged.

Admin slug: `free-shipment-progressbar-fsb`; parent `woocommerce`;
screen hook `woocommerce_page_free-shipment-progressbar-fsb`.
Capability: `manage_woocommerce`. Settings nonce action:
`free_shipment_progressbar_save_settings`, field `free_shipment_progressbar_nonce`.
Form fields: `free_shipment_progressbar_save`, `reset_default_rules`, `debug_mode`,
`carousel_interval`, `rules_import`, `upsell_rules` and their existing rule keys.
Do not migrate/rename/restructure options or change import/export meaning.

## Metadata and Shipping Payloads

Treat both external detection markers and plugin-written rate/package metadata
as compatibility contracts. They are not all plugin-owned or writable here.

- WPC existence checks on product AND parent: `_wpcgc_amounts`,
  `_wpcgc_header_images`, `_wpcgc_allow_custom`, `_wpcgc_individual_use`,
  `_wpcgc_allow_upload`, `_wpcgc_custom_min`, `_wpcgc_custom_max`,
  `_wpcgc_expires_days`. Even an empty existing value triggers detection.
- Product types: `tokolarisogiftcard` with its own reason; `giftcard`, `gift_card`,
  `wpc_gift_card`, `wxgiftcard`, `wgm_gift_card`, `pw-gift-card`, `yith_gift_card`.
- Legacy truthy/not-`no` metadata: `_giftcard`, `_gift_card`,
  `_tokolariso_is_giftcard`, `_tokolariso_giftcard_amount`, `_wpc_gift_card`,
  `_wgm_giftcard`, `_wgm_gift_card`, `tokolariso_giftcard`, `wpc_gift_card`,
  `wgm_giftcard`, `wgm_gift_card`.
- Cart marker: nonempty array `tokolariso_giftcard` takes precedence over product
  classification. Product names and virtual/tax status are not giftcard markers.
- Optional callback fallbacks: `is_giftcard_product`, `is_gift_card_product`;
  existing Throwable handling and precedence are preserved.
- Exclusion reasons: `tokolariso_giftcard_product_type`, `giftcard_product_type`,
  `wpc_gift_card_meta`, `giftcard_callback`, `giftcard_meta`,
  `tokolariso_giftcard_cart_item`.
- WCPOS `_pos_visibility` value `pos_only`, including parent checks, stays intact.
- Debug excluded lines: `cart_item_key`, `product_id`, `variation_id`, `quantity`,
  `name`, `excluded_reason`.
- Package keys: `free_shipment_progressbar_eligible_total`,
  `free_shipment_progressbar_excluded_giftcard_total`; existing mutation of
  `contents` and `contents_cost` is preserved without changing actual cart lines.
- Rate metadata: `free_shipment_progressbar_free_shipping`,
  `free_shipment_progressbar_paid_shipping_restored`,
  `free_shipment_progressbar_restored_cost`,
  `free_shipment_progressbar_restored_taxes`,
  `free_shipment_progressbar_restored_total`. Classic and Store API marker types
  differ (`yes` versus boolean); retain that distinction.

Store API uses the existing `woocommerce_store_api_cart_shipping_rates` filter,
not a plugin-owned REST endpoint. Packages contain `shipping_rates`; consumed or
modified fields include `rate_id`, `method_id`, `name`, `price`, `taxes`,
`prices.price`, `prices.raw_prices.price`, `prices.raw_prices.precision` and the
plugin markers above. Preserve existing minor-unit and raw-price representations.
Above-threshold Store API processing currently zeroes every supplied rate; the
Classic hook only zeroes WBSNG. This difference is explicitly retained.

## Sessions, Browser State and Events

No plugin-owned PHP/WooCommerce session key, transient or cookie was found.
WooCommerce and its integrations own cart persistence and shipping caches; their
side effects must be tested rather than assuming session independence.

Local storage keys: `free_shipment_progressbar_account_address`,
`free_shipment_progressbar_checkout_address`, containing JSON
`{ country, postcode, city }`. Legacy `free_shipment_progressbar_cart_address`
is removed by existing cleanup logic. Keep logged-in/guest separation.

Public browser configuration `fsb_ajax` retains:
`url`, `debug`, `carousel_interval`, `progress_nonce`, `cart_nonce`,
`is_logged_in`, `use_customer_address`, `fragments_url`,
`i18n.add_to_cart`, `i18n.added`.

Keep these existing window properties compatible, even where they are currently
implementation state: `free_shipment_progressbarLastProgressData`,
`free_shipment_progressbarExcludedGiftcardTotal`,
`free_shipment_progressbarServerCartCount`,
`free_shipment_progressbarFsbCarouselTimer`,
`free_shipment_progressbarCartTimer`,
`free_shipment_progressbarLastCartDomSignature`,
`free_shipment_progressbarSubtotalTimer`, `fsbStoreTimer`, `fsbTimer`.
Do not expose scoped helper functions as new globals.

Since 2.3.0 the bar is delivered as style handle `free-shipment-progressbar-bar` and
footer script handles `free-shipment-progressbar-bar-core`, `-address-storage`,
`-cart-state`, `-checkout-address`, `-sydney-counter`, `-bar` (each depending on the
previous one). `window.free_shipment_progressbar_bar` exists only while these files
load and is deleted by the last one. `window.free_shipment_progressbar_bar_labels`
(`previous`, `next`) is new public read-only data. Optimisation plugins that
combine, reorder or defer scripts must keep this order. Since 2.3.1 scripts 4-6
check this on load; when a helper is missing they log a console error starting
with `[Free Shipping Bar]` that names the helper and its source file, and the
bar does not start.

Custom event: `free_shipment_progressbar_progress_data`, dispatched on `document`
with the entire progress response in `detail`.
Consumed jQuery events: `updated_cart_totals`, `updated_wc_div`,
`wc_fragments_refreshed`, `added_to_cart`, `removed_from_cart`, `updated_checkout`.
Blocks interfaces: `wp.data.select/dispatch('wc/store/cart')`,
`getCartData`, `getCustomerData`, `invalidateResolutionForStore`, subscriptions;
checkout-store shipping/billing address accessors remain optional fallbacks.
Dependency repair is restricted to the registered `inpsyde-blocks` handle and
registered `wc-blocks-data-store` dependency.

## Frontend and Admin Selectors

Owned frontend selectors: `#free-shipping-bar`, `.msg`, `.progress`, `.bar`,
`.bar.complete`, `.upsells-wrapper`, `.upsells`, `.upsells-arrow.prev`,
`.upsells-arrow.next`, `.upsell`, `.upsell-info`, `.upsell-title`, `.upsell-price`,
`.upsell-btn`, `.free-shipment-progressbar-subtotal-row`.
Buttons retain `data-product-id` / `dataset.productId`.
CSS custom properties: `--fsb-height`, `--fsb-admin-offset`; pulse class `pulse`.

External selector dependencies include `#masthead`, `#masthead-mobile`,
`#sidebar-cart`, `.cart-overlay.show-overlay`, Sydney header/hero/mobile-menu
classes, `.cart-count .count`, `.cart-count .count-number`, `.cart-contents`,
`.site-header-cart`, `.header-cart`, `.sydney-header-cart`, `.menu-item-cart`,
`#site-header-cart` and `.wc-block-mini-cart__badge`. Wishlist/favorite/favourite
exclusions must remain. All exact selector strings are frozen in the source
integrity baseline, including nested counter combinations.

WooCommerce selector dependencies include `.wc-block-cart-items`,
`.woocommerce-cart-form`, quantity inputs, empty-cart markers, checkout roots,
`.wc-block-components-segmented-control__button`, shipping radio inputs,
`.wc-block-checkout__shipping-method-option`, totals wrappers/sidebar/shipping
rows/labels/values, Classic `.cart_totals` and `.woocommerce` containers.
Retain both underscored and hyphenated shipping/billing/calc-shipping field IDs,
name selectors and autocomplete fallbacks. The VAT correction also relies on
Dutch table/detail labels; changing them is an integration change.

Admin retains the `free-shipment-progressbar-fsb-` class/ID family, especially
`select`, `category-select`, `product-select`, `panel`, `rule`, `rules`,
`add-rule`, `remove-rule`, `rule-template`; `data-rule`, `data-placeholder` and
the `__INDEX__` template token. SelectWoo/Select2 v3/v4 event/fallback behavior
and selected-product `categories` projection are part of the editor contract.

## Compatibility Matrix

Support indicated by code is separate from verification. "Actively tested" below
means local tests of real plugin functions using test doubles, NOT live integration.
No third-party version has been certified during this build.

| Component | Support indicated by code | Local verification | Real integration/version |
| --- | --- | --- | --- |
| WooCommerce Classic Cart/Checkout | Yes | Actively tested: PHP package/rate/AJAX behavior; frontend source/output preserved | Not tested |
| WooCommerce Cart/Checkout Blocks | Yes | Actively tested: Store API adapter/output; UI inferred from code | Not tested |
| WPML | Yes, optional | Actively tested: ID/language/admin-language helpers; real DB search/sync not tested | Not tested |
| Sydney | Yes | Inferred from code; identical frontend payload | Not tested |
| WBSNG / Weight Based Shipping | Yes | Actively tested: configuration/threshold/rate fixtures | Not tested |
| Native WooCommerce Free Shipping | Yes | Actively tested: threshold/removal/boundaries | Not tested |
| WPC Gift Cards | Yes | Actively tested: product types, eight meta keys, parent metadata | Not tested |
| Toko Lariso giftcards | Yes | Actively tested: type/cart-marker exclusion | Not tested |
| WCPOS | Yes | Actively tested: legacy POS-only exclusion; option schema inferred from code | Not tested |
| Pro-rata VAT integration | Existing coupling | Actively tested: real restoration helper; display output preserved | Not tested |
| Mollie/Inpsyde Blocks handle repair | Existing narrow workaround | Inferred from code; registration preserved | Not tested |

The user reports the supplied release works in production. That is recorded as
user-confirmed context, not independently executed verification. Before promoting
2.2.0, record staging plugin/theme versions, scenario, result, date and evidence.
Use the staging scenarios in `ARCHITECTURE.md`; prioritize coupled integrations
instead of assuming independent component passes prove combined compatibility.
