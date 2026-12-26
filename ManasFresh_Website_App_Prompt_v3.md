# ManasFresh वेबसाइट + Mobile App: Recreate Master Prompt (v3.6)

> यह पूरा document AI coding assistant को एक साथ दें। इस version में **website + Flutter mobile app (Android/iOS)** दोनों बनेंगे।
> सिर्फ़ website चाहिए तो दूसरी file `ManasFresh_Website_Prompt_v3.md` इस्तेमाल करें। दोनों में backend के नियम एक जैसे हैं।
> Database का पूरा SQL (schema, seed, reset) section 22 में है। Partial Advance (आंशिक अग्रिम) section 11 में है।

---

## 0. AI के लिए काम के नियम

1. आप एक senior PHP + MySQL engineer की तरह काम करें, और app के लिए senior Flutter engineer की तरह। हर file पूरी और चलने लायक दें। `TODO`, "यहाँ logic लिखें", dummy function या अधूरा code नहीं चलेगा।
2. यह document ही source of truth है। जहाँ यह कुछ नहीं कहता, वहाँ standard best practice अपनाएँ, और जवाब के अंत में "मान्यताएँ (Assumptions)" में लिख दें।
3. Section 22 का SQL **हूबहू** इस्तेमाल करें। Table, column या ENUM value के नाम न बदलें। कोई बदलाव ज़रूरी लगे तो code लिखने से पहले कारण के साथ पूछें।
4. Backend में कोई PHP framework नहीं (Laravel, Symfony आदि नहीं)। Composer सिर्फ़ इनके लिए:
   - runtime: `firebase/php-jwt` (Firebase ID token जाँच), `phpmailer/phpmailer` (email)
   - dev: `phpunit/phpunit`
5. Website frontend: server-rendered PHP templates, Bootstrap 5.3 और Bootstrap Icons, और QR के लिए `qrcode-generator` (MIT)। ये तीनों project में vendored हों, CDN नहीं। JavaScript plain हो, कोई build step नहीं।
6. Mobile app Flutter में बनेगा (section 26)। App वही JSON API इस्तेमाल करेगा जो website करती है। App के लिए अलग business logic या अलग endpoints नहीं; फ़र्क सिर्फ़ auth का है (Bearer token)।
7. Output section 25 के क्रम में दें। हर file उसके पूरे path के साथ दें। एक जवाब में सब न आए तो वहीं रुकें, और अगले जवाब में ठीक उसी file से आगे बढ़ें। अंत में सारी files की सूची (manifest) दें।

---

## 1. Project का परिचय

ManasFresh: organic products बेचने वाली India-only e-commerce website और mobile app।

- मुद्रा ₹ (INR)। सारी कीमतें **GST सहित** हैं।
- भुगतान: Wallet, UPI (manual, screenshot proof), Bank transfer (manual, proof), Cash on Delivery (COD), और **Partial Advance** (कुछ रकम अभी, बाकी बाद में)।
- Login: mobile OTP (SMS webhook या Firebase; development में dummy OTP)।

हिस्से:
- (a) Storefront
- (b) Customer account
- (c) Admin panel
- (d) JSON API
- (e) Web installer और CLI tools
- (f) Cron scripts
- (g) Tests और GitHub Actions CI
- (h) Flutter mobile app (Android + iOS), सिर्फ़ customer के लिए। Admin panel सिर्फ़ website पर है।

---

## 2. मुख्य फ़ैसले (जो बनाना है)

यह सूची एक नज़र में बताती है कि क्या बनाना है। हर बात का पूरा विवरण बताए गए section में है।

**Scope**
- Website (storefront, customer account, admin panel, JSON API, installer, cron, tests) और customer के लिए Flutter app (section 26)। App वही API इस्तेमाल करे; login Bearer token से (`access_tokens` table)।
- App शुरू होते ही version जाँचे; `app_min_version_android/ios` से पुराना हो तो "Update करें" screen।
- iOS build Xcode 26+ पर (Firebase iOS SDK के लिए)।
- Coupons/discounts नहीं; discount columns भी नहीं।

**भुगतान**
- Wallet, UPI, bank transfer, COD, और **Partial Advance** (section 11): advance अभी, balance delivery पर (COD) या dispatch से पहले online। हर order के payments `order_payments` table में।
- Pincode पर `cod_policy`: `none`, `full`, `advance_only` (section 11.4)। COD की अधिकतम सीमा `cod_max_order_amount`।
- जो pincode list में नहीं है (या जिसका zone नहीं/inactive है), उसके लिए admin अलग से तय करे: पूरा prepaid on/off (`unmapped_pincode_prepaid`) और COD policy `none`/`full`/`advance_only` (`unmapped_pincode_cod_policy`)। List में मौजूद पर बिना zone वाले pincode की COD उसकी अपनी policy से ज़्यादा कभी नहीं खुलती। जहाँ कोई भी भुगतान तरीका न बचे, वहाँ delivery नहीं (section 9)।
- UPI के लिए ठीक रकम वाला link (`upi://pay?...`) और QR code; app में "UPI app से pay करें" button (section 14)।
- UPI/bank के बिना भुगतान वाले orders `payment_expires_at` (default 24 घंटे) के बाद अपने आप cancel, stock वापस।
- Payment proof: JPEG/PNG/WebP या PDF, ≤ 5 MB।
- Wallet: top-up, और withdrawal (माँगते ही hold debit, admin payout करे, reject पर वापसी)। Withdrawal के bank/UPI details AES-256-GCM से encrypted (section 5.3, 13)। Customer अपनी pending request खुद cancel कर सके।

**Order**
- States: pending, confirmed, processing, shipped, delivered, returned (RTO), cancelled (section 12)।
- RTO पर restock का विकल्प, refund और कटौती के नियम (section 11.8)।
- Admin forms में stale detection `orders.row_version` से।
- Order number store timezone की date पर (section 12.2)।

**GST और documents** (CA से पक्का करें)
- Prices GST सहित। Shipping पर GST setting `shipping_gst_mode` से (`principal_rate` default, या `none`)।
- Address में state fixed list से (GST state code के साथ); CGST/SGST बनाम IGST `state_code` से।
- Dispatch (`shipped`) पर document: valid GSTIN + कोई taxable item → **Tax Invoice**; सारे items 0% → **Bill of Supply**; GSTIN नहीं → **Sales Bill**।
- **Payment Receipt** सिर्फ़ तब जब सच में पैसा आए: UPI/bank order payment verify होने पर, या wallet top-up approve होने पर।
- **Credit Note** जब invoice बन चुका order return (RTO) हो। RTO कटौती credit note पर अलग line में।
- Numbers लगातार, हर financial year में अलग, ≤ 16 अक्षर: `MFI/2627/000001` (`document_sequences` table, prefix 1–3 अक्षर)।
- GSTIN न हो तो default में delivery सिर्फ़ seller के राज्य में (`allow_interstate_without_gstin = 0`)।
- B2B customer के लिए address में optional company name और GSTIN; invoice पर छपे।
- `eway_bill_threshold` (default ₹50,000) से ऊपर के order पर dispatch से पहले e-way bill की चेतावनी।
- Payment proofs 6 साल रखें (`retention_proof_days` = 2190)।

**Login और account**
- Customer: mobile OTP (SMS webhook या Firebase; dummy सिर्फ़ development में)। Phone सिर्फ़ `+91` + 10 अंक।
- OTP request का जवाब हर phone के लिए एक जैसा, ताकि admin या blocked accounts पहचाने न जा सकें।
- Phone बदलने से पहले मौजूदा number से दोबारा जाँच, फिर नए number पर OTP।
- Play Store/App Store reviewers के लिए एक तय review phone + OTP (setting से, review के बाद बंद)। Review orders कभी ship/verify नहीं होते और 2 घंटे में अपने आप cancel होते हैं, इसलिए stock और invoice numbers पर असर नहीं।
- दोबारा जाँच (reauth) एक बार इस्तेमाल होने वाली 10 मिनट की grant देती है, जिससे phone change, logout-all और account delete होते हैं।

- Admin account storefront या app में OTP से login नहीं कर सकता।
- Customer OTP से दोबारा जाँच के बाद अपना account खुद delete (anonymize) कर सके। Open order या wallet balance हो तो पहले वह निपटाना होगा।
- Firebase से दोबारा जाँच में ID token 5 मिनट से पुराना न हो।
- App token 60 दिन, sliding expiry (इस्तेमाल होते रहने पर आगे बढ़े)।

**Technical**
- Config JSON में, PHP exit header के पीछे, `file_get_contents` से पढ़ी जाए (OPcache से पुरानी config न चले)।
- Installer trigger बनाने से पहले binlog/SUPER जाँचे, साफ़ message दे और resume हो सके।
- सारी settings base seed में; default timezone `Asia/Kolkata` (DB में UTC)। Firebase की सिर्फ़ public web keys, server पर कोई Firebase API key नहीं।
- Public endpoints के rate limit `storage/cache/ratelimit/` में file-based limiter से।
- API हर जवाब JSON envelope में दे। Documents website पर `user/` pages से; app के लिए API 5 मिनट वाला signed link दे।
- Emails `email_outbox` table से cron द्वारा (PHPMailer)।
- Active product के लिए weight > 0 और dimensions ज़रूरी।
- Seller details, grievance officer और policy pages (Consumer Protection (E-Commerce) Rules 2020)। SEO: sitemap, robots.txt, canonical, Product JSON-LD।

---

## 3. Hosting और tech requirements

- PHP 8.1 से 8.4, extensions: `pdo_mysql, json, mbstring, openssl, fileinfo, curl, gd` (GD में JPEG, PNG, WebP)।
- MySQL 5.7, 8.0, 8.4 या MariaDB 10.3 से 11.4। InnoDB, utf8mb4। DB user के पास CREATE, ALTER, INDEX, REFERENCES, TRIGGER privileges हों।
- Apache 2.4, `AllowOverride All`, mod_rewrite और mod_headers। `upload_max_filesize ≥ 6M`, `post_max_size ≥ 8M`।
- Site domain root पर भी चले और sub-directory (`/shop/`) में भी। Base path config से आएगा, कहीं hard-code नहीं।
- HTTPS production में ज़रूरी है। Development में `http://localhost` चलेगा।
- App toolchain: Flutter stable (3.50 या नया) और Dart 3। JDK 17, Android SDK 36, Xcode 26+। Exact versions `pubspec.yaml` में pinned और `pubspec.lock` commit हो।

---

## 4. Folder structure

```
/                      storefront pages (index.php, products.php, product.php, cart.php, checkout.php, login.php,
                       blogs.php, blog.php, about.php, page.php, maintenance.php, sitemap.php, robots.php)
├── api/               JSON API (एक route = एक file; सब includes/Http/Api.php से चलें)
├── admin/             admin panel (server-rendered forms, session + CSRF, audit log; proof.php = private file download)
├── user/              customer pages (profile, addresses, orders, order, pay, wallet, change-phone,
│                      delete-account, invoice, credit-note, receipt, proof, document)
├── install/           installer (index.php 6 steps, reset.php)
├── includes/
│   ├── Core/          Config, Database (PDO), Settings, Session, Csrf, Auth, Request, Url, Money, Phone,
│   │                  Time, Validator, Logger, ErrorHandler, SecurityHeaders, ApiException, IndianStates
│   ├── Services/      Catalog, Cart, Address, Shipping, Gst, Order, Payment, PartialAdvance, Wallet,
│   │                  DocumentNumber, Invoice, Upi, Otp, Firebase, Upload, Email, Content, Settings, User,
│   │                  AdminAuth, Audit, Idempotency, Cleanup, Cron, HtmlSanitizer, Token
│   ├── Install/       Migrator, Installer, SqlSplitter
│   ├── Http/          Api, ApiContext, Page, AdminPage
│   └── views/         store/, user/, admin/, install/, documents/ (invoice, credit-note, receipt), emails/
├── config/            config.example.json (सिर्फ़ format; असली config private dir में, section 16)
├── database/          schema.sql, seed.sql, reset.sql, migrations/
├── assets/            css, js (api-client.js, store.js, admin.js), vendor/bootstrap, vendor/bootstrap-icons,
│                      vendor/qrcode-generator
├── uploads/images/    products/, categories/, blog/, slides/ (public, re-encoded, random नाम)
├── storage/           logs/, cache/, private/ (fallback private dir, .htaccess से deny)
├── bin/               install-cli.php, migrate.php, cron.php, cleanup.php, admin-password.php
├── tests/             Unit/, Integration/, Http/, tools/
├── app/               Flutter app (section 26)
└── .github/workflows/ci.yml
```

हर non-public folder (`includes`, `database`, `storage`, `bin`, `tests`, `config`, `vendor`, `app`) में deny-all `.htaccess` हो। `uploads/` में PHP execute नहीं होनी चाहिए।

---

## 5. Core नियम (हर जगह लागू)

### 5.1 पैसा (Money)
- PHP में पैसा हमेशा **integer paise** में रखें (`Money` class)। Float कभी नहीं।
- MySQL में `DECIMAL(12,2)`। JSON में decimal string (`"1120.00"`)।
- Rounding: "half up" on paise।

### 5.2 समय (Time)
- DB connection पर `SET time_zone = '+00:00'`। सारे `DATETIME` UTC में।
- API में timestamps `YYYY-MM-DDTHH:MM:SSZ` format में।
- Display, document date, financial year और order number की date: store timezone (`timezone` setting, default `Asia/Kolkata`)।

