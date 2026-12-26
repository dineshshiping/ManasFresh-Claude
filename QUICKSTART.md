# Quick start

## Requirements

- PHP 8.1–8.4 with `pdo_mysql, json, mbstring, openssl, fileinfo, curl, gd` (GD with JPEG, PNG, WebP)
- MySQL 5.7 / 8.0 / 8.4 or MariaDB 10.3–11.4, InnoDB, utf8mb4. The DB user needs CREATE, ALTER, INDEX,
  REFERENCES and TRIGGER (plus SELECT/INSERT/UPDATE/DELETE).
- Apache 2.4 with `AllowOverride All`, `mod_rewrite`, `mod_headers`
- `upload_max_filesize >= 6M`, `post_max_size >= 8M`
- HTTPS in production

## A. Shared hosting (cPanel / Plesk)

1. **Build locally** (once): `composer install --no-dev --optimize-autoloader`. Upload the whole
   folder, including `vendor/`, to `public_html/` (or to `public_html/shop/` for a sub-directory).
2. **Private directory** (recommended): create `manasfresh-private` *next to* `public_html`
   (e.g. `/home/USER/manasfresh-private`), permission 700. If you cannot, the installer falls back to
   `storage/private/` (protected by `.htaccess`, and checked over HTTP in step 6). You can also set
   `MANASFRESH_PRIVATE_DIR` in the hosting panel.
3. **Setup token**: create `manasfresh-private/setup-token.txt` containing a long random string
   (at least 16 characters), or set `MANASFRESH_SETUP_TOKEN`.
4. **Database**: create an empty database (utf8mb4_unicode_ci) and a user with the privileges above.
   Use a dedicated database; the installer refuses one that already contains other tables.
5. Open `https://your-domain/install/` (or `/shop/install/`), enter the token and follow the 6 steps:
   requirements → database & site URL → schema → administrator → store settings → verify & finish.
   - If step 3 says *binary logging is enabled ... SUPER*: ask the host to set
     `log_bin_trust_function_creators = 1` (or grant SUPER), then press **Retry**. The installer resumes
     from the failed statement.
6. **Cron jobs** (cPanel → Cron Jobs):
   ```
   */15 * * * *  /usr/local/bin/php /home/USER/public_html/bin/cron.php     >/dev/null 2>&1
   30 2 * * *    /usr/local/bin/php /home/USER/public_html/bin/cleanup.php  >/dev/null 2>&1
   ```
7. Sign in at `/admin/`, then complete **Settings** (seller details, grievance officer, SMTP), add
   products, pincodes and shipping rates.
8. **Back up** the database and the private directory. Never change `app_secret_key`: OTP hashes and
   encrypted payout details depend on it.

Upgrades: upload the new files, then run `php bin/migrate.php`, or Admin → Maintenance → Apply
migrations (password required).

Forgotten admin password:
```
MF_RESET_ADMIN_EMAIL=admin@example.com MF_RESET_ADMIN_PASSWORD='a long new password 2026' php bin/admin-password.php
```

## B. Local development

```bash
git clone <repo> manasfresh && cd manasfresh
composer install
mysql -uroot -e "CREATE DATABASE manasfresh CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mkdir -p ../manasfresh-private

# CLI install (secrets only from the environment)
export MANASFRESH_PRIVATE_DIR=$(cd .. && pwd)/manasfresh-private
export MF_DB_HOST=127.0.0.1 MF_DB_NAME=manasfresh MF_DB_USER=root MF_DB_PASSWORD=
export MF_BASE_URL=http://127.0.0.1:8080/ MF_ENVIRONMENT=development
export MF_ADMIN_EMAIL=admin@example.com MF_ADMIN_PHONE=9800000001 MF_ADMIN_PASSWORD='DevAdminPassword1'
export MF_SELLER_LEGAL_NAME="My Organics" MF_SELLER_STATE_CODE=27 MF_SELLER_ADDRESS="Pune"
export MF_OTP_MODE=dummy MF_DUMMY_OTP=123456 MF_UPI_ENABLED=1 MF_UPI_ID=shop@okaxis MF_UPI_PAYEE="My Organics"
export MF_COD_ENABLED=1 MF_PARTIAL_ADVANCE=1 MF_STARTER_PINCODES="411001,1,full;400001,2,advance_only"
php bin/install-cli.php --skip-http-probe

# Serve (the router mirrors the .htaccess rules)
php -S 127.0.0.1:8080 -t . tests/tools/router.php
```

Open http://127.0.0.1:8080/ and sign in with any Indian mobile number and OTP `123456` (dummy mode,
development only). Admin: http://127.0.0.1:8080/admin/.

With Apache, point a vhost (or an `Alias /shop`) at the folder with `AllowOverride All`.

## Environment variables

See `.env.example`. The application never reads `.env` itself; set variables in the web server /
PHP-FPM pool (e.g. `env[MANASFRESH_PRIVATE_DIR] = ...` with `clear_env = no`) or the hosting panel.
