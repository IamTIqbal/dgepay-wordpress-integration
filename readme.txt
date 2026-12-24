=== DgePay Payment Gateway (Unofficial) ===
Contributors: tamimiqbal
Tags: woocommerce, payment gateway, dgepay, bkash, nagad
Requires at least: 6.0
Requires PHP: 8.0
Stable tag: 1.1.0
License: MIT
License URI: https://opensource.org/licenses/MIT

Unofficial DGePay payment gateway for WooCommerce (Classic + Blocks checkout).

== Description ==

Accept payments via the DGePay Payment Gateway API (Bangladesh), including
bKash, Nagad, and other MFS providers. This is an unofficial community
integration, not affiliated with or endorsed by DGePay or Bangladesh Bank.

Orders are credited only after server-to-server verification with DGePay
(status, transaction ID, and amount) — the browser callback alone is
never trusted.

Requirements: WordPress 6.0+, WooCommerce 7.0+, PHP 8.0+ with cURL and
OpenSSL.

== Installation ==

1. Upload the plugin folder to /wp-content/plugins/ and activate it.
2. Go to WooCommerce > Settings > Payments and enable DGePay.
3. Enter your DGePay Client ID, Client Secret, and Client API Key.

== Changelog ==

= 1.1.0 =
Security release: server-to-server callback verification before crediting
orders. See CHANGELOG.md. Upgrade immediately from 1.0.0 and review past
orders.

= 1.0.0 =
Initial release (contains a critical callback flaw; do not use).

== Upgrade Notice ==

= 1.1.0 =
SECURITY: 1.0.0 trusted unverified payment callbacks, allowing unpaid
orders to be marked paid. Upgrade immediately and review past orders
against DGePay settlements.