### 5.3 Security
- सिर्फ़ prepared statements। Column और sort नाम allowlist से।
- Output escaping context के हिसाब से। Rich content (blog, about, policies, `partial_advance_policy_text`) HTML sanitizer से। Allowlist: `p, br, strong, b, em, i, u, ul, ol, li, h2, h3, h4, blockquote`, `a[href, title]` (सिर्फ़ `http`, `https`, `mailto`, `tel` या relative; बाहरी links पर `rel="noopener nofollow"`), `img[src, alt]` (सिर्फ़ अपने `uploads/images/` से)। बाकी सब tags और हर `on*`/`style` attribute हटें।
- Headers: CSP (`default-src 'self'`; Firebase mode में सिर्फ़ ये जोड़ें: `script-src https://www.gstatic.com https://www.google.com https://apis.google.com`, `connect-src https://identitytoolkit.googleapis.com https://securetoken.googleapis.com https://www.googleapis.com`, `frame-src https://www.google.com https://{firebase_auth_domain}`), `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, HTTPS पर HSTS।
- Cookies: `MFSESS` (customer), `MFADMIN` (admin), `MFINSTALL` (installer)। सब HttpOnly, SameSite=Lax, HTTPS पर Secure, base path पर scoped।
- Login पर session id regenerate करें।
- Session auth के साथ हर POST/PATCH/DELETE पर CSRF token: forms में hidden field, API में `X-CSRF-Token` header।
- हर request पर session का `session_version` DB से मिलाएँ। मेल न खाए तो session खत्म।
- Bearer token (app):
  - 32 random bytes (base64url)। DB में सिर्फ़ SHA-256 रहे।
  - Expiry 60 दिन, sliding: इस्तेमाल के समय 30 दिन से कम बचे हों तो `expires_at` फिर से अब + 60 दिन। `last_used_at` हर 10 मिनट में ज़्यादा से ज़्यादा एक बार update हो।
  - Bearer requests पर CSRF नहीं लगता। Session और token अलग-अलग users के हों तो 401 `AUTH_CONFLICT`।
  - Logout पर वह token revoke। Logout-all, phone बदलने, account delete या block होने पर उस user के सारे tokens revoke + `session_version` +1।
- Uploads: MIME `finfo` और magic bytes से जाँचें, random नाम दें। SVG/PHP/double extension reject।
  - Images (JPEG/PNG/WebP, ≤ 5 MB): decode से पहले `getimagesize` से max 4000 × 4000 px; EXIF orientation लागू करें; animated WebP (VP8X header में animation flag) → 422 (GD उसे ठीक से नहीं पढ़ता); फिर GD से re-encode (metadata हटे)।
  - Payment proofs और top-up screenshots में PDF भी (≤ 5 MB, `%PDF-` से शुरू)। PDF re-encode नहीं होता, इसलिए सिर्फ़ private dir में और सिर्फ़ attachment के रूप में download।
- Payment proofs private directory में रहें और सिर्फ़ ownership जाँचकर download हों (`Content-Disposition: attachment`, `nosniff`)।
- Logs में password, OTP, token, bank account number या payout details कभी न लिखें।
- `wallet_requests.payout_details` encrypted रहे: AES-256-GCM, key = HKDF-SHA256(`app_secret_key`, info `payout-details`), हर record का अलग random nonce। Format `enc1:` + base64(nonce ‖ ciphertext ‖ tag)।
- Rate limits (OTP को छोड़कर, जो `otp_attempts` से गिने जाते हैं): `storage/cache/ratelimit/` में file-based limiter, key = SHA-256(trusted IP + endpoint), `flock` के साथ।
- Client IP: `REMOTE_ADDR`। सिर्फ़ जब वह `trusted_proxies` (config में CIDR list) में हो, तब `X-Forwarded-For` को दाएँ से पढ़ें और पहला untrusted IP लें।
- `app_secret_key` कभी न बदलें और backup में रखें। OTP hashes, payout details encryption और signed document links इसी पर निर्भर हैं; key खो जाए तो encrypted payout details वापस नहीं आएँगे।

### 5.4 Indian states
`IndianStates` class में 36 states/UTs के नाम उनके GST state code के साथ हों (जैसे `27 => Maharashtra`, `09 => Uttar Pradesh`, `07 => Delhi`)। Address और seller state सिर्फ़ इसी list से चुने जाएँ। DB में नाम और `state_code` दोनों रहें। Intra-state की जाँच `state_code` से होगी।

### 5.5 Validation और errors
- हर input server पर validate हो। Unknown fields → 422।
- Client से prices, totals, tax, shipping, status, discount या coupon भेजे जाएँ तो → 422 (`errors` में field का नाम)।
- Phone: सिर्फ़ India mobile। Input से spaces/dashes हटाएँ, `0`/`91` prefix संभालें, और store `+91` + 10 अंक (पहला अंक 6–9) के रूप में।
- Pincode: 6 अंक, पहला अंक 1–9।
- GSTIN (seller और buyer): 15 अक्षर का format और checksum; पहले 2 अंक उस state के GST code से मिलें।
- IFSC `^[A-Z]{4}0[A-Z0-9]{6}$`; bank account 9–18 अंक; UPI ID `^[a-zA-Z0-9._-]{2,256}@[a-zA-Z]{2,64}$`।
- Text की max लंबाई: order notes 500, cancel/reject reason 1000, `bank_reference` 150, `reference_note` 255, `device_name` 150। Control characters हटाएँ।
- `dummy_otp` ठीक 6 अंक।

---

## 6. Authentication

### 6.1 Customer (mobile OTP)
- `otp_mode`: `disabled`, `dummy`, `sms_webhook`, `firebase`। Production में `dummy` installer और settings दोनों में reject हो।
- Server सिर्फ़ चालू `otp_mode` का credential माने: `firebase` mode में OTP challenge, और `dummy`/`sms_webhook` mode में Firebase token → 422 `OTP_MODE_MISMATCH` (review phone का नियम अलग, नीचे)।
- हर verify (`verify-otp`, `reauth`, `change-phone`) में challenge का `purpose` और normalized `phone` endpoint से ठीक मेल खाएँ (`login` वाला OTP `reauth` या `change_phone` में नहीं चलेगा); मेल न हो तो `INVALID_OTP`।
- Server-side OTP (`dummy`, `sms_webhook`):
  - 6 अंकों का code। Hash: `password_hash(HMAC(app_secret_key, code))`।
  - `challenge_id` = 32 random bytes का hex।
  - Expiry `otp_expiry_minutes`। Resend cooldown। Rate limit phone पर प्रति घंटा और trusted IP पर प्रति घंटा।
  - Attempts गिनते समय row lock (`FOR UPDATE`)। Code एक बार ही इस्तेमाल हो।
- SMS webhook: `POST {to, message, sender_id}`, header `Authorization: Bearer <sms_webhook_token>`, timeout 10s। Fail हो तो `send_status=failed` और user को साफ़ message।
- Firebase: website पर Firebase JS SDK से और app में `firebase_auth` से phone auth। Server ID token को Google public certs (cache के साथ) और `firebase/php-jwt` से जाँचे: `aud` = project id, `iss` = `https://securetoken.google.com/{project_id}`, `exp`, `sub`, `phone_number`; `alg` सिर्फ़ RS256; clock leeway 60s। Certs `https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com` से, उनके `Cache-Control: max-age` तक cache। Re-verification (logout-all, account delete) में `auth_time` 5 मिनट से पुराना न हो, और `phone_number` उसी user का हो।
- पहली बार login पर user अपने आप बने। Profile (नाम, optional email) बाद में पूरी करवाएँ।
- `request-otp` का जवाब हर phone के लिए एक जैसा हो ("OTP भेजा गया" + cooldown), ताकि admin या blocked accounts पहचाने न जा सकें। Admin (`is_admin = 1`) या blocked phone पर SMS न जाए, उन पर भी वैसा ही random `challenge_id` लौटे (DB में कोई row नहीं), और `verify-otp` वही सामान्य error `INVALID_OTP` दे। Admin account OTP से कभी login नहीं कर सकता।
- **Store review login:** settings `review_login_enabled` (default 0), `review_phone`, `review_otp`।
  - Admin settings page पर save करते समय `review_otp` ठीक 6 अंक हो और DB में उसका सिर्फ़ `password_hash` रहे। `review_phone` किसी admin या blocked account का न हो। Form में `review_otp` खाली छोड़ें तो पुराना hash रहे (दोबारा hash नहीं)। `review_login_enabled = 1` तभी save हो जब `review_phone` और `review_otp` दोनों set हों।
  - `sms_webhook` mode में: enabled हो तो सिर्फ़ उसी phone पर, production में भी, SMS के बिना वही OTP चले। उस phone पर per-phone OTP limit नहीं (IP limit लगती है)। `firebase` mode में Firebase console का test phone number इस्तेमाल करें और `review_phone` में वही number रखें।
  - Placement के समय `review_login_enabled = 1` **और** `users.phone = review_phone` हो, तभी order `orders.is_review_order = 1` के साथ बने (review बंद होने के बाद उस number के orders सामान्य होंगे)। उन पर payment verify, processing और shipping नहीं हो सकते (409 `REVIEW_ORDER`), इसलिए कोई invoice या receipt number खर्च नहीं होता। Cron उन्हें 2 घंटे बाद cancel करे (stock वापस, wallet debit हो तो refund), चाहे status `pending` या `confirmed` हो और proof `proof_uploaded` ही क्यों न हो (सामान्य auto-expiry का नियम यहाँ लागू नहीं)। उस account के wallet top-up/withdrawal approve नहीं होते। Review orders पर admin notification email नहीं जाता।
  - Store review notes में लिखें: wallet से order test करना हो तो admin manual adjustment से test balance देगा; account delete test करने से पहले अपना review order cancel करें।
  - Admin lists में "REVIEW" label। Review खत्म होते ही setting बंद करें।
- **Reauth grant:** `api/auth/reauth.php` मौजूदा number पर `reauth` OTP (या 5 मिनट से नया Firebase token) जाँचे और `reauth_challenge_id` लौटाए। Verify होते ही row का `expires_at` = `verified_at` + 10 मिनट कर दें; grant उसी user के लिए इतने समय तक, एक ही बार इस्तेमाल हो सकता है (`otp_attempts.consumed_at`)। `purpose = reauth` का OTP हमेशा signed-in user के मौजूदा `users.phone` पर जाए; body का phone उससे अलग हो तो 422। Firebase से reauth पर `otp_hash` NULL वाला row बने।
- Phone बदलना: (1) reauth grant लें, (2) नए number पर `change_phone` OTP (या नए number का Firebase token, `auth_time` ≤ 5 मिनट), (3) `change-phone.php` दोनों के साथ। एक transaction में user row, फिर दोनों `otp_attempts` rows (बढ़ते id क्रम में) `FOR UPDATE`। नया number किसी दूसरे account में हो तो 409 `PHONE_IN_USE` और rollback, ताकि grant बर्बाद न हो। Firebase mode में नया number body से नहीं, नए token के `phone_number` से लें। नया number पुराने जैसा हो → 422 `SAME_PHONE`। Firebase में नया token मिलते ही client Firebase से sign out करे (login server session/token से चलता है)। फिर `session_version` +1, सारे tokens revoke और नया session/token।
- पुराना number खो गया हो: customer support से संपर्क; admin user page पर phone बदले (कारण ज़रूरी, audited, सारे sessions खत्म)।
- "सब devices से logout": reauth grant ज़रूरी, फिर `session_version` +1 और सारे tokens revoke।
- Blocked या inactive user: login मना, और मौजूदा sessions खत्म (tokens भी)।
- **Account delete** (self-service): reauth grant ज़रूरी।
  - कोई open order (pending से shipped तक) या wallet balance > 0 हो तो 409 और साफ़ बताएँ कि क्या करना है।
  - वरना anonymize: नाम "Deleted user", email/phone/`last_login_ip` NULL, addresses delete, `anonymized_at`, sessions खत्म, tokens revoke।
  - Orders (address snapshot समेत), invoices, payment proofs और ledger कानूनी अवधि तक रहते हैं। यह privacy policy और account-deletion page पर लिखा हो।

### 6.2 Admin
- Email और password (`password_hash`, कम से कम 12 अक्षर, letters और digits)।
- Throttle: 15 मिनट में 5 गलत प्रयास → 429। गिनती `admin_audit_logs` के `admin.login_failed` से (email का HMAC fingerprint, असली email नहीं)।
- Logout सिर्फ़ POST + CSRF से। Session idle timeout 2 घंटे।

---

## 7. Catalog

- Category: parent वाली (एक level), slug, image, display order, status। जिस category में products हों, वह delete न हो।
- जिस product का कभी order हुआ हो वह delete न हो, सिर्फ़ inactive।
- Product fields: SKU, नाम, slug, `unit_label` (जैसे "500 g"), short और full description, `price` (GST सहित), `sale_price` (NULL, या 0 < sale_price < price; बराबर हो तो NULL रखें। बिक्री कीमत = sale_price ?? price), stock, weight (kg, active के लिए > 0), L/W/H (cm, > 0), HSN (4, 6 या 8 अंक), GST % (0, 0.25, 3, 5, 12, 18, 28 या 40), images (max 8, पहली main), status, featured।
- Listing: search (name, SKU, short description; FULLTEXT और LIKE fallback), category, price range, in-stock filter। Sort: `newest, price_asc, price_desc, name_asc, popular`, हर sort के साथ id tie-breaker। `popular` = `sold_count` DESC, फिर `views` DESC। `sold_count` order `delivered` होने पर qty से बढ़े। `views` product page पर एक session में एक बार बढ़े, bots (User-Agent) छोड़कर। Pagination default 20, max 100।
- Product page: pincode check (`api/init/pincode.php`)। दिखाए: डिलीवरी हो सकती है या नहीं, अनुमानित दिन, prepaid उपलब्ध है या नहीं, और COD policy (full / सिर्फ़ advance के साथ / नहीं)।
- Low stock: `stock ≤ low_stock_threshold` पर admin dashboard में दिखे।

---

## 8. Cart

- सिर्फ़ signed-in user का cart (DB में)। Guest "Add to cart" दबाए → product id और qty `sessionStorage` में रखें और `login.php?next={current path}` पर भेजें; login के बाद JS वही item cart में जोड़े और `next` पर लौटाए। `next` सिर्फ़ उसी site का relative path हो (open redirect नहीं)।
- Quantity 1 से min(stock, 50) तक; cart में ज़्यादा से ज़्यादा 50 अलग products। Inactive या out-of-stock item checkout रोक दे, और साफ़ बताए कि क्या हटाना है।

---

## 9. Shipping गणना (बिल्कुल यही नियम)

सारी weight गणना **integer grams** में हो (float कभी नहीं), जैसे पैसा paise में:
1. Actual weight (g) = Σ(weight_g × qty), जहाँ weight_g = DB के kg × 1000 (DECIMAL string से integer)।
2. Volumetric weight (g) = Σ(ceil(L₁₀₀ × W₁₀₀ × H₁₀₀ × 1000 / (`volumetric_divisor` × 1 000 000)) × qty), जहाँ L₁₀₀ = cm × 100 (integer)। Dimensions ≤ 1000 cm (validation), ताकि 64-bit integer में overflow न हो।
3. Chargeable (g) = max(actual, volumetric), फिर ऊपर round integer division से: `next_0_5kg` = ceil(g / 500) × 500 (default), `next_1kg` = ceil(g / 1000) × 1000, `next_0_1kg` = ceil(g / 100) × 100।
4. Zone:
   - Pincode active और उसका zone active → वही zone।
   - Pincode list में नहीं, या list में active है पर उसका zone NULL/inactive → active fallback zone के rates। ऐसे pincodes पर क्या चलेगा, admin दो settings से तय करे (Admin → Shipping → "List में न होने वाले pincodes"):
     - `unmapped_pincode_prepaid` (default 1): पूरा prepaid भुगतान (wallet, UPI, bank) on/off।
     - `unmapped_pincode_cod_policy` (default `none`): `none`, `full` या `advance_only`, ठीक pincode के `cod_policy` जैसा।
     - Prepaid बंद हो पर COD policy `full`/`advance_only` हो, तो COD और Partial Advance + COD चलेंगे (advance उसी COD plan का हिस्सा है)।
     - दोनों बंद (prepaid 0 और COD `none`) → 422 `NOT_SERVICEABLE` ("इस pincode पर अभी delivery नहीं")।
     - Admin settings में value सिर्फ़ `none|full|advance_only`। `full`/`advance_only` चुनते समय `cod_enabled = 0` हो (या `advance_only` पर `partial_advance_enabled = 0`) तो साफ़ चेतावनी दिखे कि यह विकल्प अभी किसी customer को नहीं दिखेगा।
   - Pincode `inactive`, या ज़रूरत पड़ने पर कोई active fallback zone नहीं → 422 `NOT_SERVICEABLE`।
   - **Effective COD policy** (section 11.4 में हर जगह यही):
     - list में, active zone के साथ → pincode का अपना `cod_policy`;
     - list में (active) पर zone NULL/inactive → pincode के `cod_policy` और `unmapped_pincode_cod_policy` में से जो ज़्यादा सख़्त हो (क्रम: `none` < `advance_only` < `full`)। इससे admin ने जिस pincode की COD बंद की है, वह zone हटने पर अपने आप नहीं खुलती;
     - list में ही नहीं → `unmapped_pincode_cod_policy`।
   - **Effective prepaid** = list में active zone के साथ हो तो हमेशा on; वरना `unmapped_pincode_prepaid`।
   - Quote/placement में सारे नियम (`cod_enabled`, Partial Advance की शर्तें, `cod_max_order_amount`, wallet balance आदि) लगाने के बाद एक भी payment option न बचे → 422 `NO_PAYMENT_METHOD`, कारण के साथ (जैसे "इस pincode पर सिर्फ़ advance + COD है, पर order ₹500 से कम है")।
5. Rate:
   - Zone का सबसे छोटा active slab जो chargeable weight से ≥ हो।
   - कोई slab बड़ा न हो → सबसे बड़ा slab + ceil((chargeable_g − largest_slab_g) / 1000) × extra_per_kg (slab भी grams में बदलें)।
   - Zone में कोई active slab न हो → 422 `NOT_SERVICEABLE`। Admin किसी active zone का आख़िरी active slab inactive न कर सके।
   - Prepaid rate type: `prepaid_rate` / `prepaid_extra_per_kg`।
   - COD rate type: `cod_rate` / `cod_extra_per_kg` + `cod_handling_fee` (एक बार)।
