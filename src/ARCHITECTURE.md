# Architecture Review and Roadmap

Version: 2.4.2. Reference behavior: the supplied production 2.1.3 source, with the documented later release changes.

## 2.4.2 Empty-Cart Request Guard

The scheduler in `free-shipping-bar-6-bar.js` owns the decision not to call the
progress endpoint without WooCommerce cart cookies; it applies the `empty_cart`
result locally. The presentation boundary (`includes/frontend/display.php`) no
longer varies assets by user-agent, so cached HTML is agent-independent.

## 2.4.1 Scheduler Ownership

The bar script owns one private debounced scheduler and its timer, in-flight flag
and last successful state signature. All progress triggers use it; the duplicate
Classic events are merged. State is derived from Blocks item identity, variations,
quantities, prices/totals/extensions/data, coupons, addresses/rates, Classic DOM
rows/totals/shipping selections, cart-hash cookie, pickup and language. Identical
successful state is deduplicated; in-flight state changes are re-evaluated and
obsolete responses are discarded. No service class or backend cache is added.

Initial loading and startup Blocks invalidation are retained. The transport is
still the existing AJAX handler, with unchanged response contracts/calculations.
Unknown server-only changes and unobservable third-party cart mutations remain
integration risks; deduplication is per instance, not across tabs. Deterministic
`tests/js-scheduler.js` scenarios supplement the explicit 2.4.1 bar-footer fixture;
the 2.1.3 backend/other-footer fixture remains unchanged. Live Classic/Blocks,
Sydney, WPML and cache integration must still be verified on staging.

## 2.4.0 Asset Loading Policy (withdrawn in 2.4.2)

The frontend presentation boundary owns a narrow crawler guard in
`free_shipment_progressbar_enqueue_bar_assets()` (`includes/frontend/display.php`).
Before loading the asset manifest it checks `HTTP_USER_AGENT` against
`/bot|spider|crawl|bingbot|googlebot|applebot|baiduspider|adsbot/i` and returns on a
match. This intentionally skips the bar stylesheet, six scripts and inline arrow
labels for matching requests. Other frontend configuration/subtotal output and
all backend calculations/handlers remain unchanged. No new service, setting or
migration is needed; normal, empty and missing agents retain the existing path.

`tests/asset-order.php` covers 13 agent strings plus a missing header and checks
normal enqueue argument equivalence and zero enqueues for matching agents.
This is not authenticated bot detection or an AJAX firewall. Spoofed/direct
requests remain possible, broad substrings can match legitimate agents, and
full-page cache reuse can bypass or leak the conditional output. Purge old page
caches and verify separate bot/browser variants on staging; this release does
not implement cache variation. The historical review below remains preserved.

## Release Scope

2.2.0 is a mechanical modularization and characterization release, not a rewrite.
The original core is split into 14 ordered modules. Function bodies, inline HTML,
CSS and JavaScript are preserved. The bootstrap changes only its version header.
Admin code, historical assets and existing diagnostic scripts are unchanged.
There are no new options, migration steps, public endpoints or dependencies.

An object-oriented service layer is deliberately NOT introduced in this release.
Moving everything into classes at once would change callbacks, initialization and
dependency access before real integration coverage exists. The modules establish
ownership and test entry points first. No service locator, traits, DI framework,
autoloader or factory hierarchy is needed for this step.

## Findings Before Extraction

The original `includes/free-shipping-bar.php` mixed:

- Zone/threshold discovery, package mutations, WBSNG configuration parsing,
  rate restoration and VAT allocation.
- Giftcard classification, WooCommerce cart access, debug projections and totals.
- Upsell rule normalization, WPML translation, product queries, candidate ranking
  and carousel DTO formatting.
- Request parsing, nonce validation, response construction and cart writes.
- Footer registration, inline styling, carousel behavior, Sydney selectors,
  Blocks subscriptions, address persistence and VAT display adjustments.

Admin settings similarly mix persistence, import/export, language-aware product
search, SQL candidate lookups, HTML rendering and SelectWoo behavior.

The substantial complexity is integration-driven, but not all duplication is
interchangeable. Historical external scripts differ from the active inline
scripts. Classic rate filtering and Store API filtering have different scopes.
These differences must not be silently harmonized during an architecture change.

## Domain, Infrastructure and Presentation

