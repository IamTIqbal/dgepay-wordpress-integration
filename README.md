# DGePay WordPress Payment Gateway (Unofficial)

⚠️ Disclaimer  
This is an unofficial community-driven integration for DGePay.  
This project is not affiliated with or endorsed by DGePay or Bangladesh Bank.

> **Developer:** [Tamim Iqbal](https://tamimiqbal.com) — IT Manager & AI Developer

> **⚠️ Security release 1.1.0:** version 1.0.0 trusted unverified payment
> callbacks, so an unpaid order could be marked paid with a forged callback
> request. Upgrade immediately and review past orders against DGePay
> settlements. See [CHANGELOG.md](CHANGELOG.md).

A WooCommerce payment gateway plugin for the **DGePay Payment Gateway API** (Bangladesh). Supports **bKash**, **Nagad**, and other MFS (Mobile Financial Service) providers through the DGePay payment aggregator.

## Table of Contents

- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Quick Start](#quick-start)
- [Laravel Integration](#laravel-integration)
- [API Reference](#api-reference)
  - [Authentication](#authentication)
  - [Initiate Payment](#initiate-payment)
  - [Handle Callback](#handle-callback)
  - [Check Transaction Status](#check-transaction-status)
  - [Utilities](#utilities)
- [Payment Flow](#payment-flow)
- [Status Codes](#status-codes)
- [Gotchas & Troubleshooting](#gotchas--troubleshooting)
- [Security Notes](#security-notes)
- [Testing](#testing)
- [Changelog](CHANGELOG.md)
- [License](#license)

## Features

- Unofficial DGePay gateway for WooCommerce
- Classic Checkout and WooCommerce Blocks checkout supported
- Secure API communication (signature + AES encryption)
- Redirect-based payment flow with callback handling
- Server-to-server payment verification before any order is credited
- HPOS (custom order tables) compatible

## Requirements

- WordPress 6.0+ (recommended)
- WooCommerce 7.0+ (recommended)
- PHP 8.0+ with cURL and OpenSSL enabled

## Installation

1. Upload the plugin folder to `/wp-content/plugins/dgepay-wordpress-integration`.
2. Activate via WordPress **Plugins** menu.
3. Go to WooCommerce → Settings → Payments and enable **DGePay**.
4. Enter your DGePay credentials:
   - Client ID
   - Client Secret
   - Client API Key
   - Base API URL (default provided)

## Quick Start

- Add products to cart and proceed to checkout.
- Select **DGePay** and place order.
- Customer is redirected to DGePay for payment.
- On return, the plugin verifies the payment server-to-server with DGePay
  (status, transaction ID, and amount) and only then marks the order paid.
  Unverified callbacks never change an order's status.

## Laravel Integration

If you are looking for the Laravel/PHP SDK (not this plugin), use:

- GitHub: `IamTIqbal/dgepay-php-client`
- Composer: `tamimiqbal/dgepay-php`

## API Reference

### Authentication
Handled automatically by the embedded DGePay SDK during payment initiation.

### Initiate Payment
The plugin creates a payment request and redirects the customer to DGePay.

### Handle Callback
The callback endpoint is:

`https://your-site.com/?wc-api=dgepay_callback`

The callback arrives through the customer's browser and is **not**
authenticated, so its parameters are used only to locate the transaction.
The plugin then calls `getTransactionStatus()` server-to-server and
credits the order only if the verified status is success, the verified
`unique_txn_id` matches the value stored on the order, and the verified
amount equals the order amount in minor units (paisa). Verified
cancellations cancel the order; anything else leaves it unpaid for
manual review.

### Check Transaction Status
Available via the SDK methods in `includes/class-dgepay-sdk.php`.

### Utilities
Includes transaction ID generation and helper methods via the SDK.

## Payment Flow

1. Customer checks out → DGePay selected.
2. Plugin authenticates and creates payment.
3. Customer pays on DGePay webview.
4. DGePay redirects to the callback.
5. Plugin verifies the transaction server-to-server with DGePay.
6. Only a verified result updates the order status in WooCommerce.

## Status Codes

- `3` = Success
- `8` = Cancelled

## Gotchas & Troubleshooting

- Make sure credentials are correct (test vs production).
- Ensure SSL is enabled for callback URL.
- Keep store currency consistent with DGePay account settings.

## Security Notes

- Never trust the browser callback: this plugin credits orders only after
  server-to-server verification (see Handle Callback above).
- Do not hardcode credentials in files.
- Use HTTPS for all callbacks and checkout pages. The Base API URL must be
  `https://`; the plugin rejects anything else.
- Report vulnerabilities privately — see [SECURITY.md](SECURITY.md).

## Testing

- `php tests/run.php` — standalone tests for the verification decision
  logic (no WordPress install needed). CI runs these plus `php -l` on
  PHP 8.0–8.4.
- Use DGePay sandbox credentials where available.
- Test Classic and Blocks checkout flows.

## License

MIT License. See LICENSE file for details.
