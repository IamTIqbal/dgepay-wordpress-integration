# Security Policy

This is an unofficial WooCommerce payment gateway for DGePay. Payment code
is security-sensitive: please report vulnerabilities privately.

## Reporting a vulnerability

Do **not** open a public issue for a security problem. Instead, use
GitHub's private vulnerability reporting for this repository
(Security tab → "Report a vulnerability"), or contact the maintainer via
https://tamimiqbal.com.

Please include the plugin version, WordPress/WooCommerce/PHP versions, and
steps to reproduce. You should receive an acknowledgement within a few
days.

## Supported versions

Only the latest release is supported. Security fixes are released as a new
version; always upgrade promptly when a release is marked as a security
release.

## Security model (summary)

The DGePay browser callback is **not** trusted: orders are credited,
cancelled, or failed only after server-to-server verification
(`getTransactionStatus`) confirms the status, the stored `unique_txn_id`,
and the amount in minor units. See `handle_callback()` in
`includes/class-payment.php`.
