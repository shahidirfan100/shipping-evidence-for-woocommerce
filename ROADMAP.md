# Shipping Evidence for WooCommerce roadmap

## WordPress.org priorities for 12 December 2026

GitHub readme stable tag **1.0.1**. [Directory snapshot](https://wordpress.org/plugins/shipping-evidence-for-woocommerce/) **1.0.1**, fewer than 10 active installations.

Start with the support ticket asking why a customer paid a particular shipping charge. Separate stored facts from missing quote data. A carrier tracking number cannot explain the checkout rate.

### Alternatives a user might consider

| Directory listing | Documented workflow | Active installs |
| --- | --- | --- |
| [Listing](https://wordpress.org/plugins/woo-advanced-shipment-tracking/) | Advanced Shipment Tracking adds tracking numbers and communicates shipment details to customers. | 70,000+ |
| [Listing](https://wordpress.org/plugins/woo-orders-tracking/) | Trakoo handles tracking records, carrier updates and order tracking workflows. | 10,000+ |

These are published descriptions and rounded install bands observed on the review date. They do not measure search position or comparative performance.

### Next two decisions

1. **First release check** — Compare identical flat-rate, pickup, split-shipment and missing-data orders under HPOS and legacy storage. Require matching totals and zero order writes.
2. **Next milestone** — Check copy, TXT and JSON results against the same expected fields. Require consistent postcode masking and no customer contact details. Document optional field behavior.

### Listing experiment

- **Proposed short description** — Review stored WooCommerce shipping charges, taxes and missing details. Copy a redacted report without changing the order.
- **First screenshot** — Show an order with two shipping lines and an absent service code. Put the masked support report beside the order panel.
- **FAQ to answer** — Can this recover a carrier quote that the order never stored?

Record the first 20 WordPress.org results for “WooCommerce why was shipping charged” in the same locale each week for eight weeks. Record absence as outside the first 20. Keep the slug fixed. Compare four weeks before and after the description change, log release dates and track the public install band. Treat 10+ active installs as a planning target, not a prediction. If visibility improves without a band change, observe five first-time users attempting the pictured task before adding features.

## Pre-release browser quality gate (proposed 28 December 2026)

Before the next release, require the existing `wordpress-72.yml` workflow on the exact main commit. The three checkout-local WooCommerce/PHP/WordPress fixtures cover the advertised minimum and current tested stack, including legacy and HPOS order storage. The Chromium suite captures Console, Runtime and Network DevTools events; fails on local HTTP errors, network failures and uncaught script errors; checks plugin-owned layout, serious/critical WCAG violations and a broad page-load timeout at desktop, tablet and phone widths; and archives synthetic test evidence and PHP diagnostics. Third-party browser requests are blocked for isolation and recorded, with plugin-initiated external requests treated as errors. Existing PHP lint, activation/deactivation and official Plugin Check remain required. Browser timings are CI diagnostics, not claimed production benchmarks.

Exercise privacy-safe TXT/JSON download and clipboard, order data preservation, empty and split shipments, redirected settings save, merchant permissions and unrelated-page assets. Full extension interoperability remains a separate roadmap test.
