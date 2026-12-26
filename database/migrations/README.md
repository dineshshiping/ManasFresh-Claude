# Database migrations

- This directory starts empty. A fresh install records its baseline in `schema_migrations` as
  `0001_schema` (database/schema.sql) and `0002_seed` (database/seed.sql).
- Every later migration is a file named `NNNN_description.sql`, starting at `0003`
  (for example `0003_add_product_badges.sql`).
- Migrations must be additive only: `CREATE TABLE`, `ALTER TABLE ... ADD ...`, and new settings with
  `INSERT IGNORE INTO settings ...`. The migrator rejects any file that contains `DROP`, `TRUNCATE`
  or `DELETE`.
- The SHA-256 checksum of each applied file is stored. Never edit a file after it has been applied;
  add a new migration instead.
- Apply with `php bin/migrate.php` or Admin → Maintenance → Upgrade.
- To add the mobile app later, create one migration that adds the `access_tokens` table,
  the `orders.is_review_order` column and the app settings (`app_min_version_*`, `app_store_url_*`,
  `retention_token_days`, `review_login_enabled`, `review_phone`, `review_otp`), exactly as in
  section 22 of `ManasFresh_Website_App_Prompt_v3.md`.
