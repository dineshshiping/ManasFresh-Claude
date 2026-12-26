<?php
declare(strict_types=1);

namespace ManasFresh\Core;

/**
 * Read access to the `settings` table. Autoload rows are fetched once per request; others on demand.
 * `autoload` is only a server-side cache hint. Whether a key is public is decided only by PUBLIC_ALLOWLIST.
 */
final class Settings
{
    /** @var array<string,array{value:?string,type:string}> */
    private static array $cache = [];
    private static bool $autoloaded = false;
    /** @var array<string,string|null> */
    private static array $overrides = [];

    /** Exact keys and prefix patterns (ending with *) that api/init/settings.php may return. */
    public const PUBLIC_ALLOWLIST = [
        'site_*',
        'currency', 'currency_symbol',
        'timezone', 'customer_panel_enabled', 'maintenance_mode', 'maintenance_message',
        'wallet_enabled', 'upi_enabled', 'bank_enabled', 'cod_enabled',
        'cod_max_order_amount', 'unpaid_order_expiry_hours',
        'wallet_min_addition', 'wallet_max_addition', 'wallet_withdrawal_enabled', 'wallet_min_withdrawal',
        'partial_advance_enabled', 'partial_advance_type', 'partial_advance_value', 'partial_advance_min_amount',
        'partial_advance_min_order_value', 'partial_advance_balance_modes', 'partial_advance_required_for_cod',
        'partial_advance_policy_text',
        'otp_mode', 'otp_expiry_minutes', 'otp_resend_cooldown_seconds', 'otp_max_per_phone_per_hour',
        'otp_max_verify_attempts',
        'firebase_web_api_key', 'firebase_auth_domain', 'firebase_project_id', 'firebase_app_id',
        'gst_enabled', 'shipping_gst_mode', 'allow_interstate_without_gstin',
        'seller_legal_name', 'seller_gstin', 'seller_state', 'seller_state_code', 'seller_address',
        'grievance_officer_name', 'grievance_officer_email', 'grievance_officer_phone',
    ];

    /** Keys that must never leave the server, whatever their type. */
    public const SECRET_KEYS = [
        'app_secret_key', 'dummy_otp', 'sms_webhook_token', 'smtp_password', 'smtp_username',
        'sms_webhook_url', 'bank_account_number', 'upi_id', 'upi_number', 'admin_notification_email',
    ];

    public static function isPublicKey(string $key): bool
    {
        if (in_array($key, self::SECRET_KEYS, true)) {
            return false;
        }
        foreach (self::PUBLIC_ALLOWLIST as $pattern) {
            if (str_ends_with($pattern, '*')) {
                if (str_starts_with($key, substr($pattern, 0, -1))) {
                    return true;
                }
            } elseif ($pattern === $key) {
                return true;
            }
        }
        return false;
    }

    private static function autoload(): void
    {
        if (self::$autoloaded) {
            return;
        }
        self::$autoloaded = true;
        foreach (Database::fetchAll('SELECT setting_key, setting_value, setting_type FROM settings WHERE autoload = 1') as $r) {
            self::$cache[$r['setting_key']] = ['value' => $r['setting_value'], 'type' => $r['setting_type']];
        }
    }

    private static function row(string $key): ?array
    {
        if (array_key_exists($key, self::$overrides)) {
            return ['value' => self::$overrides[$key], 'type' => 'text'];
        }
        self::autoload();
        if (!array_key_exists($key, self::$cache)) {
            $r = Database::fetch('SELECT setting_value, setting_type FROM settings WHERE setting_key = ?', [$key]);
            self::$cache[$key] = $r ? ['value' => $r['setting_value'], 'type' => $r['setting_type']] : ['value' => null, 'type' => 'missing'];
        }
        return self::$cache[$key]['type'] === 'missing' ? null : self::$cache[$key];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $r = self::row($key);
        return $r === null || $r['value'] === null ? $default : $r['value'];
    }

    public static function str(string $key, string $default = ''): string
    {
        return (string) self::get($key, $default);
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $v = self::get($key);
        if ($v === null) {
            return $default;
        }
        return in_array(strtolower(trim((string) $v)), ['1', 'true', 'yes', 'on'], true);
    }

    public static function int(string $key, int $default = 0): int
    {
        $v = self::get($key);
        if ($v === null || !is_numeric(trim((string) $v))) {
            return $default;
        }
        return (int) floor((float) $v);
    }

    /** Setting stored as rupees ("500", "50000.50") -> paise. */
    public static function paise(string $key, int $defaultPaise = 0): int
    {
        $v = trim((string) self::get($key, ''));
        if ($v === '') {
            return $defaultPaise;
        }
        try {
            return max(0, Money::toPaise($v));
        } catch (\InvalidArgumentException) {
            return $defaultPaise;
        }
    }

    public static function type(string $key): ?string
    {
        return self::row($key)['type'] ?? null;
    }

    /** Write a setting (caller audits). Inserts when missing. */
    public static function set(string $key, ?string $value, ?string $type = null): void
    {
        $existing = Database::fetch('SELECT setting_type FROM settings WHERE setting_key = ?', [$key]);
        if ($existing) {
            Database::execute('UPDATE settings SET setting_value = ? WHERE setting_key = ?', [$value, $key]);
            $type = $existing['setting_type'];
        } else {
            $type ??= 'text';
            Database::execute(
                'INSERT INTO settings (setting_key, setting_value, setting_type, autoload) VALUES (?, ?, ?, 0)',
                [$key, $value, $type]
            );
        }
        self::$cache[$key] = ['value' => $value, 'type' => $type];
    }

    /** All rows (admin). */
    public static function allRows(): array
    {
        $rows = [];
        foreach (Database::fetchAll('SELECT setting_key, setting_value, setting_type, autoload FROM settings ORDER BY setting_key') as $r) {
            $rows[$r['setting_key']] = $r;
        }
        return $rows;
    }

    /** Public settings for the storefront/JS. Never includes secrets or password-type settings. */
    public static function publicSettings(): array
    {
        $out = [];
        foreach (Database::fetchAll('SELECT setting_key, setting_value, setting_type FROM settings') as $r) {
            if ($r['setting_type'] === 'password' || !self::isPublicKey($r['setting_key'])) {
                continue;
            }
            $out[$r['setting_key']] = match ($r['setting_type']) {
                'boolean' => in_array((string) $r['setting_value'], ['1', 'true'], true),
                default => $r['setting_value'],
            };
        }
        return $out;
    }

    public static function flush(): void
    {
        self::$cache = [];
        self::$autoloaded = false;
    }

    /** Test helper: force values without touching the DB (null clears overrides). */
    public static function override(?array $values): void
    {
        if ($values === null) {
            self::$overrides = [];
            return;
        }
        foreach ($values as $k => $v) {
            self::$overrides[$k] = $v === null ? null : (is_bool($v) ? ($v ? '1' : '0') : (string) $v);
        }
    }
}
