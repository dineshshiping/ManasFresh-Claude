<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\Database;
use ManasFresh\Core\Logger;
use ManasFresh\Core\Request;

/** admin_audit_logs writer. before/after JSON is redacted (no secrets, no payout details). */
final class Audit
{
    private const REDACT_KEYS = [
        'password', 'app_secret_key', 'dummy_otp', 'sms_webhook_token', 'smtp_password', 'payout_details',
        'bank_account_number', 'otp_hash', 'setting_value_secret',
    ];

    public static function redact(mixed $data): mixed
    {
        if (!is_array($data)) {
            return $data;
        }
        $out = [];
        foreach ($data as $k => $v) {
            $lk = strtolower((string) $k);
            if (in_array($lk, self::REDACT_KEYS, true) || str_contains($lk, 'password') || str_contains($lk, 'secret') || str_ends_with($lk, '_token')) {
                $out[$k] = $v === null || $v === '' ? $v : '[redacted]';
                continue;
            }
            $out[$k] = is_array($v) ? self::redact($v) : $v;
        }
        return Logger::redact($out);
    }

    public static function log(?array $admin, string $action, string $resourceType, string|int|null $resourceId = null, mixed $before = null, mixed $after = null): void
    {
        $enc = static fn($d) => $d === null ? null : json_encode(self::redact($d), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        Database::execute(
            'INSERT INTO admin_audit_logs (admin_id, admin_name, action, resource_type, resource_id, before_data, after_data, ip_address, request_id, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())',
            [
                $admin ? (int) $admin['id'] : null,
                $admin ? mb_substr((string) ($admin['name'] ?? ''), 0, 150) : null,
                mb_substr($action, 0, 100),
                mb_substr($resourceType, 0, 80),
                $resourceId === null ? null : (string) $resourceId,
                $enc($before),
                $enc($after),
                PHP_SAPI === 'cli' ? 'cli' : Request::clientIp(),
                Logger::requestId(),
            ]
        );
    }
}