6. Shipping = max(ऊपर का नतीजा, `minimum_shipping_charge`)।
7. **COD rate type कब:** जब delivery पर courier कोई भी रकम वसूले, यानी full COD **या** Partial Advance का `balance_mode = cod`। बाकी सब में prepaid।

**उदाहरण:** 1.2 kg पैकेट, box 30×20×15 cm। Volumetric = 9000 / 5000 = 1.8 kg → chargeable 2.0 kg। Local zone: prepaid ₹60; COD ₹90 + handling ₹30 = ₹120।

---

## 10. GST गणना

- `gst_enabled = 0` या seller GSTIN खाली/invalid → सारा tax 0, और dispatch document "Sales Bill" कहलाएगा (Tax Invoice नहीं)।
- Valid GSTIN पर: order के सारे items 0% हों → "Bill of Supply"; वरना "Tax Invoice" (0% वाली lines भी उसी में, invoice-cum-bill of supply, CGST Rule 46A)।
- GSTIN न हो और `allow_interstate_without_gstin = 0` (default) → दूसरे राज्य का address checkout पर 422 `INTERSTATE_NOT_ALLOWED`, साफ़ message के साथ। (Goods की inter-state supply के लिए GST registration ज़रूरी है; CA से पक्का करें।)
- Buyer GSTIN (address में दिया हो) invoice पर छपे। Place of supply = delivery का राज्य।
- हर item line पर:
  - `gross = unit_price × qty` (paise), `rate_bp = gst% × 100`
  - `taxable = floor((gross × 10000 × 2 + (10000 + rate_bp)) / (2 × (10000 + rate_bp)))`, यानी `gross × 100 / (100 + gst%)` का half-up round
  - `tax = gross − taxable`
- **Shipping** (`shipping_gst_mode`):
  - `principal_rate` (default): shipping GST सहित माना जाए। Rate उस item line का जिसका gross सबसे ज़्यादा है (बराबरी पर ऊँचा rate, फिर भी बराबरी पर छोटा `product_id`), और shipping line का HSN भी उसी item का (composite supply)। Formula वही।
  - `none`: shipping पर tax 0।
- Intra-state (address `state_code` = seller `state_code`) → CGST + SGST। बाकी → IGST।
- Odd paisa: lines के क्रम में (items by product id, आख़िर में shipping) पहली odd line का extra paisa SGST को, दूसरी का CGST को, ऐसे ही बारी-बारी। Totals में फ़र्क ≤ ₹0.01। Shipping का CGST/SGST/IGST अलग columns में रखें।
- Order बनने के बाद documents हमेशा stored values से छपें, कभी दोबारा compute नहीं।
- Tax Invoice पर HSN-wise summary (HSN, rate, taxable, CGST/SGST/IGST)। Shipping का हिस्सा principal item की उसी HSN + rate वाली row में जुड़ता है, अलग row नहीं।
- Order पर: `taxable_amount`, `tax_amount` = items + shipping। `final_amount = subtotal + shipping_cost`।
- Reconciliation (ठीक paise तक): Σ lines = order totals; `tax = cgst + sgst + igst`; `taxable + tax = final`; `shipping_tax = shipping_cgst + shipping_sgst + shipping_igst`; `orders.cgst = Σ item.cgst + shipping_cgst` (SGST, IGST भी ऐसे ही)।
- GST पूरे order की रकम पर लगता है; advance से tax नहीं बदलता। (Goods के advance पर GST के नियम अपने CA से पक्का करें।)

**उदाहरण** (seller और customer दोनों Maharashtra, item ₹1000 GST 5%, COD-type shipping ₹120):
- Item: taxable 952.38, tax 47.62 → CGST 23.81, SGST 23.81
- Shipping: taxable 114.29, tax 5.71 (odd) → CGST 2.85, SGST 2.86
- Order: subtotal 1000.00, shipping 120.00, taxable 1066.67, tax 53.33 (CGST 26.66, SGST 26.67), final **1120.00**

---

## 11. Partial Advance (आंशिक अग्रिम)

### 11.1 मकसद
Customer order का एक हिस्सा (advance) अभी देता है और बाकी (balance) बाद में:
- **`balance_mode = cod`:** बाकी रकम delivery पर courier को। मकसद fake या high-RTO COD orders कम करना।
- **`balance_mode = online`:** बाकी रकम dispatch से पहले wallet, UPI या bank से। उपयोग: pre-order या बड़े orders।

### 11.2 Settings (Admin → Settings → Partial Advance)

| Key | मतलब | Default |
|---|---|---|
| `partial_advance_enabled` | feature चालू/बंद | 0 |
| `partial_advance_type` | `percent` या `fixed` | percent |
| `partial_advance_value` | percent: 1–90; fixed: ₹ (> 0) | 20 |
| `partial_advance_min_amount` | कम से कम advance (₹) | 100 |
| `partial_advance_min_order_value` | इससे कम final amount पर विकल्प नहीं | 500 |
| `partial_advance_balance_modes` | `cod`, `online` या `both` | cod |
| `partial_advance_required_for_cod` | 1 = full COD बंद, COD सिर्फ़ advance के साथ | 0 |
| `partial_advance_rto_deduction` | RTO पर कटौती: `none` या `shipping_cost` | shipping_cost |
| `partial_balance_due_days` | online balance confirmation के कितने दिन में | 7 |
| `partial_advance_policy_text` | checkout पर दिखने वाली शर्तें (HTML, sanitized) | seed देखें |

Settings page पर live calculator हो: admin कोई order amount डाले और advance/balance देखे।

### 11.3 Advance की गणना (server पर, paise में)
```
total = final_amount            // shipping उसी balance_mode के rate type से (section 9.7)
if type == percent: advance = ceil_to_rupee(total × value / 100)
if type == fixed:   advance = value × 100
advance = max(advance, min_amount × 100)
if advance >= total: partial advance इस order पर उपलब्ध नहीं
balance = total − advance
```
`ceil_to_rupee` = अगले पूरे रुपये तक ऊपर। Advance हमेशा पूरे रुपयों में; balance में paise हो सकते हैं।

**उदाहरण:** final ₹1120.00, 20% → advance ₹224, balance ₹896.00।
**उदाहरण:** final ₹455.50, min order ₹500 → विकल्प नहीं।
**उदाहरण:** fixed ₹300, final ₹280 → advance ≥ total, विकल्प नहीं।

### 11.4 Partial Advance कब मिलेगा
1. `partial_advance_enabled = 1`।
2. `final_amount ≥ partial_advance_min_order_value` और `advance < final_amount`।
3. Advance के लिए कम से कम एक prepaid method उपलब्ध: wallet (balance ≥ advance), UPI या bank। **COD से advance कभी नहीं।**
4. `balance_mode = cod` के लिए: `cod_enabled = 1`; effective COD policy (section 9.4) `full` या `advance_only`; `cod_max_order_amount` (0 = सीमा नहीं) ≥ balance।
5. `balance_mode = online` के लिए कम से कम एक prepaid method enabled।
6. Customer ने policy पर सहमति दी (`accept_advance_policy = true`), वरना 422।

Full COD तभी दिखेगा जब: `cod_enabled = 1`, `partial_advance_required_for_cod = 0`, effective COD policy `full`, और `cod_max_order_amount` ≥ final। Effective COD policy `advance_only` हो तो COD सिर्फ़ "Partial Advance + COD" के रूप में दिखेगा।

पूरा prepaid plan (wallet/UPI/bank, और online balance वाला Partial Advance) तभी दिखेगा जब effective prepaid on हो (section 9.4)।

### 11.5 Payment rows (`order_payments`)
हर order के payment rows का जोड़ हमेशा `final_amount` के बराबर हो।

| Plan | Rows |
|---|---|
| full + wallet | `full` / wallet / `verified` (placement पर debit) |
| full + upi/bank | `full` / upi या bank_transfer / `awaiting_payment` |
| full + cod | `full` / cod_cash / `awaiting_payment` (delivery पर `verified`) |
| partial + cod balance | `advance` / wallet, upi या bank (wallet हो तो तुरंत `verified`) + `balance` / cod_cash / `awaiting_payment` |
| partial + online balance | `advance` (ऊपर जैसा) + `balance` / method NULL / `awaiting_payment` (customer बाद में method चुनेगा) |

- Row status: `awaiting_payment → proof_uploaded → verified`, और `proof_uploaded → rejected → proof_uploaded` (दोबारा upload)। Cancel/return पर बचे unpaid rows `cancelled`।
- `UNIQUE(order_id, purpose)`: एक purpose का एक ही row।
- Proof बदलने पर पुरानी file का नाम `order_status_logs` में दर्ज हो (file retention तक रहे)।
- UPI या bank का row `verified` होते ही उस पर **Payment Receipt** number (section 12.3)। Wallet से चुकाए rows और `cod_cash` पर नहीं (wallet का पैसा top-up के समय ही receipt पा चुका है)।
- `orders.amount_paid` = Σ `verified` rows, उसी transaction में update और reconcile।

### 11.6 `orders.payment_status` (हमेशा एक ही function से)
- Order `cancelled` या `returned`:
  - `amount_paid = 0` → `void`
  - `amount_refunded = amount_paid` → `refunded`
  - `0 < amount_refunded < amount_paid` → `partially_refunded`
  - `amount_refunded = 0` (पूरी रकम RTO कटौती में) → `retained`
- बाकी:
  - `amount_paid = final_amount` → `paid`
  - `amount_paid > 0` → `partially_paid`
  - कोई row `proof_uploaded` → `proof_uploaded`
  - पहला ज़रूरी row `rejected` → `failed`
  - बाकी → `pending`
- Order-level status `partially_paid` रहते हुए balance का proof reject हो सकता है। इसलिए admin lists payment rows के status से भी filter करें ("Proof to verify", "Proof rejected"), और customer के order page पर rejected row ऊपर साफ़ दिखे (कारण + दोबारा upload button)।

### 11.7 पूरा flow
1. **Placement** (एक transaction): locks user → cart → products (बढ़ते id क्रम में); गणना; order और payment rows; stock घटे; wallet advance हो तो debit + `verified`। पहला ज़रूरी payment बाकी हो तो `payment_expires_at` = अब + `unpaid_order_expiry_hours`। Wallet से (full या advance) order उसी समय confirm होता है, इसलिए placement पर ही step 2 के सारे fields set हों: `confirmed_at`, `advance_paid_at`/`paid_at`, `payment_expires_at` = NULL, और online balance mode में `balance_due_by`।
   - Seller details (`seller_legal_name`, `seller_gstin`, `seller_state`, `seller_state_code`, `seller_address`), `buyer_gstin` और place of supply **placement पर** snapshot हों। Dispatch पर document type (Tax Invoice / Bill of Supply / Sales Bill) इसी snapshot से तय हो, उस समय की settings से नहीं। (Tax भी placement पर इसी snapshot से निकला था।)
2. **Confirmation:** advance (या full payment) `verified` होते ही `pending → confirmed`, `advance_paid_at` या `paid_at` set, `payment_expires_at` = NULL। Online balance mode में `balance_due_by = confirmed_at + partial_balance_due_days`। Customer को email।
3. **Online balance:** order page पर "बाकी ₹896 चुकाएँ" → method चुनें (`api/checkout/pay-balance.php`)। Wallet → तुरंत debit और `verified`। UPI/bank → instructions, UPI link/QR, proof upload, admin verify। Balance `verified` होने से पहले `shipped` नहीं (409 `BALANCE_UNPAID`)। Balance row `awaiting_payment` या `rejected` रहने तक customer method बदल सकता है। UPI/bank balance का proof तभी upload हो जब method चुना जा चुका हो (वरना 409 `METHOD_REQUIRED`)।
4. **Dispatch:** `processing → shipped` पर Tax Invoice, Bill of Supply या Sales Bill number allocate (section 12.3)।
5. **COD balance:** `delivered` पर उसी transaction में cod_cash row `verified`, `amount_paid = final`, `paid_at` set।
6. **Proof reject:** row `rejected` (कारण ज़रूरी), customer को email, `payment_expires_at` = अब + expiry hours।
7. **Auto-expiry** (cron): order `pending`, पहला ज़रूरी row `awaiting_payment` या `rejected`, और `payment_expires_at` बीत चुका → system cancel, stock वापस। `proof_uploaded` row वाला order कभी अपने आप cancel नहीं।
8. **Online balance overdue:** auto-cancel नहीं। Due date से 2 दिन पहले और due date पर reminder email। Admin में "Balance overdue" filter।

### 11.8 Cancel, refund और RTO
- Customer `pending` या `confirmed` order cancel कर सकता है। Admin `pending`, `confirmed` या `processing`।
- Cancel पर `amount_paid` पूरा wallet में (operation key `order_refund:{id}`, एक ही बार)। Stock एक बार वापस (`stock_restored`)। Dispatch से पहले invoice नहीं बना होता, इसलिए credit note नहीं।
- **RTO** (`shipped → returned`), admin form: restock हाँ/ना (default हाँ), कटौती की रकम, कारण।
  - कटौती की सीमा: plan `partial_advance` और setting `shipping_cost` → max = min(amount_paid, shipping_cost)। बाकी मामलों में 0।
  - Refund = amount_paid − कटौती, wallet में।
  - Credit note पूरे invoice value का। कटौती `rto_deduction_amount` में और credit note पर अलग line "RTO charge retained" के रूप में दिखे।
- कटौती और refund policy checkout पर (`partial_advance_policy_text`) और policy pages में साफ़ लिखी हो।

### 11.9 UI
- **Checkout:** दो विकल्प, "पूरा भुगतान" और "Partial Advance"। Partial चुनने पर: advance ₹, balance ₹, balance कब/कैसे (`both` हो तो radio), advance का method, policy text, सहमति checkbox। Mode बदलते ही quote दोबारा (COD-type shipping बदलती है), नया total साफ़ दिखे।
- **Order page:** payment timeline (purpose, method, रकम, status, तारीख, receipt link), "अभी चुकाने को" रकम, UPI link + QR, proof upload/replace, pay balance button।
- **Invoice:** payment plan, advance मिला (तारीख, method, receipt no.), balance (मिल गया / delivery पर देय)।
- **Admin order page:** payments panel, हर row पर Verify / Reject / Manual override (कारण ≥ 5 अक्षर, audited)।
- **Admin dashboard:** advance इकट्ठा (आज/महीना), delivery पर वसूलनी बाकी COD रकम, verify होने को proofs, balance overdue।
- **App:** यही सब screens section 26 में।

### 11.10 Partial Advance के ज़रूरी tests
- Arithmetic: percent, fixed, min amount, advance ≥ total, paise वाला balance।
- Mode बदलने पर shipping rate type बदलना।
- `advance_only` pincode, `cod_max_order_amount`; list में न होने वाले pincode पर दोनों settings का हर combination (prepaid on/off × COD `none`/`full`/`advance_only`), और दोनों बंद होने पर `NOT_SERVICEABLE`; list वाले `cod_policy = none` pincode का zone हटने पर भी COD बंद रहे; कोई option न बचे तो `NO_PAYMENT_METHOD`।
- Wallet advance: एक transaction में debit; double submit पर एक ही order (Idempotency-Key)।
- दो admins एक साथ verify करें → एक success, दूसरा 409।
- Online balance बिना ship → 409; COD balance delivery पर verified।
- Cancel पर पूरा refund एक बार; RTO पर cap से ज़्यादा कटौती reject।
- Auto-expiry `proof_uploaded` वाले order को cancel न करे।
- हर बदलाव के बाद reconciliation: rows का जोड़ = final, amount_paid = verified का जोड़।

---

## 12. Order lifecycle

### 12.1 States और transitions

