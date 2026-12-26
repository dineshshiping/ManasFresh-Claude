# ManasFresh – organic e-commerce website (website only, no mobile app)

India-only store for organic products: storefront, customer account, admin panel, JSON API, web/CLI
installer, cron jobs, tests and CI. Plain PHP 8.1–8.4 + MySQL/MariaDB, Bootstrap 5.3, no framework,
no build step.

This repository also contains the two specification prompts it was built from:

- `ManasFresh_Website_Prompt_v3.md`: website only (this implementation).
- `ManasFresh_Website_App_Prompt_v3.md`: website + Flutter app (not implemented here; the API is ready
  for a later token-auth migration, see `database/migrations/README.md`).

Quick start: see [QUICKSTART.md](QUICKSTART.md). Firebase OTP: [FIREBASE.md](FIREBASE.md).
Manual acceptance tests: [TESTING_CHECKLIST.md](TESTING_CHECKLIST.md).

## Features

- **Catalog**: categories (one sub-level), products with GST-inclusive MRP/sale price, HSN, GST rate,
  weight and box size, up to 8 images, FULLTEXT + LIKE search, filters, 5 sorts, pincode check.
- **Payments**: wallet, UPI (exact-amount `upi://` link + QR, proof upload), bank transfer (proof),
  cash on delivery, and **Partial Advance** (advance now, balance on delivery or online before
  dispatch). Every order has `order_payments` rows that always add up to the order total.
- **Shipping**: integer-gram actual/volumetric/chargeable weight, slabs per zone, extra-kg, COD rate
  and fee, minimum charge, fallback zone, per-pincode COD policy (`none` / `full` / `advance_only`)
  and separate rules for pincodes that are not in the list.
- **GST**: CGST+SGST or IGST by GST state code, half-up per line, alternating odd paisa, shipping as a
  composite supply at the principal item's rate, HSN summary. Tax Invoice / Bill of Supply / Sales
  Bill at dispatch, Payment Receipts, Credit Notes on RTO, consecutive numbers per financial year
  (`MFI/2627/000001`). A4 and 80 mm thermal print layouts.
- **Wallet**: append-only ledger (DB triggers), top-ups with screenshot, withdrawals with an immediate
  hold and AES-256-GCM encrypted payout details, refunds, manual adjustments, reconciliation report.
- **Accounts**: mobile OTP (SMS webhook, Firebase, or dummy in development), identical OTP responses
  for every phone, re-verification grants (10 min, single use) for phone change, sign out
  everywhere and self-service account deletion (anonymisation).
- **Admin**: dashboard, orders with payments panel (verify / reject / audited manual override),
  transitions, RTO form, shipping override, packing slip; products, categories, slides, blog, policy
  pages, pincodes (CSV upsert), shipping zones/rates, wallet requests, customers, settings (9 tabs,
  live partial-advance calculator), email outbox, audit log, maintenance (maintenance mode,
  migrations, installer upgrade/reset mode).
- **Compliance**: seller details and grievance officer in the footer, policy pages (privacy, terms,
  refund, shipping, grievance, public account-deletion page), proofs kept 6 years.
- **SEO / a11y**: canonical URLs, Product JSON-LD, sitemap.xml, robots.txt; skip link, keyboard
  checkout, visible focus, `aria-describedby` errors.

## Architecture

```
/                 storefront pages (index, products, product, categories, cart, checkout, login,
                  blogs, blog, about, contact, page, maintenance, sitemap, robots)
api/              JSON API – one file per route, each calls includes/Http/Api.php
user/             customer pages (shells filled by assets/js/store.js) + documents + proof download
admin/            server-rendered admin forms calling services directly (CSRF + audit log)
install/          6-step web installer, reset
includes/Core/    Config, Database, Settings, Session, Csrf, Auth, Request, Url, Money, Phone, Time,
                  Validator, Logger, ErrorHandler, SecurityHeaders, ApiException, IndianStates,
                  RateLimiter, Crypto
includes/Services/ Catalog, Cart, Address, Shipping, Gst, Order, Payment, PartialAdvance, Wallet,
                  DocumentNumber, Invoice, Upi, Otp, Firebase, Upload, Email, Content, Settings, User,
                  AdminAuth, Audit, Idempotency, Cleanup, Cron, HtmlSanitizer
includes/Install/ Migrator, Installer, SqlSplitter
includes/Http/    Api, ApiContext, Page, AdminPage
includes/views/   store/, user/, admin/, install/, documents/, emails/
database/         schema.sql, seed.sql, reset.sql (verbatim from the spec), migrations/
bin/              install-cli.php, migrate.php, cron.php, cleanup.php, admin-password.php
tests/            Unit/, Integration/ (real DB, parallel processes), Http/ (black box), tools/
```

