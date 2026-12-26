<?php
declare(strict_types=1);

namespace ManasFresh\Core;

/**
 * JSON-lines application log in storage/logs/. Sensitive keys are always redacted: passwords, OTPs,
 * tokens, secrets, bank account numbers and payout details never reach the log.
 */
final class Logger
{
    private static ?string $requestId = null;

    private const SENSITIVE = [
        'password', 'pass', 'otp', 'code', 'token', 'secret', 'id_token', 'firebase_id_token', 'authorization',
        'cookie', 'bank_account_number', 'account_number', 'payout_details', 'upi_id', 'dummy_otp',
        'smtp_password', 'sms_webhook_token', 'app_secret_key', 'csrf', 'x-csrf-token', 'otp_hash',
    ];

    public static function requestId(): string
    {
        if (self::$requestId === null) {
            $b = random_bytes(16);
            $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
            $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
            $h = bin2hex($b);
            self::$requestId = sprintf('%s-%s-%s-%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 12, 4), substr($h, 16, 4), substr($h, 20));
        }
        return self::$requestId;
    }

    public static function redact(mixed $data, int $depth = 0): mixed
    {
        if ($depth > 8) {
            return '[depth]';
        }
        if (!is_array($data)) {
            return $data;
        }
        $out = [];
        foreach ($data as $k => $v) {
            $lk = strtolower((string) $k);
            $sensitive = in_array($lk, self::SENSITIVE, true)
                || str_contains($lk, 'password')
                || str_contains($lk, 'secret')
                || str_ends_with($lk, '_token')
                || str_contains($lk, 'account_number');
            $out[$k] = $sensitive ? '[redacted]' : self::redact($v, $depth + 1);
        }
        return $out;
    }

    public static function log(string $level, string $message, array $context = []): void
    {
        $dir = MF_ROOT . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $line = json_encode([
            'ts' => gmdate('Y-m-d\TH:i:s\Z'),
            'level' => $level,
            'request_id' => self::requestId(),
            'message' => $message,
            'context' => self::redact($context),
            'uri' => isset($_SERVER['REQUEST_URI']) ? strtok((string) $_SERVER['REQUEST_URI'], '?') : (PHP_SAPI === 'cli' ? 'cli' : null),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        @file_put_contents($dir . '/app-' . gmdate('Y-m-d') . '.log', $line . "\n", FILE_APPEND | LOCK_EX);
    }

    public static function info(string $m, array $c = []): void
    {
        self::log('info', $m, $c);
    }

    public static function warning(string $m, array $c = []): void
    {
        self::log('warning', $m, $c);
    }

    public static function error(string $m, array $c = []): void
    {
        self::log('error', $m, $c);
    }
}