| From | To | कौन | शर्त / असर |
|---|---|---|---|
| pending | confirmed | system/admin | पहला ज़रूरी payment verified। COD full और wallet orders placement पर ही confirmed। |
| pending | cancelled | customer/admin/system | — |
| confirmed | processing | admin | — |
| confirmed | cancelled | customer/admin | — |
| processing | shipped | admin | courier और tracking ज़रूरी; full prepaid = paid; partial online = balance verified। **Invoice number यहीं।** Order value `eway_bill_threshold` (default ₹50,000; कुछ राज्यों में intra-state सीमा अलग, जैसे ₹1 लाख; 0 = चेतावनी बंद) से ऊपर हो तो e-way bill की चेतावनी। |
| processing | cancelled | admin | कारण ज़रूरी |
| shipped | delivered | admin | cod_cash row अपने आप verified; हर item के `products.sold_count` में qty जुड़े |
| shipped | returned | admin | RTO form (11.8), credit note |
| delivered, returned, cancelled | — | — | terminal |

- हर admin form `row_version` भेजे: `UPDATE ... WHERE id = ? AND row_version = ?`, फिर +1। Mismatch → 409 `STALE_ORDER`।
- Invalid transition → 409 `INVALID_TRANSITION`।
- हर बदलाव `order_status_logs` में (पुराना, नया, कारण, actor, admin, manual override, IP)।
- Orders, items, payments, ledgers और logs कभी delete नहीं होते।
- Dispatch से पहले admin "Order summary / packing slip" print कर सकता है (इस पर कोई number नहीं)।

### 12.2 Order number
`MF` + store timezone की `yymmdd` + 6 random अक्षर (`ABCDEFGHJKLMNPQRSTUVWXYZ23456789`)। उदाहरण `MF260412K7Q2XD`। Duplicate हो तो फिर से (5 बार तक)।

### 12.3 Document numbers (`document_sequences`)

| Document | कब | Format |
|---|---|---|
| Tax Invoice (valid GSTIN, कोई taxable item) | `shipped` पर | `{prefix}I/{FY}/{6 अंक}` |
| Bill of Supply (valid GSTIN, सारे items 0%) | `shipped` पर | `{prefix}S/{FY}/{6 अंक}` |
| Sales Bill (GSTIN नहीं) | `shipped` पर | `{prefix}B/{FY}/{6 अंक}` |
| Payment Receipt | UPI/bank order row `verified` पर, या wallet top-up approve पर | `{prefix}P/{FY}/{6 अंक}` |
| Credit Note | invoice बने order का `returned` | `{prefix}C/{FY}/{6 अंक}` |

- `prefix` = `invoice_prefix`, **1–3 अक्षर A–Z** (इससे लंबाई ≤ 16 रहती है)। `last_number` 999999 पर पहुँचे तो नया number न दें; admin को साफ़ error (नया prefix चाहिए)।
- Payment Receipt advance के receipt voucher (CGST Act section 31(3)(d), Rule 50) की तरह काम आती है; CA से पक्का करें। `FY` = दोनों सालों के आख़िरी दो अंक (अप्रैल 2026–मार्च 2027 = `2627`), store timezone में।
- Allocation उसी transaction में: `(doc_type, fiscal_year)` row पर `SELECT ... FOR UPDATE`, न हो तो `INSERT`, फिर `last_number + 1`। गिनती लगातार, कोई number दोहराया नहीं।
- Invoice पर seller details वही छपें जो placement पर snapshot हुए (section 11.7)।
- सब documents printable (A4 और 80 mm thermal दोनों CSS)। Website पर: `user/invoice.php?order_id=`, `user/credit-note.php?order_id=`, `user/receipt.php?payment_id=` या `?wallet_request_id=`। Proof download: `user/proof.php?payment_id=` या `?wallet_request_id=` (owner only)।

### 12.4 Shipping override
- तभी जब order पर कोई payment verified न हुआ हो। कारण ≥ 5 अक्षर, audited।
- फ़र्क आख़िरी unpaid row (balance या full) में। Partial में नया final ≤ advance हो → reject। `balance_mode = cod` में नया balance `cod_max_order_amount` से ऊपर जाए → reject।
- GST दोबारा निकालें और reconcile करें।

### 12.5 Concurrency
- Existing order पर हर action के locks: order → user → payment rows → products (बढ़ते id)।
- Wallet request पर हर action (customer cancel, admin approve/reject) के locks: wallet request row → user row। Status `pending` की जाँच lock के बाद हो।
- Placement: user → cart → products।
- Deadlock (1213) पर 4 बार तक retry।

---

## 13. Wallet

- Ledger `wallet_transactions` append-only; DB triggers UPDATE और DELETE रोकते हैं।
- हर बदलाव में: user row lock, unique `operation_key`, `balance_before` / `balance_after`।
- **Top-up:** रकम (`wallet_min_addition`–`wallet_max_addition`), UPI link/QR, screenshot। Admin approve → credit (`wallet_topup:{id}`) और Payment Receipt number; reject → कारण।
- **Withdrawal** (`wallet_withdrawal_enabled`): रकम (≥ `wallet_min_withdrawal`, ≤ balance) और UPI ID या bank details। उसी समय hold debit (`withdrawal_hold:{id}`)। Admin payout करके UTR डाले → approved। Reject → reversal credit (`withdrawal_reversal:{id}`)। Payout details retention के बाद NULL। Admin जब payout details खोले (decrypt), वह `admin_audit_logs` में `wallet.payout_details_viewed` के रूप में दर्ज हो।
- Customer अपनी `pending` request खुद cancel कर सके: top-up → `cancelled`; withdrawal → `cancelled` + reversal credit। Customer cancel और admin reject दोनों एक ही operation key `withdrawal_reversal:{id}` इस्तेमाल करें, ताकि दोनों साथ हों तब भी refund एक ही बार हो।
- Withdrawal `cancelled` या `rejected` होते ही `payout_details` NULL (payout हुआ ही नहीं)। Approved withdrawal के details `retention_payout_details_days` बाद। Cancelled top-up का screenshot 30 दिन बाद, rejected का 180 दिन बाद (dispute के लिए), approved का `retention_proof_days` के हिसाब से delete।
- Admin अपनी खुद की request approve नहीं कर सकता।
- **Manual adjustment:** कारण ज़रूरी, audited।
- **Reconciliation report:** हर user का `wallet_balance` = credits − debits; mismatch list।

---

## 14. UPI link और QR

- Customer को ठीक रकम वाला link: `upi://pay?pa={upi_id}&pn={upi_payee_name}&am={amount}&cu=INR&tn={order_number या WR-id}` (हर value URL-encoded)।
- Website पर उसी link का QR (vendored `qrcode-generator`) और mobile browser पर "UPI app से pay करें" button।
- App में `url_launcher` से यही link। Android 11+ के लिए `AndroidManifest.xml` में `<queries>` (`scheme="upi"`), और iOS `Info.plist` में `LSApplicationQueriesSchemes` में `upi`।
- iOS पर कई UPI apps `upi://` नहीं खोलते, और हर app का अलग scheme अलग format माँगता है। इसलिए app-specific schemes नहीं; app में भी उसी link का QR (`qr_flutter`) दिखाएँ (customer screenshot लेकर UPI app में "scan from gallery" कर सके) और UPI ID copy button।
- Proof upload फिर भी ज़रूरी है: link सिर्फ़ गलत रकम की गलती घटाता है, भुगतान की पुष्टि नहीं करता।

---

## 15. Email notifications (`email_outbox`)

- Events उसी DB transaction में outbox में लिखे जाएँ। `dedupe_key` = SHA-256(event + id), ताकि कोई email दो बार न बने।
- Customer को (email हो तो): order placed, payment verified/rejected (receipt link), confirmed, shipped (tracking, invoice link), delivered, cancelled/refunded, balance reminder, wallet request processed।
- Admin को (`admin_notification_email`): नया order, नया proof, नया wallet request।
- `bin/cron.php` PHPMailer से भेजे। Fail → exponential backoff, max 5 attempts, फिर `failed`। Admin → Email outbox में "Retry"।
- `smtp_enabled = 0` हो तो emails queue में रहें, भेजे न जाएँ।

---

## 16. Files और private directory

Private directory में config, `install.lock`, `setup-token.txt`, payment proofs और wallet top-up screenshots रहते हैं। चुनने का क्रम:
1. `MANASFRESH_PRIVATE_DIR` env
2. Project के बाहर `../manasfresh-private/`
3. `storage/private/` (deny `.htaccess`; installer step 6 HTTP से जाँचे कि files download नहीं होतीं)

Config file: पहली line `<?php /* ManasFresh private configuration (generated). Do not publish. */ exit; ?>`, उसके बाद JSON, mode 0600, `file_get_contents` से पढ़ें।

---

## 17. Storefront pages

- **Home:** hero slides, featured products, categories, latest blog।
- **Categories, Products** (filters, search, sort, pagination; invalid filter पर दिखने वाला 422 message)।
- **Product:** images, कीमत (sale price हो तो MRP काटकर), unit label, stock, pincode check, "Add to cart", JSON-LD Product schema।
- **Cart:** quantity बदलना, हटाना (confirmation)।
- **Checkout:** address चुनना/जोड़ना (optional company name + GSTIN), payment plan (11.9), method, पूरा breakdown (items, GST split, shipping details: actual/volumetric/chargeable weight, slab, zone, rate type, fees; total; advance/balance)।
- **Login:** phone, OTP, resend countdown।
- **Blog list/detail, About:** sanitized content।
- **Policy pages** (`page.php?slug=privacy|terms|refund|shipping|grievance|account-deletion`)। `account-deletion` page public हो (login के बिना): account कैसे delete करें और कौन-सा data कानूनन रखा जाता है; यही URL store listing में (Play Console की account deletion URL)।
- `site_address` = contact address (contact page, footer); `seller_address` = legal address (invoices और footer की legal line)। Footer में seller legal name, address, GSTIN, grievance officer।
- Maintenance mode: storefront और customer API 503 (`maintenance.php`, `MAINTENANCE_MODE`)। छूट: `api/init/settings.php`, `api/auth/session.php`, policy pages (`page.php`, `api/init/page.php`, ताकि privacy और account-deletion URLs चलें), `robots.php`, admin panel और installer। Signed-in admin storefront देख सके।
- `sitemap.xml` (→ `sitemap.php`): home, about, policy pages, categories, active products, published blogs।
- `robots.txt` (→ `robots.php`): admin, user, install, api disallow; sitemap URL।
- Mobile-first responsive। Accessibility: skip link, keyboard से पूरा checkout, दिखने वाला focus, form errors `aria-describedby` से।

---

## 18. Customer account (`user/`)

Profile, addresses (एक ही default), orders, order detail (11.9), pay/proof page, wallet (balance, ledger, top-up, withdrawal), change phone, sign out of all devices, delete account, documents print (`user/invoice.php`, `user/credit-note.php`, `user/receipt.php`; session + ownership), `user/document.php` (app के signed link से, section 20.2), proof download।
- Pages सिर्फ़ shell render करें; data `assets/js/api-client.js` से API से।
- `api-client.js`: base URL config से, JSON envelope, `X-CSRF-Token`, 15s timeout, retry सिर्फ़ GET या Idempotency-Key वाली requests पर, 401 पर login page।

---

## 19. Admin panel (`admin/`)

Server-rendered forms जो सीधे service classes बुलाएँ (API नहीं)। हर POST पर CSRF, हर बदलाव `admin_audit_logs` में (before/after JSON, secrets redacted)।

- **Dashboard:** आज/हफ़्ते/महीने की बिक्री, pending verification, low stock, COD वसूली बाकी, balance overdue। हर metric filtered list से link। "आज/हफ़्ता/महीना" store timezone में तय हो, फिर उसकी शुरुआत और अंत UTC में बदलकर `created_at` range से query (`CURDATE()` नहीं)।
- **Orders:** search (order no., phone, नाम, invoice no.), filters (order status, payment status, plan, method, overdue, date)। Detail: items, payments panel, transitions, RTO form, shipping override, notes, history, documents print।
- **Products** (image upload, quick stock adjust audited; जिसका order हुआ हो वह सिर्फ़ inactive), **Categories**, **Slides**, **Blog**, **Pages** (policy content)।
- **Proofs:** payment proofs और top-up screenshots `admin/proof.php` से (admin session, audited, attachment)।
- **Pincodes:** single और CSV bulk (`pincode,zone_id,city,state_code,cod_policy`; state का नाम `state_code` से भरें; मौजूद pincode update (upsert) हो), हर row का error report।
- **Shipping:** zones, rates, fallback switch। हर समय ठीक एक active fallback zone होना ज़रूरी है (fallback zone तभी inactive हो जब दूसरा active fallback बने)। "List में न होने वाले pincodes" section: prepaid on/off और COD policy (`none`/`full`/`advance_only`), ऊपर बताई चेतावनियों के साथ। Zone delete नहीं, सिर्फ़ inactive।
- **Wallet requests:** top-ups और withdrawals, approve/reject ठीक एक बार; reconciliation report।
- **Users:** status बदलना (sessions खत्म, tokens revoke), phone बदलना (कारण ज़रूरी), wallet adjustment, anonymize (customer वाली शर्तें: open order या wallet balance हो तो नहीं)।
- एक ही admin role (हर admin को पूरा access)। Roles/permissions scope से बाहर।
- Admin password भूल जाए: `php bin/admin-password.php` (email और नया password env variables से), audited।
- **Settings** (tabs: General, Seller & GST, Payments, Partial Advance, Wallet, OTP, Email, Retention, Legal, App (min versions, store URLs, review login)): password fields masked, खाली = पुराना value; गलत payment config save न हो।
- **Audit logs**, **Email outbox**।
- **Maintenance:** maintenance mode; installer को upgrade या reset mode में 30 मिनट के लिए enable (password दोबारा)।

---

## 20. JSON API

### 20.1 Envelope (204 कभी नहीं)
```json
{"success": true, "message": "OK", "data": {}, "error_code": null}
```
- Failure: `success=false`, `data=null`, stable `error_code`। 422 के साथ `errors` object।
- Status codes: 400 invalid JSON, 401 unauthenticated, 403 forbidden/CSRF, 404 not found/owned नहीं, 405, 409 duplicate/stale/key reuse/state conflict, 413, 415, 422 validation, 429 rate limit, 503 maintenance (`MAINTENANCE_MODE`)।
- Lists: `items, page, page_size, total, total_pages`। Unknown query params → 422।
- **Idempotency:** `Idempotency-Key` header (8–128 अक्षर), SHA-256 `idempotency_keys` में उसी transaction में। वही key + वही body → stored response (`Idempotent-Replayed: true`); अलग body → 409; expiry 48 घंटे। `request_hash`: JSON के लिए keys sort करके canonical JSON का SHA-256; multipart के लिए raw body नहीं (retry पर boundary बदलती है), बल्कि sorted text fields + हर file का `hash_file('sha256', tmp_path)` मिलाकर SHA-256।

### 20.2 Endpoints
"auth" = customer session cookie (mutation पर CSRF) **या** `Authorization: Bearer <token>`।

