# Staging comparison: 2.2.0 vs 2.1.3 baseline

Date: 2026-11-26, test-tokolariso.eu/larisotestomgeving, logged in as admin.
Baseline: `baseline-2.1.3.json` (same folder).

## Pre-install checks (local)
- `php -l` on all PHP files in the 2.2.0 zip: OK
- `tests/source-integrity.php`: PASS
- `tests/architecture-regression.php`: PASS (27 groups)
- `tests/pro-rata-shipping-vat-test.php`: exit 0

## Install
2.2.0 zip uploaded via Plugins > Upload, "replace current" confirmed. Plugin active.
Rollback: upload `free-shipping-and-progressbar-pro-2.1.3.zip` the same way.

## Results (progress AJAX for NL 1012AB / BE 1000 / DE 10115 + Store API cart)

| Scenario | Result vs 2.1.3 |
| --- | --- |
| S1 EUR 0.60 | identical |
| S2b EUR 52.75 | identical |
| S2 exactly EUR 65.00 | identical |
| S3 EUR 65.60 | identical |
| G1 giftcard EUR 75 only | identical |
| G2 giftcard + EUR 52.75 | identical |
| G3 giftcard + EUR 65.00 | identical |
| Desktop bar on home (cart EUR 52.75, admin address Vijfhuizen) | identical: height 163px, "You have free shipping 🎉", carousel 3 visible, Sydney counter 4 |

Compared fields: message, mobile_message, minimum, percent, remaining, total,
shipping_saving, show, show_progress, cart/eligible counts, giftcard exclusion
fields, upsell count, Store API rate ids/prices/taxes/selection, cart totals.
Upsell IDs are randomised per call and therefore not compared.

## Not covered yet
- Mobile layout (Chrome window could not be resized while maximised)
- Checkout page (classic vs Blocks), address change during checkout
- Language switch (EN), WPML string for the success message
- Admin settings save/import/export

## Observations (unchanged behaviour, separate follow-ups)
1. Success message is English ("You have free shipping 🎉") among Dutch messages.
2. Only giftcards are excluded; other virtual products would count towards the threshold,
   while the owner's rule is "physical products only".
3. Eligible total is unrounded (EUR 65.00 cart -> 65.003); a basket landing on 64.997
   would show "EUR 0,00 to go".
4. Console exception from Sydney Pro II `functions.min.js` (addEventListener on null).
   Theme script, not this plugin; not checked whether it also occurs on 2.1.3.
