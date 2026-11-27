# Staging comparison: 2.3.0 vs 2.1.3 baseline

Date: 2026-11-27, test-tokolariso.eu/larisotestomgeving, logged in as admin.
Installed via Plugins > Upload over 2.2.1. Plugin active, version 2.3.0.

## Staging environment note
WP-Optimize Premium 4.7.1 on staging: Minify (JS/CSS merge/minify) DISABLED and
`SCRIPT_DEBUG` is true. Live is configured differently, so this run does NOT cover
script merging, reordering or deferring by WP-Optimize. See "Before live" below.

## Asset delivery
- `free-shipment-progressbar-bar-css` loaded as a stylesheet (bar is `position: sticky`).
- Footer order: labels inline script (`-core-js-before`), then core, address-storage,
  cart-state, checkout-address, sydney-counter, bar. Inline `fsb_ajax` printed earlier.
- `?ver=` is the file modification time.
- `window.free_shipment_progressbar_bar_labels` = `{previous: "Vorige", next: "Volgende"}`;
  arrow buttons carry these aria-labels (WPML translation works).
- `window.free_shipment_progressbar_bar` is removed after loading (as designed).

## AJAX results (automated against `baseline-2.1.3.json`)
S1, S2b, S2, S3 and G1, G2, G3 (giftcard EUR 75): all identical.

## Browser behaviour
- Home page desktop: bar 163 px, message, carousel 3 visible of 15, Sydney counter.
- Blocks cart: increasing a quantity triggered progress AJAX and updated the Sydney
  counter (6 = giftcard + 2 + 3).
- Blocks checkout (`/afrekenpagina/`): bar present; editing the shipping postcode
  triggered progress AJAX with the new checkout field values (checkout-address part).
  Admin shipping address restored afterwards to Floriadepark 28, 2141 ZZ Vijfhuizen
  (confirmed via Store API).
- Narrow viewport: not repeated (Chrome window maximised, resize ignored).
  2.2.1 narrow reference exists in `compare-2.2.1-vs-2.1.3.md`.

## Console
Only the known Sydney Pro II `functions.min.js` exception (one per page load).
No errors from the plugin files.

## Before live
On live, check WP-Optimize > Minify > JavaScript: if merging/deferring is enabled,
either exclude `free-shipping-and-progressbar-pro/assets/js/` or verify on live
(or a staging copy with live's WP-Optimize settings) that the six files still run
in order. Purge the page cache after updating so cached pages pick up the new files.