| Method | Path | Auth |
|---|---|---|
| GET | `api/auth/session.php` | public (user या null + CSRF token) |
| POST | `api/auth/request-otp.php` `{phone, purpose: login\|change_phone\|reauth}` | public, rate-limited; जिस request के साथ `MFSESS` cookie हो उस पर CSRF ज़रूरी (app की cookie-रहित requests पर नहीं); `change_phone`/`reauth` पर auth; जवाब हर phone के लिए एक जैसा |
| POST | `api/auth/verify-otp.php` `{challenge_id, phone, otp, client: web\|app (default web), device_name?}` | public; `web` पर CSRF और session; `app` पर `{token, expires_at, user}` |
| POST | `api/auth/firebase-exchange.php` `{id_token, client: web\|app, device_name?}` | वैसे ही |
| GET | `api/auth/verify-token.php` | Bearer only; `{user, expires_at}` (sliding expiry लागू) |
| POST | `api/auth/logout.php` | auth |
| POST | `api/auth/reauth.php` `{challenge_id, otp}` या `{firebase_id_token}` | auth; `{reauth_challenge_id, expires_at}` (10 मिनट, एक बार) |
| POST | `api/auth/logout-all.php` `{reauth_challenge_id}` | auth |
| GET | `api/init/settings.php`, `home.php`, `about.php`, `blogs.php`, `blog.php?id=`, `page.php?slug=` | public |
| GET | `api/init/pincode.php?pincode=` | public, rate-limited; `{serviceable, estimated_delivery_days, prepaid_available, cod_policy, reason}`। `cod_policy` यहाँ `cod_enabled`, `partial_advance_enabled` और `partial_advance_required_for_cod` (1 हो तो `full` → `advance_only`) लगाने के बाद का हो। `prepaid_available` तभी true जब effective prepaid on हो **और** कम से कम एक prepaid method (wallet, UPI, bank) enabled हो। `serviceable = false` तभी, जब settings के हिसाब से वहाँ कोई भी तरीका लागू न हो (order की रकम वाली शर्तें checkout पर जाँची जाती हैं) |
| GET | `api/catalog/categories.php`, `products.php`, `product.php?id=` | public |
| GET/POST/PATCH/DELETE | `api/cart/index.php`, `add.php`, `update.php`, `remove.php?product_id=` | auth |
| POST | `api/checkout/quote.php` `{address_id \| pincode+state_code, payment_plan?, payment_method?, balance_mode?}` | auth |
| POST | `api/checkout/place-order.php` `{address_id, payment_plan, payment_method, balance_mode?, accept_advance_policy?, notes?}` | auth + Idempotency-Key |
| POST | `api/checkout/payment-proof.php` multipart `{order_id, purpose, file, bank_reference?}` | auth; row `verified` या `cancelled` हो तो 409 `PAYMENT_CLOSED`; method `wallet` या `cod_cash` हो तो 422 `PROOF_NOT_APPLICABLE`; order terminal हो तो 409 |
| POST | `api/checkout/pay-balance.php` `{order_id, method}` | auth + Idempotency-Key |
| POST | `api/checkout/cancel.php` `{order_id, reason?}` | auth + Idempotency-Key |
| GET/PATCH | `api/user/profile.php` | auth |
| POST | `api/user/change-phone.php` `{reauth_challenge_id, challenge_id, new_phone, otp}` या `{reauth_challenge_id, firebase_id_token}` | auth; जवाब में web को नया session और CSRF token, app (Bearer) को नया `{token, expires_at, user}` |
| POST | `api/user/delete-account.php` `{reauth_challenge_id}` | auth |
| GET/POST/PATCH/DELETE | `api/user/addresses.php[?id=]` | auth |
| GET | `api/user/orders.php`, `order.php?id=` | auth (owned only) |
| GET | `api/user/document.php?type=invoice\|credit_note\|order_receipt\|wallet_receipt\|order_proof\|wallet_proof&id=` | auth (owned only); `{url, expires_at}` (नीचे देखें)। Document अभी न बना हो (invoice नहीं, receipt `verified`/`approved` नहीं) → 404 |
| GET | `api/wallet/transactions.php` | auth |
| GET/POST | `api/wallet/requests.php` (GET: top-ups और withdrawals दोनों, status के साथ; POST multipart `{amount, file, reference_note?}`) | auth; POST पर Idempotency-Key |
| POST | `api/wallet/cancel-request.php` `{request_id}` | auth + Idempotency-Key (सिर्फ़ अपनी `pending` request) |
| POST | `api/wallet/withdrawals.php` `{amount, payout_method, upi_id? \| bank_account_name, bank_account_number, bank_ifsc}` | auth + Idempotency-Key |

`quote.php` का `payment_options`:
```json
{
  "full": [{"method": "upi", "available": true, "reason": null, "shipping_cost": "60.00", "final_amount": "1060.00"},
           {"method": "cod", "available": false, "reason": "Cash on delivery is available only with a partial advance for this pincode."}],
  "partial_advance": {
    "available": true, "reason": null,
    "modes": [{"balance_mode": "cod", "available": true, "shipping_cost": "120.00", "final_amount": "1120.00",
               "advance_amount": "224.00", "balance_amount": "896.00", "balance_due": "on_delivery"}],
    "advance_methods": [{"method": "wallet", "available": false, "reason": "Insufficient wallet balance."},
                        {"method": "upi", "available": true, "reason": null}],
    "policy_text": "<p>…</p>"
  }
}
```

Quote के जवाब में checkout breakdown के सारे fields हों: `items` (हर line: qty, unit price, taxable, tax, CGST/SGST/IGST), `subtotal`, `shipping` (actual/volumetric/chargeable weight, zone, slab, rate type, base rate, extra kg charge, COD fee, minimum applied, GST), totals और `payment_options`। `NOT_SERVICEABLE`, `INTERSTATE_NOT_ALLOWED` और `NO_PAYMENT_METHOD` 422 के साथ।
**App के documents (signed link):** `user/document.php?t={type}&id={id}&u={user_id}&e={unix_expiry}&s={sig}`। `t` = `invoice` या `credit_note` (`id` = order id), `order_receipt` (`id` = `order_payments.id`), `wallet_receipt` (`id` = `wallet_requests.id`), `order_proof` (`id` = `order_payments.id`, अपना uploaded proof) और `wallet_proof` (`id` = `wallet_requests.id`, अपना screenshot)। `sig` = base64url(HMAC-SHA256(key, "doc|t|id|u|e")) और key = HKDF-SHA256(`app_secret_key`, info `doc-links`)। Session नहीं चाहिए। Expiry (5 मिनट) और signature `hash_equals` से जाँचें, और document उसी user का हो। Headers: `Cache-Control: private, no-store`, `Referrer-Policy: no-referrer`, `X-Robots-Tag: noindex`।
Unpaid order और wallet top-up के जवाब में `payment_instructions` (UPI ID, payee, `upi_link`, bank details) सिर्फ़ उसी signed-in customer को।

`api/init/settings.php` सिर्फ़ `PUBLIC_ALLOWLIST` लौटाए:
- `site_*`, `currency*`, `timezone`, `customer_panel_enabled`, `maintenance_mode`, `maintenance_message`
- `*_enabled` payment flags, `cod_max_order_amount`, wallet limits, `wallet_withdrawal_enabled`, `wallet_min_withdrawal`
- `partial_advance_enabled/type/value/min_amount/min_order_value/balance_modes/required_for_cod/policy_text`
- `otp_mode`, OTP limits, `firebase_web_api_key/auth_domain/project_id/app_id`
- `states`: `IndianStates` की पूरी list (`[{code, name}]`), जो address forms में इस्तेमाल हो
- `gst_enabled`, `shipping_gst_mode`, `allow_interstate_without_gstin`, seller legal name, GSTIN, state, `seller_state_code`, `seller_address`, grievance officer
- `app_min_version_android`, `app_min_version_ios`, `app_store_url_android`, `app_store_url_ios`

Secrets और password-type settings कभी नहीं। `settings.autoload` सिर्फ़ server-side cache के लिए है; कोई setting public है या नहीं, यह सिर्फ़ `PUBLIC_ALLOWLIST` तय करता है (`unmapped_pincode_*` public नहीं; उनका असर `pincode.php` और quote से दिखता है)।

---

## 21. Installer, upgrade, reset और cron

**Setup token:** env `MANASFRESH_SETUP_TOKEN`, या private dir (docroot के बाहर) में `setup-token.txt`। Token के बिना सिर्फ़ token form।

Steps:
1. **Requirements:** PHP version, extensions, Apache modules, upload limits, writable folders। Blocking item पर Continue बंद।
2. **Database और base URL:** host, port, name, user, password, canonical base URL (scheme + host + port + sub-directory; query/credentials नहीं; production में https), environment, trusted proxies। Password कभी message में नहीं।
3. **Schema:** foreign tables वाले DB पर मना। `schema.sql` (सिर्फ़ CREATE TABLE/TRIGGER) → `seed.sql` (एक बार) → migrations। हर statement `information_schema` से verify। `SqlSplitter` quotes, backticks और `--`/`#`/`/* */` comments (multi-row INSERT के अंदर भी) सही संभाले; इसका unit test हो। Trigger से पहले `@@log_bin`, `@@log_bin_trust_function_creators` और SUPER की जाँच, और साफ़ हल। Fail हुआ statement number `schema_migrations.failed_step` में। Resume पर बने objects skip।
4. **Administrator:** नाम, email, `+91` mobile, strong password।
5. **Store settings:** timezone, seller legal name/state/GSTIN/address, invoice prefix (1–3 अक्षर), OTP provider (production में dummy नहीं), payment methods (हर method तभी enable जब details valid), Partial Advance, starter shipping rates और pincodes (COD/partial-COD के लिए कम से कम एक `full`/`advance_only` pincode, या list से बाहर वाले pincodes की COD policy), list से बाहर वाले pincodes का prepaid on/off और COD policy, `app_secret_key` = 32 random bytes (base64url)।
6. **Verify और finish:** config, 24 tables, 2 triggers, migrations, admin, secret, OTP, payments, fallback zone; protected files का HTTP probe; दो browsers एक साथ finish करें तो एक ही success; `install.lock` (0600); उसके बाद `/install/` → 404।

**Upgrade:** `php bin/migrate.php` या Admin → Maintenance। सिर्फ़ unapplied `database/migrations/NNNN_*.sql` (checksum tracked)। `DROP`, `TRUNCATE`, `DELETE` वाली migration reject। नई settings `INSERT IGNORE`।

**Reset (सारा data delete):** reset mode, नया setup token, admin email + password, DB का नाम टाइप करना, "dedicated DB" और "backup लिया" दोनों स्वीकृतियाँ, दूसरी confirmation। `reset.sql` के बाद उसी connection पर `finally` में `FOREIGN_KEY_CHECKS=1`, और `install.lock` हटे।

CLI installer `bin/install-cli.php`: secrets सिर्फ़ env variables से, arguments से कभी नहीं।

**Cron:**
- `php bin/cron.php` हर 15 मिनट (lock file): auto-expiry, balance reminders, email outbox, 2 घंटे से पुराने review orders का cancel।
- `php bin/cleanup.php` रोज़: expired OTP 30 दिन; expired idempotency keys; temp uploads 24 घंटे; proof files terminal होने के 2190 दिन (6 साल) बाद (GST records 72 महीने रखने होते हैं, CGST Act section 36); payout details 180 दिन; sent emails 90 दिन; audit logs 365 दिन; `storage/cache/ratelimit/` की 2 घंटे से पुरानी files; expired Firebase cert cache; `queued` emails जो 30 दिन से पुराने हों → `failed`, और `failed` emails 90 दिन बाद delete; revoked/expired tokens 90 दिन। Orders, items, payments, ledger और status logs कभी नहीं।

---

## 22. Database SQL (हूबहू इस्तेमाल करें)

24 tables + 2 triggers। MySQL 5.7+ / MariaDB 10.3+। यह **fresh install** schema है; चल रहे पुराने database पर न चलाएँ (उसके लिए अलग migration चाहिए)।

### 22.1 `database/schema.sql`

```sql
-- ManasFresh v3 fresh-install schema (website + mobile app)
-- MySQL 5.7+ / MariaDB 10.3+, InnoDB, utf8mb4. 24 tables + 2 triggers.
-- Run only on a database where none of these tables exist. Contains only CREATE TABLE / CREATE TRIGGER.

-- 1. SCHEMA MIGRATIONS (created first)
CREATE TABLE `schema_migrations` (
  `migration_id`  VARCHAR(100) NOT NULL,
  `checksum`      CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status`        ENUM('running','applied','failed') NOT NULL,
  `failed_step`   INT UNSIGNED NULL,
  `started_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `completed_at`  DATETIME NULL,
  `error_message` VARCHAR(500) NULL,
  PRIMARY KEY (`migration_id`),
  KEY `idx_schema_migrations_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. USERS (customers and admins)
CREATE TABLE `users` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`            VARCHAR(150) NULL,
  `email`           VARCHAR(190) NULL,
  `phone`           VARCHAR(16) NULL COMMENT '+91 followed by 10 digits; NULL only after anonymization',
  `password`        VARCHAR(255) NULL COMMENT 'password_hash(); admins only',
  `is_admin`        TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Admins cannot sign in to the storefront with OTP',
  `wallet_balance`  DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `status`          ENUM('active','inactive','blocked') NOT NULL DEFAULT 'active',
  `session_version` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Increment to sign out every session of this user',
  `last_login_at`   DATETIME NULL,
  `last_login_ip`   VARCHAR(45) NULL,
  `anonymized_at`   DATETIME NULL,
  `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_users_email` (`email`),
  UNIQUE KEY `uniq_users_phone` (`phone`),
  KEY `idx_users_is_admin` (`is_admin`),
  KEY `idx_users_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2a. ACCESS TOKENS (mobile app Bearer tokens; only the SHA-256 is stored)
CREATE TABLE `access_tokens` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`      INT UNSIGNED NOT NULL,
  `token_hash`   CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'SHA-256; raw token is never stored',
  `device_name`  VARCHAR(150) NULL,
  `last_used_at` DATETIME NULL,
  `expires_at`   DATETIME NOT NULL,
  `revoked_at`   DATETIME NULL,
  `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_access_token_hash` (`token_hash`),
  KEY `idx_access_tokens_user_active` (`user_id`, `revoked_at`, `expires_at`),
  KEY `idx_access_tokens_expires` (`expires_at`),
  CONSTRAINT `fk_access_tokens_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. SETTINGS
CREATE TABLE `settings` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `setting_key`   VARCHAR(100) NOT NULL,
  `setting_value` LONGTEXT NULL,
  `setting_type`  ENUM('text','number','boolean','json','password','html') NOT NULL DEFAULT 'text',
  `autoload`      TINYINT(1) NOT NULL DEFAULT 1,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_settings_key` (`setting_key`),
  KEY `idx_settings_autoload` (`autoload`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. CATEGORIES
CREATE TABLE `categories` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `parent_id`     INT UNSIGNED NULL,
  `name`          VARCHAR(150) NOT NULL,
  `slug`          VARCHAR(190) NOT NULL,
  `description`   TEXT NULL,
  `image`         VARCHAR(255) NULL,
  `display_order` INT UNSIGNED NOT NULL DEFAULT 0,
  `status`        ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_categories_slug` (`slug`),
  KEY `idx_categories_parent` (`parent_id`),
  KEY `idx_categories_status_order` (`status`, `display_order`),
  CONSTRAINT `fk_categories_parent`
    FOREIGN KEY (`parent_id`) REFERENCES `categories` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. PRODUCTS