Rules that apply everywhere:

- Money is **integer paise** in PHP, `DECIMAL(12,2)` in MySQL, decimal strings in JSON. Weights are
  integer grams. No floats in calculations.
- The DB session runs in UTC (`SET time_zone = '+00:00'`); display, document dates, financial year and
  order-number dates use the store time zone (default `Asia/Kolkata`).
- Prepared statements only; column/sort names come from allowlists.
- Every mutation runs in a transaction with a fixed lock order (order → user → payment rows →
  products; placement: user → cart → products) and retries deadlocks up to 4 times.
- Config lives in the private directory as `config.php` (PHP `exit` header + JSON) and is read with
  `file_get_contents`, so OPcache never serves a stale copy.

## Order and payment states

| From | To | Who | Notes |
|---|---|---|---|
| pending | confirmed | system / admin | first required payment verified; COD and wallet orders are confirmed at placement |
| pending | cancelled | customer / admin / system | system = unpaid UPI/bank order after `unpaid_order_expiry_hours` (never when a proof is waiting) |
| confirmed | processing | admin | |
| confirmed | cancelled | customer / admin | amount paid is refunded to the wallet once |
| processing | shipped | admin | courier + tracking; prepaid must be paid; online balance verified; invoice number issued |
| processing | cancelled | admin | reason required |
| shipped | delivered | admin | COD rows become verified; `sold_count` increases |
| shipped | returned | admin | RTO: restock yes/no, deduction ≤ min(paid, shipping) for partial advance, credit note |

`payment_status` is computed in one place (`Order::computePaymentStatus`): `pending`,
`proof_uploaded`, `partially_paid`, `paid`, `failed`, and for closed orders `void`, `refunded`,
`partially_refunded`, `retained`.

Payment row status: `awaiting_payment → proof_uploaded → verified`, `proof_uploaded → rejected →
proof_uploaded`, unpaid rows become `cancelled` on cancel/return.

## JSON API

Envelope (never 204): `{"success": true, "message": "OK", "data": {...}, "error_code": null}`;
failures have `data: null`, a stable `error_code` and, for 422, an `errors` object.
Mutations need the session cookie and `X-CSRF-Token` (from `auth/session.php`).
`Idempotency-Key` (8–128 chars) is required where noted; a replay returns the stored response with
`Idempotent-Replayed: true`, a different body with the same key returns 409.

| Method | Path | Auth |
|---|---|---|
| GET | `api/auth/session.php` | public |
| POST | `api/auth/request-otp.php` `{phone, purpose}` | public (CSRF); `reauth`/`change_phone` need auth |
| POST | `api/auth/verify-otp.php` `{challenge_id, phone, otp}` | public (CSRF) |
| POST | `api/auth/firebase-exchange.php` `{id_token}` | public (CSRF) |
| POST | `api/auth/logout.php` | auth |
| POST | `api/auth/reauth.php` `{challenge_id, otp}` or `{firebase_id_token}` | auth |
| POST | `api/auth/logout-all.php` `{reauth_challenge_id}` | auth |
| GET | `api/init/settings.php`, `home.php`, `about.php`, `blogs.php`, `blog.php`, `page.php`, `pincode.php` | public |
| GET | `api/catalog/categories.php`, `products.php`, `product.php` | public |
| GET / POST / PATCH / DELETE | `api/cart/index.php`, `add.php`, `update.php`, `remove.php` | auth |
| POST | `api/checkout/quote.php` | auth |
| POST | `api/checkout/place-order.php` | auth + Idempotency-Key |
| POST | `api/checkout/payment-proof.php` (multipart) | auth (Idempotency-Key optional) |
| POST | `api/checkout/pay-balance.php` | auth + Idempotency-Key |
| POST | `api/checkout/cancel.php` | auth + Idempotency-Key |
| GET / PATCH | `api/user/profile.php` | auth |
| POST | `api/user/change-phone.php` | auth |
| POST | `api/user/delete-account.php` | auth |
| GET / POST / PATCH / DELETE | `api/user/addresses.php[?id=]` | auth |
| GET | `api/user/orders.php`, `api/user/order.php?id=` | auth (owner) |
| GET | `api/wallet/transactions.php` | auth |
| GET / POST | `api/wallet/requests.php` (POST multipart top-up) | auth; POST needs Idempotency-Key |
| POST | `api/wallet/cancel-request.php` | auth + Idempotency-Key |
| POST | `api/wallet/withdrawals.php` | auth + Idempotency-Key |