Domain-oriented rules include giftcard exclusion precedence, threshold comparison,
upsell rule normalization/matching/ranking, WBSNG price-bound matching, restored
shipping VAT allocation and variation-label normalization.

Infrastructure includes WordPress hooks/options/meta/database access, WooCommerce
cart/customer/shipping objects, product queries, WPML filters, AJAX transport,
Store API payload mutation and browser storage/store subscriptions.

Presentation includes progress message templates, product price/image projection,
inline CSS/JS, carousel markup, subtotal injection, VAT display correction and
the admin form. Some functions still bridge these categories; 2.2.0 preserves
them rather than changing their semantics while moving them.

## Implemented Module Ownership

All function names below have the `free_shipment_progressbar_` prefix. Existing
global functions remain the public interfaces; no new service methods are public.
The compatibility loader preserves the original registration sequence.

| Module | Responsibility and existing entry points | Data owner and dependencies | Must not own |
| --- | --- | --- | --- |
| `frontend/config.php` | Footer `fsb_ajax` configuration at priority 5; legacy history | Options/WP nonces own values; reads WC AJAX URL and settings helper | Shipping decisions or persistence |
| `support.php` | `debug_log`, text formatters, `str_contains` fallback and known Blocks dependency repair | WP owns debug option and registered scripts | Cart totals or business decisions |
| `upsell/rules.php` | Defaults, ID parsing, normalization, retired-default filtering, bidirectional defaults, `get_upsell_rules` | WP option owns saved rule arrays; defaults remain code-owned | Product queries or rendering |
| `settings-language.php` | Current/source language, object-ID translation, carousel interval normalization | WP options and WPML own source/current language; filters remain authoritative | Admin SQL search or cart mutation |
| `catalog/visibility.php` | WCPOS POS-only checks for products/parents | WCPOS owns visibility meta and options | Giftcard classification or ranking |
| `cart/giftcards.php` | Product/cart-item exclusion reasons, boolean predicates, excluded-item debug projection | Product plugins own metadata; cart owns purchase markers; plugin owns reason strings | Threshold discovery or VAT recalculation |
| `cart/context.php` | `get_shipping_eligible_cart_totals`, `get_cart_context` | WC owns lines; computed arrays are transient; depends on giftcards/WPML | Changing prices or persisting rule IDs |
| `upsell/selection.php` | `prepare_upsell_product`, carousel name, `get_upsells`, fallback selection | WC owns products; plugin owns output DTO/ranking; reads rules/context/visibility/WPML | Saving settings or accepting HTTP requests |
| `shipping/thresholds.php` | Customer address, `get_shipping_data`, `get_shipping_saving_amount` | WC owns customer, zones and calculated rates; WBSNG owns config; helpers return transient results | Hardcoded charges or AJAX serialization |
| `shipping/rates.php` | Native eligibility, package-cost adjustment, WBSNG paid fallback, VAT helpers, Classic rate restoration/filter; Store API restoration helpers | WC owns packages/rate objects; plugin owns marker metadata; depends on cart totals, zones and WC tax APIs | Frontend VAT display or option migration |
| `frontend/display.php` + `assets/css/free-shipping-bar.css` + `assets/js/free-shipping-bar-1..6-*.js` | Enqueues the bar assets from `wp_footer` (2.3.0). The scripts hold the carousel, Sydney sync, address detection and Blocks subscriptions, in dependency order: core, address storage, cart state, checkout address, Sydney counter, bar | Browser owns DOM/storage; AJAX/Blocks own authoritative cart input | Replacing backend totals or changing contracts |
| `http/ajax.php` | Progress and add-to-cart handlers, request validation and response shape | WC owns cart; request owns inputs; depends on existing domain/infrastructure helpers | New shipping algorithms or settings persistence |
| `integrations/store-api.php` | Existing Store API hook and payload adaptation | WooCommerce owns payload schema; depends on shipping and cart helpers | REST routes or frontend rendering |
| `frontend/subtotals.php` | Footer subtotal injection and display-only VAT correction | WC/third-party VAT integration owns calculations; browser owns display | Tax/price/order mutations |

