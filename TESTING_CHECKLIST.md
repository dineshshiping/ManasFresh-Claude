# Manual acceptance checklist

Use a staging copy in `development` with dummy OTP `123456`, UPI + bank + wallet + COD enabled,
Partial Advance enabled (20 %, min ₹100, min order ₹500, balance modes `both`), and pincodes
`411001` (zone 1, `full`), `400001` (zone 2, `advance_only`), `411002` (zone 1, `none`). Seller in
Maharashtra (27) with a valid GSTIN. Product: ₹1000, GST 5 %, 1.2 kg, 30×20×15 cm.

After **every** step open Admin → Orders → the order and confirm there is no red "Reconciliation
problem" box.

## Installer

- [ ] Fresh hosting: all 6 steps complete; `/install/` then returns 404.
- [ ] Wrong setup token is refused.
- [ ] Database with a foreign table is refused in step 3.
- [ ] MySQL with binary logging and no SUPER: step 3 stops with the trigger message; after setting
      `log_bin_trust_function_creators=1` **Retry** finishes without re-creating existing tables.
- [ ] Step 6 shows protected paths (includes/, database/, vendor/, …) as 403/404.
- [ ] Two browsers on step 6 press Finish together: one succeeds, the other is told it was finished.

## Storefront

- [ ] Home, categories, product list (search, category, price range, in-stock, every sort), product
      page with images, MRP strike-through, JSON-LD (view source), canonical link.
- [ ] `products.php?min_price=abc` shows a clear 422 message.
- [ ] Pincode check: 411001 → COD available; 400001 → COD only with advance; 411002 → no COD;
      unlisted pincode follows the "not in the list" settings.
- [ ] Guest "Add to cart" → login → item is in the cart → back on the same product page.
- [ ] Cart quantity limits (stock, 50), remove asks for confirmation.
- [ ] Keyboard only: Tab through login and the whole checkout; focus is always visible.
- [ ] `sitemap.xml`, `robots.txt`; policy pages including the public `page.php?slug=account-deletion`.

## Checkout examples (exact amounts)

- [ ] Address 411001, **Full + UPI**: shipping ₹60, total **₹1060.00**.
- [ ] Full + COD: shipping ₹120 (₹90 + ₹30 fee), total **₹1120.00**.
- [ ] Partial Advance, balance on delivery: total **₹1120.00**, advance **₹224**, balance **₹896.00**;
      tax details show CGST **₹26.66**, SGST **₹26.67**, taxable **₹1066.67**.
- [ ] Switching balance mode to online changes shipping to ₹60 (prepaid rate) immediately.
- [ ] Product priced ₹455.50 (plus shipping below ₹500): Partial Advance not offered.
- [ ] Fixed advance ₹300 on an order total of ₹280: Partial Advance not offered.
- [ ] 400001: no "Cash on delivery" under Full; Partial Advance + COD offered.
- [ ] Remove the seller GSTIN: a Delhi address is refused with a clear message.

## Every payment plan end to end

For each: place → (verify) → processing → ship (invoice) → deliver; and separately cancel and RTO.

- [ ] **Full + wallet**: confirmed immediately; wallet debited once; ship → Tax Invoice.
- [ ] **Full + UPI**: pending with expiry; UPI link and QR show the exact amount; upload screenshot;
      replace it (history shows the old file name); admin rejects (reason) → customer sees red
      banner + upload again; admin verifies → confirmed, Payment Receipt number.
- [ ] **Full + bank transfer** with a PDF proof.
- [ ] **Full + COD**: confirmed at placement; deliver marks COD collected.
- [ ] **Partial + COD balance** (UPI advance): advance verified → confirmed; ship; deliver → paid.
- [ ] **Partial + COD balance** (wallet advance): confirmed at placement.
- [ ] **Partial + online balance**: ship is blocked (`BALANCE_UNPAID`) until the balance is paid;
      choose UPI, then change to bank, upload proof, admin verifies, ship.
- [ ] Online balance paid from wallet works instantly.
- [ ] Balance reminder emails 2 days before and on the due date (run `php bin/cron.php`);
      Admin → Orders → "Balance overdue" filter.
- [ ] Customer cancels a confirmed order → full amount back in the wallet exactly once; stock back.
- [ ] Admin cancels a processing order (reason required).
- [ ] RTO on a partial-advance order: deduction above min(paid, shipping) is refused; with ₹120
      deduction the refund is ₹104, Credit Note shows "RTO charge retained".
- [ ] Unpaid UPI order past `payment_expires_at` is cancelled by cron; an order with an uploaded
      proof is **not**.
- [ ] Two admin tabs verify the same proof: second one gets "changed by someone else".
- [ ] Shipping override before any payment is verified: GST recalculated, difference in the last
      unpaid row; refused after a verification.
- [ ] Order above the e-way bill threshold asks for the e-way confirmation before shipping.
- [ ] Documents print in A4 and 80 mm: Tax Invoice (HSN summary), Bill of Supply (0 % items), Sales
      Bill (no GSTIN), Payment Receipt, Credit Note, packing slip (no number).

## Wallet

- [ ] Top-up with screenshot → admin approves → balance + receipt; second approve refused.
- [ ] Withdrawal holds the amount immediately; admin views payout details (audit log entry
      `wallet.payout_details_viewed`), marks paid with UTR.
- [ ] Withdrawal rejected → amount returned; customer cancel of a pending request → returned once.
- [ ] Admin cannot approve their own request. Reconciliation report shows no mismatches.

## Accounts and security

- [ ] OTP for the admin's phone number looks exactly like a normal one but never signs in.
- [ ] Blocked customer cannot sign in; blocking signs them out everywhere.
- [ ] Change phone: verify the current number, then the new one; a number used by another account is
      refused and the first verification is still valid for a retry.
- [ ] "Sign out of all devices" signs out a second browser.
- [ ] Delete account refused with an open order or wallet balance; otherwise data is anonymised and
      the account-deletion page explains what is kept.
- [ ] Admin login: 5 wrong passwords in 15 minutes → locked out (429); idle 2 hours → signed out.
- [ ] Maintenance mode: storefront shows the maintenance page, API returns 503, policy pages and
      `api/init/settings.php` still work, signed-in admin can browse the store.
- [ ] Upload a `.php`, an SVG, a 4001 px image and an animated WebP: all refused.
- [ ] Payment proofs download only as attachments and only for the owner (another customer gets 404).
- [ ] View source: no inline scripts or event handlers; response headers include CSP,
      `X-Frame-Options: DENY`, `nosniff`, HSTS on HTTPS.