Status codes: 400 invalid JSON, 401, 403 (CSRF), 404 (not found or not owned), 405, 409 (duplicate,
stale, key reuse, state conflict), 413, 415, 422 (validation, including unknown fields and any
client-sent price/total/tax/shipping/status/discount field), 429, 503 (`MAINTENANCE_MODE`).

## Setup

See [QUICKSTART.md](QUICKSTART.md). In short: `composer install --no-dev`, create an empty utf8mb4
database, create a setup token, open `/install/` (or run `php bin/install-cli.php`), then add the two
cron jobs.

## Tests

```
composer install
vendor/bin/phpunit --testsuite Unit
MF_TEST_DB_USER=... MF_TEST_DB_PASSWORD=... vendor/bin/phpunit --testsuite Integration   # uses/reset manasfresh_test
MF_HTTP_BASE_URL=http://127.0.0.1:8080/ MF_HTTP_DB_NAME=... vendor/bin/phpunit --testsuite Http
bash tests/tools/security-scan.sh
```

For local HTTP tests without Apache: `php -S 127.0.0.1:8080 -t . tests/tools/router.php` (the router
mirrors the `.htaccess` rules). CI (`.github/workflows/ci.yml`) runs lint, the security scan and all
three suites on 8 PHP/database combinations with Apache + PHP-FPM and the real `.htaccess`, plus a job
that proves the installer stops on missing trigger privileges and resumes.

## Assumptions

Where the specification was silent, these choices were made:

1. **CSP** adds `img-src 'self' data:` because Bootstrap's form controls use `data:` SVG icons, plus
   `object-src 'none'`, `base-uri 'self'`, `form-action 'self'`, `frame-ancestors 'none'`. QR codes are
   drawn on a `<canvas>` so no data-URI image is needed for them.
2. **Seller GSTIN snapshot**: `orders.seller_gstin` is stored only when GST is actually charged
   (`gst_enabled = 1` and a valid GSTIN). The dispatch document type is decided from that snapshot, so
   an order placed while GST was off always gets a Sales Bill.
3. **Inter-state block** applies only when the seller has no valid GSTIN and a seller state is set.
4. Item `gst_percent` on order lines is the rate actually applied (0 when GST is not charged).
5. **Payment reject reason** is limited to 500 characters (the `order_payments.reject_reason` column);
   other cancel/reject reasons allow 1000.
6. **E-way bill**: above the threshold the admin must tick "e-way bill is ready" before shipping.
7. **OTP limits for admin/blocked phones** are tracked in the file rate limiter so their timing and
   limits look the same as for normal phones (no DB row, no SMS).
8. `dummy` OTP mode is treated as disabled whenever `environment = production`.
9. The balance of an online-balance order can be paid only after the advance is verified.
10. Payment-proof uploads accept an optional `Idempotency-Key`; with it, a retried multipart request
    (new boundary, same file) replays the stored response.
11. Advance `fixed` values and `percent` values are whole numbers (the spec says advances are whole
    rupees).
12. Customers can save at most 20 addresses.
13. Upgrade mode in the web installer asks for an admin email and password; reset mode generates a
    fresh setup token shown once in Admin → Maintenance (and stored in the private directory).
14. Admin "Product" stock is changed only through the audited "Adjust stock" form, never by saving
    the product form (avoids overwriting stock sold in between).
15. `firebase/php-jwt` ^7 and `phpmailer/phpmailer` ^7 are used because all 6.x releases carry
    security advisories that Composer blocks by default.
