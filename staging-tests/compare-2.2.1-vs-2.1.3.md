# Staging comparison: 2.2.1 vs 2.1.3 baseline

Date: 2026-11-26, test-tokolariso.eu/larisotestomgeving, logged in as admin.
Installed via Plugins > Upload over 2.2.0 (zip identical to the built and tested package).
Plugin active, version 2.2.1.

## Results (automated comparison against `baseline-2.1.3.json`)

| Scenario | Result |
| --- | --- |
| S1 EUR 0.60 | identical |
| S2b EUR 52.75 | identical |
| S2 exactly EUR 65.00 | identical |
| S3 EUR 65.60 | identical |
| G1 giftcard EUR 75 only | identical |
| G2 giftcard + EUR 52.75 | identical |
| G3 giftcard + EUR 65.00 | identical |

Checked per scenario: cart total, shipping total, and for NL/BE/DE the progress
message, percent, remaining, shipping saving, show/show_progress, upsell count,
giftcard exclusion fields and eligible count.

The first automated run flagged the two "Voeg ... toe" messages. Cause: the
hand-transcribed baseline used a normal space after the euro sign, while
`wc_price` outputs a non-breaking space (also in 2.1.3). Baseline corrected.

## Display
- Home page, narrow window (609 px): bar 171 px, "You have free shipping 🎉",
  carousel 1 product per slide, Sydney counter 5 (giftcard + 4 goods). No plugin
  asset files requested (none were enqueued in 2.1.3/2.2.0 either).
- No 2.1.3 reference exists yet for the narrow layout; this run is the reference.

## Console
Same single exception as on 2.2.0 from Sydney Pro II `functions.min.js`
(addEventListener on null). Theme script, not this plugin.