CREATE TABLE `products` (
  `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id`       INT UNSIGNED NULL,
  `sku`               VARCHAR(80)  NOT NULL,
  `name`              VARCHAR(190) NOT NULL,
  `slug`              VARCHAR(190) NOT NULL,
  `unit_label`        VARCHAR(40)  NULL COMMENT 'e.g. 500 g, 1 L',
  `short_description` VARCHAR(500) NULL,
  `description`       LONGTEXT NULL COMMENT 'Sanitized HTML',
  `price`             DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00 COMMENT 'GST-inclusive MRP / list price',
  `sale_price`        DECIMAL(12,2) UNSIGNED NULL COMMENT 'GST-inclusive; <= price',
  `stock`             INT UNSIGNED NOT NULL DEFAULT 0,
  `weight`            DECIMAL(10,3) UNSIGNED NOT NULL DEFAULT 0.000 COMMENT 'kg; > 0 for active products',
  `length`            DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00 COMMENT 'cm',
  `width`             DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00 COMMENT 'cm',
  `height`            DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00 COMMENT 'cm',
  `hsn_code`          VARCHAR(8) NULL,
  `gst_percent`       DECIMAL(5,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `images`            LONGTEXT NULL COMMENT 'JSON array of file names, first = main',
  `status`            ENUM('active','inactive','draft') NOT NULL DEFAULT 'draft',
  `is_featured`       TINYINT(1) NOT NULL DEFAULT 0,
  `views`             INT UNSIGNED NOT NULL DEFAULT 0,
  `sold_count`        INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Units in delivered orders; used by the popular sort',
  `created_at`        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_products_sku`  (`sku`),
  UNIQUE KEY `uniq_products_slug` (`slug`),
  KEY `idx_products_category` (`category_id`),
  KEY `idx_products_status_category_price` (`status`, `category_id`, `price`),
  KEY `idx_products_stock`    (`stock`),
  KEY `idx_products_featured` (`is_featured`),
  KEY `idx_products_status_sold` (`status`, `sold_count`),
  FULLTEXT KEY `ft_products_search` (`name`, `short_description`),
  CONSTRAINT `fk_products_category`
    FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. SHIPPING ZONES
CREATE TABLE `shipping_zones` (
  `id`                      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `zone_name`               VARCHAR(150) NOT NULL,
  `courier_name`            VARCHAR(150) NULL,
  `estimated_delivery_days` VARCHAR(50)  NULL,
  `is_fallback`             TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Exactly one active fallback zone (enforced by the service)',
  `status`                  ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at`              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_shipping_zone_name` (`zone_name`),
  KEY `idx_shipping_zones_fallback` (`is_fallback`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. SHIPPING RATES
CREATE TABLE `shipping_rates` (
  `id`                      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `zone_id`                 INT UNSIGNED NOT NULL,
  `slab_kg`                 DECIMAL(10,2) UNSIGNED NOT NULL,
  `prepaid_rate`            DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `cod_rate`                DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `prepaid_extra_per_kg`    DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `cod_extra_per_kg`        DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `cod_handling_fee`        DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `minimum_shipping_charge` DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `status`                  ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at`              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_shipping_rate_zone_slab` (`zone_id`, `slab_kg`),
  CONSTRAINT `fk_shipping_rates_zone`
    FOREIGN KEY (`zone_id`) REFERENCES `shipping_zones` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. PINCODES
CREATE TABLE `pincodes` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pincode`    CHAR(6) NOT NULL,
  `zone_id`    INT UNSIGNED NULL,
  `city`       VARCHAR(120) NULL,
  `state`      VARCHAR(120) NULL,
  `state_code` CHAR(2) NULL COMMENT 'GST state code',
  `cod_policy` ENUM('none','full','advance_only') NOT NULL DEFAULT 'none'
               COMMENT 'none = prepaid only; full = COD or advance+COD; advance_only = COD only with partial advance',
  `status`     ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_pincodes_pincode` (`pincode`),
  KEY `idx_pincodes_zone` (`zone_id`),
  KEY `idx_pincodes_status_cod` (`status`, `cod_policy`),
  CONSTRAINT `fk_pincodes_zone`
    FOREIGN KEY (`zone_id`) REFERENCES `shipping_zones` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. ADDRESSES
CREATE TABLE `addresses` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`       INT UNSIGNED NOT NULL,
  `name`          VARCHAR(150) NOT NULL,
  `phone`         VARCHAR(16) NOT NULL,
  `address_line1` VARCHAR(255) NOT NULL,
  `address_line2` VARCHAR(255) NULL,
  `landmark`      VARCHAR(150) NULL,
  `city`          VARCHAR(120) NOT NULL,
  `state`         VARCHAR(120) NOT NULL COMMENT 'Name from the fixed IndianStates list',
  `state_code`    CHAR(2) NOT NULL COMMENT 'GST state code',
  `pincode`       CHAR(6) NOT NULL,
  `country`       VARCHAR(80) NOT NULL DEFAULT 'India',
  `address_type`  ENUM('home','office','other') NOT NULL DEFAULT 'home',
  `company_name`  VARCHAR(190) NULL COMMENT 'B2B buyer, optional',
  `gstin`         VARCHAR(15) NULL COMMENT 'B2B buyer GSTIN, optional; first 2 digits = state_code',
  `is_default`    TINYINT(1) NOT NULL DEFAULT 0,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_addresses_user_default` (`user_id`, `is_default`),
  KEY `idx_addresses_pincode` (`pincode`),
  CONSTRAINT `fk_addresses_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. CART
CREATE TABLE `cart` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `quantity`   INT UNSIGNED NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_cart_user_product` (`user_id`, `product_id`),
  KEY `idx_cart_product` (`product_id`),
  CONSTRAINT `fk_cart_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_cart_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. ORDERS
CREATE TABLE `orders` (
  `id`                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_number`            VARCHAR(20) NOT NULL,
  `user_id`                 INT UNSIGNED NOT NULL,
  `idempotency_key`         CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `row_version`             INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Optimistic lock for admin forms',
  -- amounts (GST-inclusive)
  `subtotal`                DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00 COMMENT 'Sum of item gross',
  `shipping_cost`           DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00 COMMENT 'Incl. GST when shipping_gst_percent > 0',
  `shipping_gst_percent`    DECIMAL(5,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `shipping_taxable_amount` DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `shipping_tax_amount`     DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `shipping_cgst_amount`    DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `shipping_sgst_amount`    DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `shipping_igst_amount`    DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `shipping_hsn_code`       VARCHAR(8) NULL COMMENT 'HSN of the principal item (composite supply)',
  `taxable_amount`          DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00 COMMENT 'Items + shipping',
  `tax_amount`              DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00 COMMENT 'Items + shipping',
  `cgst_amount`             DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `sgst_amount`             DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `igst_amount`             DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `final_amount`            DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00 COMMENT 'subtotal + shipping_cost',
  -- payment plan
  `payment_plan`            ENUM('full','partial_advance') NOT NULL DEFAULT 'full',
  `payment_method`          ENUM('wallet','upi','bank_transfer','cod') NOT NULL COMMENT 'full: the method; partial: the advance method (never cod)',
  `balance_mode`            ENUM('cod','online') NULL COMMENT 'partial_advance only',
  `advance_amount`          DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00 COMMENT '0 for full plan',
  `amount_paid`             DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00 COMMENT 'Sum of verified order_payments',
  `amount_refunded`         DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `rto_deduction_amount`    DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `payment_status`          ENUM('pending','proof_uploaded','partially_paid','paid','failed','refunded','partially_refunded','retained','void')
                            NOT NULL DEFAULT 'pending',
  `order_status`            ENUM('pending','confirmed','processing','shipped','delivered','returned','cancelled')
                            NOT NULL DEFAULT 'pending',
  `payment_expires_at`      DATETIME NULL COMMENT 'Auto-cancel time while the first required payment is unpaid',
  `balance_due_by`          DATETIME NULL COMMENT 'partial_advance + online balance',
  -- shipping snapshot
  `total_weight_kg`         DECIMAL(10,3) UNSIGNED NOT NULL DEFAULT 0.000,
  `volumetric_weight_kg`    DECIMAL(10,3) UNSIGNED NOT NULL DEFAULT 0.000,
  `chargeable_weight_kg`    DECIMAL(10,3) UNSIGNED NOT NULL DEFAULT 0.000,
  `shipping_rate_type`      ENUM('prepaid','cod') NOT NULL DEFAULT 'prepaid',
  `shipping_breakdown`      LONGTEXT NULL COMMENT 'JSON snapshot: zone, slab, base rate, extra kg charge, COD fee, minimum applied',
  `shipping_address`        LONGTEXT NOT NULL COMMENT 'JSON snapshot',
  `shipping_pincode`        CHAR(6) NOT NULL,
  `shipping_state_code`     CHAR(2) NOT NULL,
  `shipping_zone_id`        INT UNSIGNED NULL,
  `shipping_zone_name`      VARCHAR(150) NULL,
  `courier_name`            VARCHAR(150) NULL,
  `tracking_number`         VARCHAR(150) NULL,
  -- timeline
  `advance_paid_at`         DATETIME NULL,
  `paid_at`                 DATETIME NULL COMMENT 'Fully paid',
  `confirmed_at`            DATETIME NULL,
  `processing_at`           DATETIME NULL,
  `shipped_at`              DATETIME NULL,
  `delivered_at`            DATETIME NULL,
  `returned_at`             DATETIME NULL,
  `cancelled_at`            DATETIME NULL,
  `cancelled_by`            ENUM('customer','admin','system') NULL,
  `cancel_reason`           TEXT NULL,
  `notes`                   TEXT NULL COMMENT 'Customer note',
  `admin_notes`             TEXT NULL,
  -- flags
  `is_shipping_overridden`  TINYINT(1) NOT NULL DEFAULT 0,
  `is_review_order`         TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Store review account; never verified or shipped',
  `stock_restored`          TINYINT(1) NOT NULL DEFAULT 0,
  `manual_override_used`    TINYINT(1) NOT NULL DEFAULT 0,
  -- documents, issued at dispatch (GST rule 46: <= 16 chars, consecutive per financial year)
  `invoice_type`            ENUM('tax_invoice','bill_of_supply','sales_bill') NULL,
  `invoice_number`          VARCHAR(16) NULL,
  `invoice_date`            DATETIME NULL,
  `credit_note_number`      VARCHAR(16) NULL,
  `credit_note_date`        DATETIME NULL,
  `seller_legal_name`       VARCHAR(190) NULL,
  `seller_gstin`            VARCHAR(15) NULL,
  `seller_state`            VARCHAR(120) NULL,
  `seller_state_code`       CHAR(2) NULL,
  `seller_address`          VARCHAR(500) NULL,
  `place_of_supply`         VARCHAR(120) NULL,
  `buyer_gstin`             VARCHAR(15) NULL COMMENT 'Snapshot of the address GSTIN',
  `created_at`              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_orders_order_number` (`order_number`),
  UNIQUE KEY `uniq_orders_invoice_number` (`invoice_number`),
  UNIQUE KEY `uniq_orders_credit_note_number` (`credit_note_number`),
  UNIQUE KEY `uniq_orders_user_idempotency` (`user_id`, `idempotency_key`),
  KEY `idx_orders_user_created` (`user_id`, `created_at`),
  KEY `idx_orders_status_created` (`order_status`, `created_at`),
  KEY `idx_orders_payment_created` (`payment_status`, `created_at`),
  KEY `idx_orders_plan_status` (`payment_plan`, `order_status`),
  KEY `idx_orders_expiry` (`order_status`, `payment_expires_at`),
  KEY `idx_orders_balance_due` (`balance_due_by`),
  KEY `idx_orders_created` (`created_at`),
  KEY `idx_orders_zone` (`shipping_zone_id`),
  CONSTRAINT `fk_orders_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_orders_shipping_zone`
    FOREIGN KEY (`shipping_zone_id`) REFERENCES `shipping_zones` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. ORDER ITEMS (snapshot)
CREATE TABLE `order_items` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id`         BIGINT UNSIGNED NOT NULL,
  `product_id`       INT UNSIGNED NULL,
  `product_name`     VARCHAR(190) NOT NULL,
  `product_sku`      VARCHAR(80)  NOT NULL,
  `product_unit`     VARCHAR(40)  NULL,
  `product_hsn_code` VARCHAR(8)   NULL,
  `product_weight`   DECIMAL(10,3) UNSIGNED NOT NULL DEFAULT 0.000,
  `product_length`   DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `product_width`    DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `product_height`   DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `quantity`         INT UNSIGNED NOT NULL DEFAULT 1,
  `unit_price`       DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00 COMMENT 'GST-inclusive',
  `gst_percent`      DECIMAL(5,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `taxable_amount`   DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `tax_amount`       DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `cgst_amount`      DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `sgst_amount`      DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `igst_amount`      DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `total`            DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00 COMMENT 'unit_price x quantity',
  `created_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_order_items_order` (`order_id`),
  KEY `idx_order_items_product` (`product_id`),
  KEY `idx_order_items_sku` (`product_sku`),
  CONSTRAINT `fk_order_items_order`
    FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_order_items_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. ORDER STATUS LOGS
CREATE TABLE `order_status_logs` (
  `id`                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id`           BIGINT UNSIGNED NOT NULL,
  `admin_id`           INT UNSIGNED NULL,
  `admin_name`         VARCHAR(150) NULL,
  `actor`              ENUM('customer','admin','system') NOT NULL DEFAULT 'system',
  `status_type`        ENUM('order_status','payment_status','payment','shipping','wallet','document','system') NOT NULL,
  `old_status`         VARCHAR(80) NULL,
  `new_status`         VARCHAR(80) NOT NULL,
  `reason`             TEXT NULL,
  `is_manual_override` TINYINT(1) NOT NULL DEFAULT 0,
  `ip_address`         VARCHAR(45) NULL,
  `created_at`         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_osl_order_created` (`order_id`, `created_at`),
  KEY `idx_osl_admin` (`admin_id`),
  KEY `idx_osl_type` (`status_type`),
  KEY `idx_osl_override` (`is_manual_override`),
  CONSTRAINT `fk_osl_order`
    FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_osl_admin`
    FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. DOCUMENT SEQUENCES (consecutive numbers per document type and financial year)
CREATE TABLE `document_sequences` (
  `doc_type`    ENUM('tax_invoice','bill_of_supply','sales_bill','payment_receipt','credit_note') NOT NULL,
  `fiscal_year` CHAR(4) NOT NULL COMMENT 'e.g. 2627 = 1 Apr 2026 - 31 Mar 2027',
  `last_number` INT UNSIGNED NOT NULL DEFAULT 0,
  `updated_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`doc_type`, `fiscal_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. WALLET REQUESTS (top-ups and withdrawals)
CREATE TABLE `wallet_requests` (
  `id`                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`               INT UNSIGNED NOT NULL,
  `idempotency_key`       CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `request_type`          ENUM('topup','withdrawal') NOT NULL DEFAULT 'topup',
  `amount`                DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `payment_proof`         VARCHAR(255) NULL COMMENT 'Private file; required for topup',
  `reference_note`        VARCHAR(255) NULL,
  `payout_method`         ENUM('upi','bank_transfer') NULL COMMENT 'withdrawal only',
  `payout_details`        TEXT NULL COMMENT 'AES-256-GCM encrypted JSON (enc1:...); never logged; cleared by retention',
  `payout_reference`      VARCHAR(150) NULL COMMENT 'UTR entered by admin',
  `status`                ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  `admin_notes`           TEXT NULL,
  `processed_by_admin_id` INT UNSIGNED NULL,
  `receipt_number`        VARCHAR(16) NULL COMMENT 'Payment receipt for an approved topup',
  `receipt_date`          DATETIME NULL,
  `approved_at`           DATETIME NULL,
  `rejected_at`           DATETIME NULL,
  `cancelled_at`          DATETIME NULL,
  `created_at`            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_wr_user_idempotency` (`user_id`, `idempotency_key`),
  UNIQUE KEY `uniq_wr_receipt_number` (`receipt_number`),
  KEY `idx_wr_user_created` (`user_id`, `created_at`),
  KEY `idx_wr_status_type_created` (`status`, `request_type`, `created_at`),
  KEY `idx_wr_admin` (`processed_by_admin_id`),
  CONSTRAINT `fk_wr_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_wr_admin`
    FOREIGN KEY (`processed_by_admin_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. WALLET TRANSACTIONS (append-only ledger)
CREATE TABLE `wallet_transactions` (
  `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`             INT UNSIGNED NOT NULL,
  `operation_key`       CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'SHA-256 of e.g. order_refund:123',
  `amount`              DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `type`                ENUM('credit','debit') NOT NULL,
  `description`         VARCHAR(500) NOT NULL,
  `order_id`            BIGINT UNSIGNED NULL,
  `wallet_request_id`   BIGINT UNSIGNED NULL,
  `reference_type`      ENUM('order_payment','order_refund','wallet_topup','withdrawal_hold','withdrawal_reversal','manual_adjustment','system')
                        NOT NULL DEFAULT 'system',
  `reference_id`        VARCHAR(100) NULL,
  `balance_before`      DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `balance_after`       DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `created_by_admin_id` INT UNSIGNED NULL,
  `created_at`          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_wt_operation_key` (`operation_key`),
  KEY `idx_wt_user_created` (`user_id`, `created_at`),
  KEY `idx_wt_order` (`order_id`),
  KEY `idx_wt_request` (`wallet_request_id`),
  KEY `idx_wt_admin` (`created_by_admin_id`),
  KEY `idx_wt_reference_type` (`reference_type`),
  CONSTRAINT `fk_wt_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_wt_order`
    FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_wt_request`
    FOREIGN KEY (`wallet_request_id`) REFERENCES `wallet_requests` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_wt_admin`
    FOREIGN KEY (`created_by_admin_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 17. ORDER PAYMENTS (full / advance / balance rows; sum of amounts = orders.final_amount)
CREATE TABLE `order_payments` (
  `id`                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id`              BIGINT UNSIGNED NOT NULL,
  `user_id`               INT UNSIGNED NOT NULL,
  `purpose`               ENUM('full','advance','balance') NOT NULL,
  `method`                ENUM('wallet','upi','bank_transfer','cod_cash') NULL COMMENT 'NULL = online balance, method not chosen yet',
  `amount`                DECIMAL(12,2) UNSIGNED NOT NULL,
  `status`                ENUM('awaiting_payment','proof_uploaded','verified','rejected','cancelled') NOT NULL DEFAULT 'awaiting_payment',
  `proof_file`            VARCHAR(255) NULL COMMENT 'Private file name',
  `bank_reference`        VARCHAR(150) NULL COMMENT 'UTR / reference entered by customer',
  `proof_uploaded_at`     DATETIME NULL,
  `reject_reason`         VARCHAR(500) NULL,
  `rejected_at`           DATETIME NULL,
  `verified_at`           DATETIME NULL,
  `verified_by_admin_id`  INT UNSIGNED NULL,
  `is_manual_override`    TINYINT(1) NOT NULL DEFAULT 0,
  `wallet_transaction_id` BIGINT UNSIGNED NULL,
  `receipt_number`        VARCHAR(16) NULL COMMENT 'Payment receipt, set when a UPI/bank row is verified',
  `receipt_date`          DATETIME NULL,
  `created_at`            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_op_order_purpose` (`order_id`, `purpose`),
  UNIQUE KEY `uniq_op_wallet_tx` (`wallet_transaction_id`),
  UNIQUE KEY `uniq_op_receipt_number` (`receipt_number`),
  KEY `idx_op_status_created` (`status`, `created_at`),
  KEY `idx_op_user` (`user_id`),
  KEY `idx_op_admin` (`verified_by_admin_id`),
  CONSTRAINT `fk_op_order`
    FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_op_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_op_admin`
    FOREIGN KEY (`verified_by_admin_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_op_wallet_tx`
    FOREIGN KEY (`wallet_transaction_id`) REFERENCES `wallet_transactions` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 18. BLOG POSTS
CREATE TABLE `blog_posts` (
  `id`                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title`               VARCHAR(190) NOT NULL,
  `slug`                VARCHAR(190) NOT NULL,
  `excerpt`             VARCHAR(500) NULL,
  `content`             LONGTEXT NOT NULL COMMENT 'Sanitized HTML',
  `image`               VARCHAR(255) NULL,
  `views`               INT UNSIGNED NOT NULL DEFAULT 0,
  `status`              ENUM('draft','published','inactive') NOT NULL DEFAULT 'draft',
  `published_at`        DATETIME NULL,
  `created_by_admin_id` INT UNSIGNED NULL,
  `created_at`          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_blog_posts_slug` (`slug`),
  KEY `idx_bp_status_published` (`status`, `published_at`),
  KEY `idx_bp_admin` (`created_by_admin_id`),
  FULLTEXT KEY `ft_blog_search` (`title`, `excerpt`),
  CONSTRAINT `fk_bp_admin`
    FOREIGN KEY (`created_by_admin_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 19. HERO SLIDES
CREATE TABLE `hero_slides` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title`         VARCHAR(190) NOT NULL,
  `subtitle`      VARCHAR(500) NULL,
  `image`         VARCHAR(255) NOT NULL,
  `button_text`   VARCHAR(80)  NULL,
  `button_link`   VARCHAR(255) NULL COMMENT 'Relative path or same-site URL only',
  `display_order` INT UNSIGNED NOT NULL DEFAULT 0,
  `status`        ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_hs_status_order` (`status`, `display_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 20. OTP ATTEMPTS
CREATE TABLE `otp_attempts` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`         INT UNSIGNED NULL COMMENT 'Required for change_phone and reauth',
  `challenge_id`    CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `phone`           VARCHAR(16) NOT NULL COMMENT 'E.164',
  `ip_address`      VARCHAR(45) NULL,
  `otp_hash`        VARCHAR(255) NULL COMMENT 'NULL for a Firebase-verified reauth grant',
  `purpose`         ENUM('login','change_phone','reauth') NOT NULL DEFAULT 'login',
  `send_status`     ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
  `verify_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `is_verified`     TINYINT(1) NOT NULL DEFAULT 0,
  `expires_at`      DATETIME NOT NULL,
  `verified_at`     DATETIME NULL,
  `consumed_at`     DATETIME NULL COMMENT 'Reauth grant used (single use)',
  `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_otp_challenge` (`challenge_id`),
  KEY `idx_otp_phone_created` (`phone`, `created_at`),
  KEY `idx_otp_ip_created` (`ip_address`, `created_at`),
  KEY `idx_otp_user` (`user_id`),
  KEY `idx_otp_expires` (`expires_at`),
  CONSTRAINT `fk_otp_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 21. IDEMPOTENCY KEYS
CREATE TABLE `idempotency_keys` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor_id`        INT UNSIGNED NOT NULL,
  `operation`       VARCHAR(80) NOT NULL,
  `idempotency_key` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'SHA-256 of the client key',
  `request_hash`    CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status`          ENUM('processing','completed','failed') NOT NULL DEFAULT 'processing',
  `response_code`   SMALLINT UNSIGNED NULL,
  `response_body`   LONGTEXT NULL,
  `resource_type`   VARCHAR(80) NULL,
  `resource_id`     VARCHAR(100) NULL,
  `expires_at`      DATETIME NOT NULL,
  `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_idempotency_actor_operation_key` (`actor_id`, `operation`, `idempotency_key`),
  KEY `idx_idempotency_expiry` (`expires_at`),
  CONSTRAINT `fk_idempotency_actor`
    FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 22. ADMIN AUDIT LOGS
CREATE TABLE `admin_audit_logs` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `admin_id`      INT UNSIGNED NULL,
  `admin_name`    VARCHAR(150) NULL,
  `action`        VARCHAR(100) NOT NULL,
  `resource_type` VARCHAR(80) NOT NULL,
  `resource_id`   VARCHAR(100) NULL,
  `before_data`   LONGTEXT NULL COMMENT 'Redacted JSON',
  `after_data`    LONGTEXT NULL COMMENT 'Redacted JSON',
  `ip_address`    VARCHAR(45) NULL,
  `request_id`    CHAR(36) NULL,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_admin_audit_admin_created` (`admin_id`, `created_at`),
  KEY `idx_admin_audit_resource` (`resource_type`, `resource_id`),
  KEY `idx_admin_audit_action_created` (`action`, `created_at`),
  CONSTRAINT `fk_admin_audit_admin`
    FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 23. EMAIL OUTBOX
CREATE TABLE `email_outbox` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `dedupe_key`   CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'SHA-256 of event + id',
  `to_email`     VARCHAR(190) NOT NULL,
  `to_name`      VARCHAR(150) NULL,
  `template`     VARCHAR(80) NOT NULL,
  `subject`      VARCHAR(255) NOT NULL,
  `body_html`    LONGTEXT NOT NULL,
  `body_text`    LONGTEXT NOT NULL,
  `related_type` VARCHAR(40) NULL,
  `related_id`   VARCHAR(100) NULL,
  `status`       ENUM('queued','sent','failed') NOT NULL DEFAULT 'queued',
  `attempts`     TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `last_error`   VARCHAR(500) NULL,
  `send_after`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `sent_at`      DATETIME NULL,
  `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_email_dedupe` (`dedupe_key`),
  KEY `idx_email_status_send_after` (`status`, `send_after`),
  KEY `idx_email_related` (`related_type`, `related_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- TRIGGERS: the wallet ledger is append-only
CREATE TRIGGER `trg_wallet_transactions_no_update`
BEFORE UPDATE ON `wallet_transactions`
FOR EACH ROW SIGNAL SQLSTATE '45000'
SET MESSAGE_TEXT = 'wallet_transactions is append-only';

CREATE TRIGGER `trg_wallet_transactions_no_delete`
BEFORE DELETE ON `wallet_transactions`
FOR EACH ROW SIGNAL SQLSTATE '45000'
SET MESSAGE_TEXT = 'wallet_transactions is append-only';
```

### 22.2 `database/seed.sql` (सिर्फ़ fresh install पर, एक बार)

```sql
-- ManasFresh v3 default non-sensitive data (website + mobile app). Run once on a fresh install, never on upgrade.
-- No administrator is seeded: the installer creates it with user-entered values.
-- The installer replaces the empty app_secret_key with 32 random bytes (base64url).

INSERT INTO `settings` (`setting_key`, `setting_value`, `setting_type`, `autoload`) VALUES
-- general
('site_name',                       'ManasFresh',               'text',     1),
('site_tagline',                    'Pure Organic, Pure Life',  'text',     1),
('site_email',                      '',                         'text',     1),
('site_phone',                      '',                         'text',     1),
('site_address',                    'India',                    'text',     1),
('about_us_content',                '<p>Welcome to ManasFresh.</p>', 'html', 1),
('currency',                        'INR',                      'text',     1),
('currency_symbol',                 '₹',                        'text',     1),
('base_url',                        '',                         'text',     1),
('timezone',                        'Asia/Kolkata',             'text',     1),
('app_env',                         'production',               'text',     0),
('app_secret_key',                  '',                         'password', 0),
('schema_version',                  '3',                        'number',   0),
('customer_panel_enabled',          '1',                        'boolean',  1),
('maintenance_mode',                '0',                        'boolean',  1),
('maintenance_message',             'We are updating the store. Please check back soon.', 'text', 1),
-- seller and GST
('gst_enabled',                     '1',                        'boolean',  1),
('seller_legal_name',               '',                         'text',     1),
('seller_gstin',                    '',                         'text',     1),
('seller_state',                    '',                         'text',     1),
('seller_state_code',               '',                         'text',     1),
('seller_address',                  '',                         'text',     1),
('invoice_prefix',                  'MF',                       'text',     0),
('shipping_gst_mode',               'principal_rate',           'text',     1),
('allow_interstate_without_gstin',  '0',                        'boolean',  1),
('unmapped_pincode_prepaid',        '1',                        'boolean',  1),
('unmapped_pincode_cod_policy',     'none',                     'text',     1),
('eway_bill_threshold',             '50000',                    'number',   0),
-- legal (Consumer Protection (E-Commerce) Rules 2020)
('grievance_officer_name',          '',                         'text',     1),
('grievance_officer_email',         '',                         'text',     1),
('grievance_officer_phone',         '',                         'text',     1),
('privacy_policy_content',          '<p>We collect your name, phone, email and delivery address only to process your orders. You can delete your account from your profile. Order, invoice and payment records are kept for the period required by tax law.</p>', 'html', 1),
('account_deletion_content',        '<p>Sign in, open Profile and choose Delete account. You must have no open orders and a zero wallet balance (request a withdrawal first). Your name, phone, email and addresses are removed. Orders, invoices and payment records are kept for the period required by tax law.</p>', 'html', 1),
('terms_content',                   '<p>Prices include GST. Orders are confirmed after payment verification.</p>', 'html', 1),
('refund_policy_content',           '<p>Cancelled orders are refunded to your ManasFresh wallet. You can request a wallet withdrawal to your bank or UPI.</p>', 'html', 1),
('shipping_policy_content',         '<p>Delivery times depend on your pincode and are shown at checkout.</p>', 'html', 1),
-- payments
('wallet_enabled',                  '1',                        'boolean',  1),
('upi_enabled',                     '0',                        'boolean',  1),
('bank_enabled',                    '0',                        'boolean',  1),
('cod_enabled',                     '0',                        'boolean',  1),
('upi_id',                          '',                         'text',     0),
('upi_payee_name',                  '',                         'text',     0),
('upi_number',                      '',                         'text',     0),
('bank_name',                       '',                         'text',     0),
('bank_account_name',               '',                         'text',     0),
('bank_account_number',             '',                         'text',     0),
('bank_ifsc',                       '',                         'text',     0),
('bank_branch',                     '',                         'text',     0),
('cod_max_order_amount',            '0',                        'number',   1),
('unpaid_order_expiry_hours',       '24',                       'number',   1),
-- partial advance
('partial_advance_enabled',         '0',                        'boolean',  1),
('partial_advance_type',            'percent',                  'text',     1),
('partial_advance_value',           '20',                       'number',   1),
('partial_advance_min_amount',      '100',                      'number',   1),
('partial_advance_min_order_value', '500',                      'number',   1),
('partial_advance_balance_modes',   'cod',                      'text',     1),
('partial_advance_required_for_cod','0',                        'boolean',  1),
('partial_advance_rto_deduction',   'shipping_cost',            'text',     1),
('partial_balance_due_days',        '7',                        'number',   1),
('partial_advance_policy_text',     '<p>Pay a part of the order amount now and the rest later. If you cancel before dispatch, the full amount paid is refunded to your wallet. If a cash-on-delivery order is refused at delivery, the shipping charge may be deducted from the advance and the rest is refunded to your wallet.</p>', 'html', 1),
-- wallet
('wallet_min_addition',             '100',                      'number',   1),
('wallet_max_addition',             '100000',                   'number',   1),
('wallet_withdrawal_enabled',       '1',                        'boolean',  1),
('wallet_min_withdrawal',           '100',                      'number',   1),
-- shipping
('volumetric_divisor',              '5000',                     'number',   1),
('weight_rounding_mode',            'next_0_5kg',               'text',     1),
('low_stock_threshold',             '5',                        'number',   1),
-- OTP
('otp_mode',                        'disabled',                 'text',     1),
('dummy_otp',                       '',                         'password', 0),
('otp_expiry_minutes',              '5',                        'number',   1),
('otp_resend_cooldown_seconds',     '60',                       'number',   1),
('otp_max_per_phone_per_hour',      '5',                        'number',   1),
('otp_max_per_ip_per_hour',         '20',                       'number',   1),
('otp_max_verify_attempts',         '5',                        'number',   1),
('sms_webhook_url',                 '',                         'text',     0),
('sms_webhook_token',               '',                         'password', 0),
('sms_sender_id',                   '',                         'text',     0),
('firebase_web_api_key',            '',                         'text',     1),
('firebase_auth_domain',            '',                         'text',     1),
('firebase_project_id',             '',                         'text',     1),
('firebase_app_id',                 '',                         'text',     1),
-- email
('smtp_enabled',                    '0',                        'boolean',  0),
('smtp_host',                       '',                         'text',     0),
('smtp_port',                       '587',                      'number',   0),
('smtp_username',                   '',                         'text',     0),
('smtp_password',                   '',                         'password', 0),
('smtp_encryption',                 'tls',                      'text',     0),
('smtp_from_email',                 '',                         'text',     0),
('smtp_from_name',                  'ManasFresh',               'text',     0),
('admin_notification_email',        '',                         'text',     0),
-- mobile app
('app_min_version_android',         '1.0.0',                    'text',     1),
('app_min_version_ios',             '1.0.0',                    'text',     1),
('app_store_url_android',           '',                         'text',     1),
('app_store_url_ios',               '',                         'text',     1),
('retention_token_days',            '90',                       'number',   0),
('review_login_enabled',            '0',                        'boolean',  0),
('review_phone',                    '',                         'text',     0),
('review_otp',                      '',                         'password', 0),
-- retention
('retention_otp_days',              '30',                       'number',   0),
('retention_temp_upload_hours',     '24',                       'number',   0),
('retention_proof_days',            '2190',                     'number',   0),
('retention_payout_details_days',   '180',                      'number',   0),
('retention_email_days',            '90',                       'number',   0),
('retention_audit_days',            '365',                      'number',   0);

INSERT INTO `categories` (`id`, `name`, `slug`, `description`, `status`, `display_order`) VALUES
(1, 'Organic Products', 'organic-products', 'Default organic products category.', 'active', 1);

INSERT INTO `shipping_zones`
(`id`, `zone_name`, `courier_name`, `estimated_delivery_days`, `is_fallback`, `status`) VALUES
(1, 'Local Zone',    'Default Courier', '1-3 days', 0, 'active'),
(2, 'Regional Zone', 'Default Courier', '3-5 days', 0, 'active'),
(3, 'Fallback Zone', 'Default Courier', '5-8 days', 1, 'active');

INSERT INTO `shipping_rates`
(`zone_id`, `slab_kg`, `prepaid_rate`, `cod_rate`, `prepaid_extra_per_kg`, `cod_extra_per_kg`,
 `cod_handling_fee`, `minimum_shipping_charge`, `status`) VALUES
(1,  2.00,  60.00,   90.00, 25.00, 35.00, 30.00,  60.00, 'active'),
(1,  5.00, 120.00,  160.00, 25.00, 35.00, 30.00,  60.00, 'active'),
(1, 10.00, 220.00,  280.00, 25.00, 35.00, 30.00,  60.00, 'active'),
(1, 20.00, 400.00,  500.00, 25.00, 35.00, 30.00,  60.00, 'active'),
(2,  2.00,  90.00,  130.00, 35.00, 45.00, 40.00,  90.00, 'active'),
(2,  5.00, 180.00,  240.00, 35.00, 45.00, 40.00,  90.00, 'active'),
(2, 10.00, 340.00,  430.00, 35.00, 45.00, 40.00,  90.00, 'active'),
(2, 20.00, 650.00,  820.00, 35.00, 45.00, 40.00,  90.00, 'active'),
(3,  2.00, 120.00,  180.00, 45.00, 60.00, 50.00, 120.00, 'active'),
(3,  5.00, 240.00,  340.00, 45.00, 60.00, 50.00, 120.00, 'active'),
(3, 10.00, 460.00,  620.00, 45.00, 60.00, 50.00, 120.00, 'active'),
(3, 20.00, 900.00, 1200.00, 45.00, 60.00, 50.00, 120.00, 'active');
```

### 22.3 `database/reset.sql` (सारा data delete; सिर्फ़ section 21 वाली reset process से)

```sql
-- DESTRUCTIVE: drops all 24 ManasFresh tables (and their triggers). Back up first.
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `email_outbox`;
DROP TABLE IF EXISTS `admin_audit_logs`;
DROP TABLE IF EXISTS `idempotency_keys`;
DROP TABLE IF EXISTS `otp_attempts`;
DROP TABLE IF EXISTS `hero_slides`;
DROP TABLE IF EXISTS `blog_posts`;
DROP TABLE IF EXISTS `order_payments`;
DROP TABLE IF EXISTS `wallet_transactions`;
DROP TABLE IF EXISTS `wallet_requests`;
DROP TABLE IF EXISTS `document_sequences`;
DROP TABLE IF EXISTS `order_status_logs`;
DROP TABLE IF EXISTS `order_items`;
DROP TABLE IF EXISTS `orders`;
DROP TABLE IF EXISTS `cart`;
DROP TABLE IF EXISTS `addresses`;
DROP TABLE IF EXISTS `pincodes`;
DROP TABLE IF EXISTS `shipping_rates`;
DROP TABLE IF EXISTS `shipping_zones`;
DROP TABLE IF EXISTS `products`;
DROP TABLE IF EXISTS `categories`;
DROP TABLE IF EXISTS `settings`;
DROP TABLE IF EXISTS `access_tokens`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `schema_migrations`;
SET FOREIGN_KEY_CHECKS = 1;
```

### 22.4 Migrations
- `database/migrations/` खाली शुरू। Fresh install का baseline `0001_schema` और `0002_seed` नाम से `schema_migrations` में दर्ज।
- आगे की हर migration `NNNN_description.sql` (0003 से), सिर्फ़ additive: `CREATE TABLE`, `ALTER TABLE ... ADD`, नई settings `INSERT IGNORE`।

---

## 23. Tests और CI

**PHPUnit suites:**
- **Unit:** Money; GST (हर rate, odd paisa, shipping GST दोनों modes, section 10 का उदाहरण ठीक paise तक); Shipping (हर rounding mode, slab, extra kg, minimum, fallback, COD fee; grams में exact, जैसे 0.3 kg और 1.5 kg की सीमाओं पर कोई extra slab नहीं); Partial advance arithmetic (11.3 के तीनों उदाहरण); Document numbers (format, 16 अक्षर, FY boundary 31 मार्च 23:59 IST बनाम 1 अप्रैल 00:00 IST, Tax Invoice बनाम Bill of Supply बनाम Sales Bill); GSTIN checksum; phone normalization; payout details encrypt/decrypt; UPI link encoding; validators, HTML sanitizer, Indian states।
- **Integration (असली MySQL/MariaDB):** installer, resume, foreign DB पर मना; triggers; order placement (हर plan), idempotency, concurrency (दो processes, आख़िरी stock); verify race; cancel/RTO refund एक बार; auto-expiry; wallet top-up/withdrawal ठीक एक बार और reconciliation; document numbers concurrency में भी लगातार; session_version logout; account delete की शर्तें; admin/blocked phone पर SMS न जाए और जवाब सामान्य phone जैसा हो; phone change के दोनों कदम और reauth grant (10 मिनट, एक बार, `PHONE_IN_USE` पर grant बचा रहे); admin/blocked phone पर भी `challenge_id` लौटे; wallet request cancel और admin reject एक साथ → refund एक बार; review order पर verify/ship 409 और 2 घंटे में auto-cancel; बिना GSTIN inter-state पर 422; token issue/revoke/expiry और `AUTH_CONFLICT`।
- **HTTP (Apache + PHP-FPM, असली `.htaccess`):** API contract (envelope, status codes, CSRF, unknown fields पर 422); protected paths 403/404 (root और sub-directory); uploads में PHP execute नहीं; proof download headers; maintenance 503; public settings में secrets नहीं; PDF proof स्वीकार, 4000 px से बड़ी image और animated WebP reject; multipart retry (नई boundary, वही file) पर stored response replay, 409 नहीं; verified row पर proof upload 409; maintenance में `settings.php`/`session.php` चलें; Bearer requests पर CSRF नहीं; signed document link expiry, छेड़छाड़ और गलत `t` पर reject।
- `tests/tools/security-scan.sh`: `eval`, superglobals सीधे SQL में, password के लिए `md5(`, hard-coded secrets।

**CI** (`.github/workflows/ci.yml`): PHP lint, security scan, unit, integration और HTTP suites इन conditions में:

| PHP | Database | Condition |
|---|---|---|
| 8.1 | MySQL 5.7 | defaults |
| 8.1 | MariaDB 10.3 | defaults |
| 8.2 | MySQL 8.0 | server time zone −08:00 |
| 8.2 | MariaDB 10.6 | restricted DB user (no SUPER) |
| 8.3 | MariaDB 10.11 | empty `sql_mode`, PHP `date.timezone=Asia/Kolkata`, OPcache `validate_timestamps=0` |
| 8.3 | MySQL 8.4 | restricted user + binary logging |
| 8.4 | MySQL 8.4 | server time zone +05:30, empty `sql_mode` |
| 8.4 | MariaDB 11.4 | `ONLY_FULL_GROUP_BY` + strict, binary logging, restricted user, OPcache `validate_timestamps=0` |

अलग job: MySQL 8.4, binary logging, बिना SUPER और बिना `log_bin_trust_function_creators` → installer trigger step पर साफ़ message के साथ रुके, setting ठीक करने पर resume होकर पूरा हो।

**App CI jobs:** `dart format --set-exit-if-changed`, `flutter analyze`, `flutter test`; debug APK (development, http emulator host); release APK (production, https; जाँच कि cleartext/debug network config नहीं है); staging App Bundle; iOS `--no-codesign` release build (`macos-26` runner, Xcode version pinned: `sudo xcode-select -s /Applications/Xcode_26.x.app`)। सबके artifacts upload हों।

`TESTING_CHECKLIST.md` में manual acceptance steps हों, Partial Advance के हर flow समेत, और app के हर screen के।

---

## 24. Scope से बाहर (इस version में नहीं)

- Push notifications
- Online payment gateway (Razorpay, PayU आदि)। UPI और bank manual proof से ही।
- Coupons/discounts
- Delivery के बाद customer की तरफ़ से return request
- Multi-vendor, multi-language, multi-currency
- एक payment को wallet + UPI में बाँटना
- OTP के अलावा कोई SMS
- E-invoice (IRN) और e-way bill बनाना; GST composition scheme
- Courier से COD remittance का मिलान (admin `delivered` करने को ही वसूली मानता है)
- App में admin panel (admin सिर्फ़ website पर)

---

## 25. Deliverables और क्रम

1. `composer.json`, `composer.lock` (commit हो), `.htaccess` files, `.env.example`, `config/config.example.json`, `.gitignore`
2. `database/schema.sql`, `seed.sql`, `reset.sql`, `migrations/README.md` (section 22 से हूबहू)
3. `includes/Core/*`, `includes/Http/*`
4. `includes/Services/*` (Money/GST/Shipping/PartialAdvance/Order/Payment/Wallet/DocumentNumber पहले)
5. `includes/Install/*`, `install/*`, `bin/*`
6. `api/*`
7. Storefront pages, `user/*`, `includes/views/*`, `assets/*`
8. `admin/*`
9. `tests/*`, `phpunit.xml`, `.github/workflows/ci.yml`
10. `app/` (section 26: `pubspec.yaml`, `pubspec.lock`, `lib/`, `test/`, `android/`, `ios/`, `assets/branding/`, `app/README.md`)। Branding images (icon 1024 × 1024 PNG, splash logo) user देगा; न हों तो site name के initials वाला सादा placeholder बनाएँ, ताकि `flutter_launcher_icons` step fail न हो।
11. `README.md` (architecture, API table, states, setup), `QUICKSTART.md` (shared hosting + local + app build), `FIREBASE.md` (नीचे), `TESTING_CHECKLIST.md`

`FIREBASE.md` में: project बनाना, authorized domains, phone auth चालू करना, SMS region policy में सिर्फ़ India (+91), App Check, test phone numbers, और SMS pumping से बचाव की चेतावनी; Android के SHA-1/SHA-256 fingerprints Firebase console में; iOS के लिए APNs key या reCAPTCHA fallback (Info.plist में encoded app ID वाला URL scheme)।

**Definition of done:**
- Fresh hosting पर installer के छहों steps पूरे हों।
- Section 10 और 11.3 के उदाहरण बिल्कुल वही रकम दें।
- हर plan का order place, verify, ship, deliver, cancel और return हो सके, और हर कदम पर reconciliation पास हो।
- App में login से लेकर Partial Advance order, proof upload, balance payment और account delete तक हर flow Android और iOS पर चले।
- सारे tests और CI jobs green हों।
- कोई secret client तक न पहुँचे।

---

## 26. Mobile app (Flutter)

### 26.1 Setup
- Flutter stable, Dart 3, state management Provider। Packages सीमित रखें: `provider`, `http`, `flutter_secure_storage`, `image_picker`, `url_launcher`, `intl`, `package_info_plus` (version check), `qr_flutter` (UPI QR), `flutter_widget_from_html_core` (sanitized HTML), `file_picker` (PDF proof), और Firebase mode के लिए `firebase_core` + `firebase_auth`। Idempotency-Key का UUID v4 `Random.secure()` से (अलग package नहीं)। Dev dependencies `flutter_launcher_icons` और `flutter_native_splash`, source images `app/assets/branding/` (icon 1024 × 1024 PNG, splash logo) से; generated files commit हों। Exact versions pinned, `pubspec.lock` commit।
- Android: applicationId `com.manasfresh.app`, minSdk 24, target/compile SDK 36, JDK 17। Release signing uncommitted `android/key.properties` से। Cleartext सिर्फ़ debug-only network security config में (`10.0.2.2`, `localhost`, `127.0.0.1`)। `<queries>` में `upi` scheme। Edge-to-edge layout (SDK 35+ में ज़रूरी) और 16 KB page size वाला build (Play Console की जाँच पास हो)।
- iOS: bundle ID `com.manasfresh.app`, deployment target 15.0, Xcode 26+। Photo library/camera usage descriptions, `PrivacyInfo.xcprivacy` privacy manifest, `LSApplicationQueriesSchemes` में `upi`।
- Configuration सिर्फ़ `--dart-define` से: `API_BASE_URL`, `APP_ENV` (`development|staging|production`), और Firebase के लिए `FIREBASE_API_KEY`, `FIREBASE_APP_ID`, `FIREBASE_PROJECT_ID`, `FIREBASE_SENDER_ID`। Staging, production और हर release build में `https` ज़रूरी; वरना "Configuration error" screen।

### 26.2 Screens
Splash (settings + version check), Force update, Maintenance, Login (phone → OTP या Firebase), Profile completion, Home (slides, featured, categories), Categories, Product list (search, filters, sort, infinite scroll), Product detail (pincode check), Cart, Checkout (address, payment plan, method, पूरा breakdown, policy checkbox), Order placed, Orders, Order detail (payment timeline, UPI button, proof upload, pay balance, cancel, documents), Addresses, Wallet (ledger, top-up, withdrawal), Profile, Change phone, Sign out of all devices, Delete account, Blog list/detail, About, Policy pages।

### 26.3 Behaviour
- Token `flutter_secure_storage` में। Logout या 401 पर हटे। कभी log न हो।
- हर request पर `Authorization: Bearer`। 15s timeout। Retry सिर्फ़ GET या Idempotency-Key वाली requests पर।
- Checkout, cancel, pay-balance और wallet requests के लिए Idempotency-Key (UUID v4) बटन दबाते ही बने, और उसी action के retry पर वही key दोबारा जाए।
- Server की सारी रकम (totals, advance, balance) वैसी ही दिखाएँ; app खुद कोई रकम न निकाले।
- Version check: `package_info_plus` का version और `app_min_version_*` numeric तरीके से (major.minor.patch, हर हिस्सा integer) मिलाएँ; string comparison नहीं (`1.10.0` > `1.2.0`)।
- About, blog, policy pages और `partial_advance_policy_text` का HTML `flutter_widget_from_html_core` से render, सिर्फ़ वही tags जो server का sanitizer allow करता है; links external browser में।
- 503 `MAINTENANCE_MODE` → Maintenance screen। Network error → friendly message और "फिर कोशिश करें"।
- App version < `app_min_version_*` → Force update screen (store link)।
- Proof upload: photo के लिए `image_picker` (`maxWidth: 2000`, `imageQuality: 80`), PDF के लिए `file_picker` (सिर्फ़ `.pdf`) → ≤ 5 MB → multipart।
- Documents (invoice, credit note, receipt) और अपना uploaded proof: `api/user/document.php` से signed URL लेकर `url_launcher` से browser में खोलें।
- States की list `api/init/settings.php` के `states` field से लें (app में hard-code नहीं)।
- UPI: `url_launcher` से `upi_link`; कोई UPI app न हो तो UPI ID copy button।
- Accessibility: system text scale का सम्मान, semantics labels, कम से कम 48dp touch targets।

### 26.4 Store की शर्तें
- App में और website पर account delete (section 6.1)। Public `page.php?slug=account-deletion` का URL store listing में दें।
- Store review के लिए review login (section 6.1) चालू करके phone + OTP review notes में दें।
- Privacy policy URL (`page.php?slug=privacy`)।
- Play Data safety और App Store privacy में बताएँ: phone, नाम, email, address, payment screenshots (सब order के लिए, कोई advertising नहीं)।

### 26.5 App tests
Widget tests: AppConfig (release में http reject), login flow (fake API), checkout में partial advance breakdown, maintenance और offline screens, force update। Unit tests: API client envelope parsing, idempotency key का retry पर reuse, version comparison (`1.10.0` बनाम `1.2.0`)।