The entry point `free-shipping-and-progressbar-pro.php` still checks WooCommerce
at `plugins_loaded`, loads admin modules first and then the compatibility loader.
The existing WPML source-language synchronization remains registered at
`admin_init`. `includes/admin/menu.php` and `includes/admin/settings.php` remain
unchanged; their internal split is deferred because persistence and search need
real WordPress/WPML characterization before movement.

## Highest Regression Risks and Uncertainties

1. Shipping hooks run at priority 9999 and mutate shared packages/rate objects.
   Reordering calculation or adding caches could change third-party outcomes.
2. Eligibility uses `line_subtotal + line_subtotal_tax`, not discounted line totals.
   Non-giftcard virtual products are not separately rejected. Preserve both facts.
3. All packages receive the cart-wide eligible `contents_cost` when giftcards are
   present. Multi-package behavior is not being redesigned here.
4. Native minimum discovery reads enabled `min_amount`; it does not independently
   evaluate every WooCommerce coupon/requirements combination. WBSNG free-rule
   detection recognizes missing charges or literal rate `0`/`0.0`. Do not broaden
   those parsers in this release.
5. The Store API above-threshold branch zeroes all provided rates. Classic only
   zeroes WBSNG rates. This asymmetry is captured, not corrected.
6. Paid fallback searches WBSNG configurations and may fall back to the cheapest
   positive charge even without a matching price range. Restore-candidate filters
   skip pickup/native free rates but are not restricted to WBSNG alone.
7. VAT restoration uses the first positive non-giftcard reference shipping tax
   rate and allocates gross shipping across all line subtotals. Rounding and tax
   IDs must not change. Store API raw price handling is retained as supplied.
8. The frontend VAT correction inspects Dutch labels and moves small display
   differences without changing backend totals. Currency/DOM assumptions and
   observer timing remain dependencies, not universally verified behavior.
9. WPML source synchronization writes its existing option and string-table
   records. Admin SQL lookup is followed by explicit product-language checks.
10. Random fallback queries, real stock/query filters, plugin callbacks, address
    precedence and checkout event timing require staging evidence. Local test
    doubles cannot certify them.

## Stabilization and Tests

The baseline was captured BEFORE extracting runtime code. It is not regenerated
by normal test runs. `architecture-regression.php` loads the actual plugin with
test doubles and compares 27 observation groups with `fixtures/behavior-2.1.3.json`.
Coverage includes nine cart scenarios, giftcard types and all eight WPC meta keys
(including empty values on a variation parent), exclusion reasons, rule defaults,
priority/variation/limit/fallback selection, POS filtering, shipping boundaries,
Classic/Store API results, VAT restoration, AJAX response branches, stale-read and
invalid-write nonces, WPML helpers, variation add arguments and footer hashes.

In 2.2.1 `source-integrity.php` was replaced by `structure-check.php` (entry points,
module order, required files, referenced assets) and the historical `assets/js/`
files were removed. Text below describes the 2.2.0 guard.

`source-integrity.php` reconstructed the original core and verified its hash,
module load order, unchanged admin/assets/old tests/license and bootstrap (except
the version). Hashes normalize CRLF to LF for portable checkouts; the extraction
was also verified byte-for-byte locally. This freezes code not exercised by mocks.
It is a release guard, not a permanent substitute for behavioral coverage.

The old standalone VAT test remains a supplementary mathematical check. The new
suite calls the real production VAT helper, avoiding reliance on a copied formula.
New tests are CLI-only and do not bootstrap a live shop or expose cart data.

Required staging scenarios BEFORE further movement:

- Classic and Blocks cart/checkout: empty, giftcard-only, mixed cart and ordinary
  goods below, exactly at and above each zone threshold.
- WPC meta/type, `wxgiftcard`, own product type/cart marker and variation-parent
  metadata; both source and target upsell exclusion.
- Native free shipping and WBSNG separately and together; absent/disabled methods,
  multiple zones, postcode/country changes, pickup, multiple packages and sessions.
- Mixed 0/9/21% baskets, currency precision, discounts, shipping tax exemption,
  repeat calculation and totals/order consistency; known 109.70 and 69.32 cases.
- WPML absent/present; translated products/variations/categories; requested admin
  language differing from UI language; SKU/token search; import/export/save/reset.
- Sydney desktop/mobile counters, wishlist isolation, fragments, rapid quantity
  edits, stale AJAX, autoplay on/off, resize, mobile swipe and page-cache nonces.
