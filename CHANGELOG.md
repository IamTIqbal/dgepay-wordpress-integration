# Changelog

## 1.1.0 — 2026-12-24 (security release)

**Upgrade immediately.** In 1.0.0 the payment callback was trusted without
any server-to-server verification: anyone who knew or guessed an order ID
could mark an order as paid (or cancel/fail it) with a forged callback
request, without paying. If you ran 1.0.0 in production, upgrade and
review past orders for payments you cannot match to DGePay settlements.

### Security
- Callback handling rewritten: browser callback parameters are now used
  only to locate the transaction. Orders are completed/cancelled only
  after server-to-server verification via `getTransactionStatus()`
  confirms the status, the `unique_txn_id` stored on the order, and the
  amount in minor units (paisa). Unverified, mismatched, or unknown
  results leave the order unpaid for manual review.
- Orders are resolved only via the stored `_dgepay_unique_txn_id` meta,
  never via a caller-supplied order ID. Paid/refunded orders can no
  longer be cancelled, failed, or re-completed via callback; verified
  replays are idempotent. The order-received URL (order key) is no longer
  handed to unverified callers.
- Fresh `unique_txn_id` per payment attempt, with amount/currency
  snapshot stored on the order and checked at verification.
- `base_url` setting must be `https://` (validated on save and before
  every API call); credentials are never sent over cleartext.
- Guests no longer share `unique_user_reference` `"0"`.
- Bundled SDK synced with the dgepay-php-client v1.0.1 callback
  verification security guidance; ABSPATH guards added to all includes.

### Fixed / changed
- Correct PHP requirement: **PHP 8.0+** (README previously claimed 7.4+,
  which fatals). Plugin headers completed (Requires PHP/WP/WC, Text
  Domain, License); HPOS and Checkout Blocks compatibility declared.
- Blocks integration class is no longer loaded unconditionally; gateway
  registration is guarded so it happens exactly once.
- Removed dead `admin/settings-page.php` (never included).
- Gateway defaults to disabled until credentials are configured;
  `process_payment()` refuses orders that do not need payment.
- Assets enqueued only on checkout, with the plugin version.
- Added `readme.txt`, `SECURITY.md`, CI (PHP 8.0–8.4 lint + tests), and
  standalone tests for the verification decision logic (`tests/run.php`).

## 1.0.0 — 2026-03-17

- Initial release. **Contains the critical callback-verification flaw
  fixed in 1.1.0; do not use.**
