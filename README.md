# Shipping Evidence for WooCommerce

Shipping Evidence adds a read-only panel to WooCommerce order editors. It summarizes the shipping method, amount, taxes, saved shipping metadata, destination, and products. Store managers can copy or download a redacted TXT or JSON report for one order at a time.

The plugin reads orders through WooCommerce CRUD objects, so it works with HPOS and legacy order storage. It does not query shipping services, change orders, save report copies, or send telemetry.

## What it shows

- Shipping method title, method ID, instance ID, line total, and tax amount.
- Carrier, service, rate, rule, package, quote, and shipping-class values when matching metadata was saved on the shipping line.
- Each field as Present, Not stored, or Unknown. The plugin does not guess which carrier or rule produced a rate.
- The order's product names, variations, and quantities, plus current catalog SKU, weight, dimensions, and shipping class when available. The panel labels catalog values because WooCommerce does not preserve an order-time snapshot for all of them.
- Shipping country and region, with an optional masked postcode prefix.
- Other compatible shipping-line metadata in a collapsed disclosure. Sensitive keys and values matching order details are filtered and values are truncated.
- A report with the order ID, WordPress, WooCommerce, PHP, and order-storage versions.

## Reports and privacy

Customer names, email addresses, phone numbers, street addresses, and full postcodes are excluded or masked in copied and downloaded reports. Those protections cannot be disabled. Other stored shipping-line fields are excluded from a report by default; a store manager can include them for that order. All report generation happens in the browser from the already-visible order evidence.

The order screen itself requires the normal WooCommerce `edit_shop_orders` capability. Settings use the WooCommerce settings interface and `manage_woocommerce` capability. The plugin creates no order metadata, custom tables, logs, or remote requests. Uninstall removes the two report preferences.

## Installation

1. Upload the ZIP in **Plugins → Add New Plugin → Upload Plugin**.
2. Activate WooCommerce, then activate Shipping Evidence for WooCommerce.
3. Open **WooCommerce → Orders**, then open an order with a shipping line.
4. Expand **Shipping Evidence**. The report actions are at the bottom of the panel.
5. Set the default metadata and postcode preview behavior in **WooCommerce → Settings → Shipping Evidence**.

## Compatibility notes

The panel reads standard WooCommerce order and shipping-line data. Carrier, service, rate, rule, package, and quote fields appear only when a shipping extension saves recognizable metadata on the shipping line. Extensions that store evidence in logs or remote systems will be reported as not stored here. The plugin does not promise compatibility with every shipping extension.

HPOS is declared compatible. This build targets WooCommerce 8.0 and later and PHP 7.4 and later. The current local validation target is WordPress 7.1.2 and WooCommerce 11.1.2; a Woo Marketplace submission still needs its vendor QIT and review process.

## Settings

- **Include other stored fields by default:** off by default; can be changed for each report in the order panel.
- **Postcode preview:** hidden, first character, or first two characters. All remaining characters stay masked.

## Development notes

- Plugin slug and text domain: `shipping-evidence-for-woocommerce`.
- Main code is in `includes/` and admin assets are in `assets/`.
- No third-party runtime libraries are bundled.
- See `readme.txt` for the WordPress plugin readme and `changelog.txt` for release notes.

## WordPress.org directory media

`wporg-assets/` contains the correctly named directory banners, icons, and screenshots. Keep these files outside the plugin install package. For a WordPress.org SVN checkout, copy the image files into the checkout's top-level `assets/` directory (alongside `trunk/` and `tags/`), not into `trunk/assets/`. Screenshot captions and numbering are in `readme.txt`.