- Selected shipping method and Store API responses before/after an address change;
  combinations Blocks + WPML, WBSNG + giftcards + VAT integration, Sydney + AJAX.

## Recommended Target Architecture

The eventual 3.0 design should use a small composition root with explicit
constructor dependencies, while legacy global functions remain compatibility
wrappers until their consumers are understood.

- `Plugin`: constructs dependencies and registers hooks only; owns lifecycle,
  not cart/settings data. Existing init/registrations move here last.
- `Settings`: reads/writes existing options and normalizes rules/intervals; WP
  remains storage owner. No product queries or HTML. Split rule policy only if
  its complexity warrants a separate `UpsellRules` component.
- `GiftcardService`: classification/reasons only, using product/meta adapters;
  no shipping sums or rendering. Debug projection belongs outside this policy.
- `CartContext`: builds eligible totals and source IDs from cart lines using
  giftcard and WPML collaborators; no persistence or shipping-rate mutation.
- `WpmlService`: language and ID adaptation; WPML owns translation state. Admin
  product-query infrastructure remains with admin search, not this service.
- `ShippingService`: thresholds, paid fallback and tax allocation with explicit
  cart/zone inputs. Classic rate and Store API adapters retain their own shapes
  and hook priorities. Do not hide version-specific integration details inside
  a supposedly pure calculator.
- `UpsellService`: rule evaluation and candidate ranking; a product-query adapter
  supplies candidates. A separate `ProductSelectionService` is justified only
  when both admin and frontend really share identical selection semantics.
- `AjaxController` / `StoreApiAdapter`: request/payload adaptation only; preserve
  response branches, nonce semantics and arguments. No calculation duplication.
- `DisplayRenderer`: frontend config/markup and presentation projection. A
  separate `CarouselRenderer` is not justified until it has a distinct template.
- `AdminController`: capabilities, requests and existing settings workflows;
  delegate search and rendering only after real database/WPML tests exist.
- `BlocksService`: optional integration registration only if it actually reduces
  duplicated lifecycle handling. Do not create a class for one dependency repair.
- `DebugService`: optional diagnostics adapter if multiple structured consumers
  emerge; a simple logger function is sufficient for current logging.

## Release Gates

| Release | Scope | Acceptance gate |
| --- | --- | --- |
| 2.2.0 | Mechanical modules, contracts and characterization tests | Original runtime reconstruction, unchanged hook sequence/output, PHP lint, baseline comparisons; staging smoke test before production |
| 2.2.1 | Remove unused historical assets; replace byte-level source guard by structure check | Structure check, behavior regression, PHP lint; staging comparison against the 2.1.3 baseline |
| 2.2.x | Add real WP/WC integration and browser coverage, no planned behavior changes | Versioned compatibility matrix, old/new shipping and AJAX fixtures from staging, save/reset/import tests |
| 2.3.0 | Externalize the bar CSS/JS from `frontend/display.php` into one stylesheet and six ordered footer scripts (moved from the former 3.1.0 slot; subtotals script stays inline) | Rebuilt inline payload equals the 2.1.3 footer fixture, enqueue order/dependency test, Node load-order test, staging comparison incl. narrow viewport and console |
| 2.3.1 | Observability for the asset split: browser self-check, explicit asset-order test, negative checks, optional Node load-order test. No functional change. Release only after 2.3.0 has run in production for a while | All tests pass; negative checks prove each test fails on a deliberate defect; staging comparison |
| 2.4.0 | Extract giftcard/rule policies and explicit cart inputs behind existing global functions | Differential tests across supported integrations; no option migration |
| 3.0.0 | Introduce composition root and proven services/adapters incrementally | Matching thresholds, upsell IDs/order, Store API/AJAX shapes, settings and lifecycle on real matrix |
| 3.1.0 | Externalize the remaining inline frontend (subtotal/VAT display, configuration), separately from backend changes | Rendered payload equivalence, dependency/order tests, desktop/mobile browser regression suite, cached-page nonce tests |
| 3.2.0 | Remove demonstrably unreachable legacy implementation and consolidate proven duplication | Coverage and integration evidence show no consumers; retain public wrappers/contracts |

Each phase must be independently releasable and reversible by reinstalling the
previous package. No database migration is planned. Behavior fixes discovered
during testing require separate scope and fixtures, not incidental refactor edits.
