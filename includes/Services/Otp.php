<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Config;
use ManasFresh\Core\Crypto;
use ManasFresh\Core\Database;
use ManasFresh\Core\Logger;
use ManasFresh\Core\Phone;
use ManasFresh\Core\RateLimiter;
use ManasFresh\Core\Request;
use ManasFresh\Core\Settings;
use ManasFresh\Core\Time;

/**
 * Server-side OTP (dummy, sms_webhook). The request-otp response is identical for every phone:
 * admin, blocked or inactive accounts get the same "sent" answer and a random challenge_id, but no SMS
 * and no DB row; verify then fails with the generic INVALID_OTP.
 */
final class Otp
{
    public const PURPOSES = ['login', 'change_phone', 'reauth'];
    public const REAUTH_GRANT_SECONDS = 600;

    public static function mode(): string
    {
        $m = Settings::str('otp_mode', 'disabled');
        if (!in_array($m, ['disabled', 'dummy', 'sms_webhook', 'firebase'], true)) {
            return 'disabled';
        }
        if ($m === 'dummy' && Config::isProduction()) {
            return 'disabled'; // dummy OTP never works in production
        }
        return $m;
    }

    public static function assertServerMode(): void
    {
        $m = self::mode();
        if ($m === 'disabled') {
            throw new ApiException(503, 'OTP_DISABLED', 'Sign-in is not available right now.');
        }
        if ($m === 'firebase') {
            throw ApiException::unprocessable('OTP_MODE_MISMATCH', 'Use the Firebase sign-in for this store.');
        }
    }

    public static function hashCode(string $code): string
    {
        return password_hash(Crypto::hmac($code, 'otp'), PASSWORD_DEFAULT);
    }

    public static function checkCode(string $code, string $hash): bool
    {
        return password_verify(Crypto::hmac($code, 'otp'), $hash);
    }

    /** Should this phone receive an SMS for this purpose? */
    private static function eligible(string $phone, string $purpose, ?array $user): bool
    {
        $owner = Database::fetch('SELECT id, is_admin, status, anonymized_at FROM users WHERE phone = ?', [$phone]);
        if ($owner && ((int) $owner['is_admin'] === 1 || $owner['status'] !== 'active')) {
            return false;
        }
        if ($purpose === 'reauth') {
            return $user !== null && $owner !== null && (int) $owner['id'] === (int) $user['id'];
        }
        return true;
    }

    /**
     * @return array{challenge_id:string,resend_after_seconds:int,expires_in_seconds:int,message:string}
     */
    public static function request(string $phoneInput, string $purpose, ?array $user): array
    {
        self::assertServerMode();
        if (!in_array($purpose, self::PURPOSES, true)) {
            throw ApiException::validation(['purpose' => 'Must be one of: login, change_phone, reauth.']);
        }
        $phone = Phone::normalize($phoneInput);
        if ($phone === null) {
            throw ApiException::validation(['phone' => 'Enter a valid 10-digit Indian mobile number.']);
        }
        if ($purpose !== 'login' && $user === null) {
            throw ApiException::unauthenticated();
        }
        if ($purpose === 'reauth' && $phone !== $user['phone']) {
            throw ApiException::validation(['phone' => 'The verification code is sent to your current mobile number.']);
        }
        if ($purpose === 'change_phone' && $phone === $user['phone']) {
            throw ApiException::unprocessable('SAME_PHONE', 'This is already your mobile number.', ['phone' => 'Enter a different number.']);
        }

        $cooldown = max(10, Settings::int('otp_resend_cooldown_seconds', 60));
        $perPhone = max(1, Settings::int('otp_max_per_phone_per_hour', 5));
        $perIp = max(1, Settings::int('otp_max_per_ip_per_hour', 20));
        $expiryMin = max(1, Settings::int('otp_expiry_minutes', 5));
        $ip = Request::clientIp();

        // Per-IP limit (same for every phone).
        $ipCount = (int) Database::fetchValue('SELECT COUNT(*) FROM otp_attempts WHERE ip_address = ? AND created_at > ?', [$ip, Time::dbPlusSeconds(-3600)]);
        $shadowIp = RateLimiter::count(hash('sha256', 'otp-shadow-ip|' . $ip), 3600);
        if ($ipCount + $shadowIp >= $perIp) {
            throw ApiException::rateLimited(3600, 'Too many OTP requests. Please try again later.');
        }

        $challenge = Crypto::randomHex(32);
        $response = [
            'challenge_id' => $challenge,
            'resend_after_seconds' => $cooldown,
            'expires_in_seconds' => $expiryMin * 60,
            'message' => 'OTP sent to ' . Phone::mask($phone) . '.',
        ];

        if (!self::eligible($phone, $purpose, $user)) {
            // Same limits, tracked in the file limiter, so the response timing/limits look identical.
            $key = hash('sha256', 'otp-shadow-phone|' . $phone);
            $last = RateLimiter::count(hash('sha256', 'otp-shadow-cool|' . $purpose . '|' . $phone), $cooldown);
            if ($last > 0) {
                throw ApiException::rateLimited($cooldown, 'Please wait before requesting another OTP.');
            }
            if (RateLimiter::count($key, 3600) >= $perPhone) {
                throw ApiException::rateLimited(3600, 'Too many OTP requests for this number. Please try again later.');
            }
            RateLimiter::consumeKey($key, $perPhone, 3600);
            RateLimiter::consumeKey(hash('sha256', 'otp-shadow-cool|' . $purpose . '|' . $phone), 1, $cooldown);
            RateLimiter::consumeKey(hash('sha256', 'otp-shadow-ip|' . $ip), $perIp, 3600);
            password_hash('timing-equaliser', PASSWORD_DEFAULT);
            return $response;
        }

        // Resend cooldown is per phone and purpose, so re-verifying right after signing in is not blocked.
        $last = Database::fetchValue('SELECT MAX(created_at) FROM otp_attempts WHERE phone = ? AND purpose = ?', [$phone, $purpose]);
        if ($last !== null && $last > Time::dbPlusSeconds(-$cooldown)) {
            throw ApiException::rateLimited($cooldown, 'Please wait before requesting another OTP.');
        }
        $phoneCount = (int) Database::fetchValue('SELECT COUNT(*) FROM otp_attempts WHERE phone = ? AND created_at > ?', [$phone, Time::dbPlusSeconds(-3600)]);
        if ($phoneCount >= $perPhone) {
            throw ApiException::rateLimited(3600, 'Too many OTP requests for this number. Please try again later.');
        }

        $mode = self::mode();
        if ($mode === 'dummy') {
            $code = Settings::str('dummy_otp');
            if (!preg_match('/^\d{6}$/', $code)) {
                throw new ApiException(503, 'OTP_DISABLED', 'Sign-in is not configured.');
            }
        } else {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        }
        $id = Database::insert(
            "INSERT INTO otp_attempts (user_id, challenge_id, phone, ip_address, otp_hash, purpose, send_status, expires_at, created_at) VALUES (?, ?, ?, ?, ?, ?, 'pending', ?, UTC_TIMESTAMP())",
            [$purpose === 'login' ? null : (int) $user['id'], $challenge, $phone, $ip, self::hashCode($code), $purpose, Time::dbPlusSeconds($expiryMin * 60)]
        );
        if ($mode === 'dummy') {
            Database::execute("UPDATE otp_attempts SET send_status = 'sent' WHERE id = ?", [$id]);
            return $response;
        }
        $ok = self::sendSms($phone, $code, $expiryMin);
        Database::execute('UPDATE otp_attempts SET send_status = ? WHERE id = ?', [$ok ? 'sent' : 'failed', $id]);
        if (!$ok) {
            throw new ApiException(502, 'SMS_FAILED', 'We could not send the OTP right now. Please try again in a minute.');
        }
        return $response;
    }

    /** POST {to, message, sender_id} with Bearer token, 10 s timeout. */
    public static function sendSms(string $phone, string $code, int $expiryMin): bool
    {
        $url = Settings::str('sms_webhook_url');
        if ($url === '' || !preg_match('#^https://#i', $url) && Config::isProduction()) {
            Logger::error('sms webhook not configured');
            return false;
        }
        $body = json_encode([
            'to' => $phone,
            'message' => $code . ' is your ' . Settings::str('site_name', 'ManasFresh') . ' OTP. It is valid for ' . $expiryMin . ' minutes. Do not share it with anyone.',
            'sender_id' => Settings::str('sms_sender_id'),
        ]);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . Settings::str('sms_webhook_token')],
        ]);
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_errno($ch);
        curl_close($ch);
        if ($err !== 0 || $status < 200 || $status >= 300) {
            Logger::warning('sms webhook failed', ['status' => $status, 'curl' => $err]);
            return false;
        }
        return true;
    }

    /**
     * Verify a server-side OTP in its own transaction (attempts are counted even on failure).
     * Returns the verified row; throws 422 INVALID_OTP on any mismatch.
     */
    public static function verify(string $challengeId, string $phoneInput, string $code, string $purpose, ?int $userId): array
    {
        self::assertServerMode();
        $phone = Phone::normalize($phoneInput);
        $invalid = ApiException::unprocessable('INVALID_OTP', 'The OTP is incorrect or has expired.', ['otp' => 'Incorrect or expired OTP.']);
        if ($phone === null || !preg_match('/^[a-f0-9]{64}$/', $challengeId) || !preg_match('/^\d{6}$/', $code)) {
            throw $invalid;
        }
        $max = max(1, Settings::int('otp_max_verify_attempts', 5));
        $result = Database::transaction(static function () use ($challengeId, $phone, $code, $purpose, $userId, $max): ?array {
            $row = Database::fetch('SELECT * FROM otp_attempts WHERE challenge_id = ? FOR UPDATE', [$challengeId]);
            if (!$row || $row['otp_hash'] === null || $row['purpose'] !== $purpose || $row['phone'] !== $phone
                || (int) $row['is_verified'] === 1 || $row['expires_at'] < Time::nowDb() || (int) $row['verify_attempts'] >= $max
                || ($purpose !== 'login' && (int) $row['user_id'] !== (int) $userId)) {
                return null;
            }
            Database::execute('UPDATE otp_attempts SET verify_attempts = verify_attempts + 1 WHERE id = ?', [(int) $row['id']]);
            if (!self::checkCode($code, (string) $row['otp_hash'])) {
                return null; // attempt is committed
            }
            $now = Time::nowDb();
            $expires = $purpose === 'reauth' ? Time::dbPlusSeconds(self::REAUTH_GRANT_SECONDS) : $row['expires_at'];
            Database::execute('UPDATE otp_attempts SET is_verified = 1, verified_at = ?, expires_at = ? WHERE id = ?', [$now, $expires, (int) $row['id']]);
            $row['is_verified'] = 1;
            $row['verified_at'] = $now;
            $row['expires_at'] = $expires;
            return $row;
        });
        if ($result === null) {
            throw $invalid;
        }
        return $result;
    }

    /** Record a Firebase-verified reauth grant (otp_hash NULL). */
    public static function firebaseReauthGrant(int $userId, string $phone): array
    {
        $challenge = Crypto::randomHex(32);
        $now = Time::nowDb();
        $expires = Time::dbPlusSeconds(self::REAUTH_GRANT_SECONDS);
        Database::execute(
            "INSERT INTO otp_attempts (user_id, challenge_id, phone, ip_address, otp_hash, purpose, send_status, is_verified, verified_at, expires_at, created_at)
             VALUES (?, ?, ?, ?, NULL, 'reauth', 'sent', 1, ?, ?, UTC_TIMESTAMP())",
            [$userId, $challenge, $phone, Request::clientIp(), $now, $expires]
        );
        return ['reauth_challenge_id' => $challenge, 'expires_at' => Time::iso($expires)];
    }

    /** Lock and check a reauth grant inside the caller's transaction. Does not consume it. */
    public static function lockReauthGrant(int $userId, string $grantId): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $grantId)) {
            throw ApiException::unprocessable('REAUTH_REQUIRED', 'Please verify your current mobile number again.');
        }
        $g = Database::fetch('SELECT * FROM otp_attempts WHERE challenge_id = ? FOR UPDATE', [$grantId]);
        if (!$g || $g['purpose'] !== 'reauth' || (int) $g['user_id'] !== $userId || (int) $g['is_verified'] !== 1
            || $g['consumed_at'] !== null || $g['expires_at'] < Time::nowDb()) {
            throw ApiException::unprocessable('REAUTH_REQUIRED', 'Please verify your current mobile number again.');
        }
        return $g;
    }

    public static function consume(int $rowId): void
    {
        Database::execute('UPDATE otp_attempts SET consumed_at = UTC_TIMESTAMP() WHERE id = ? AND consumed_at IS NULL', [$rowId]);
    }

    /** Single-use reauth grant: lock + consume in the caller's transaction. */
    public static function consumeReauthGrant(int $userId, string $grantId): void
    {
        $g = self::lockReauthGrant($userId, $grantId);
        self::consume((int) $g['id']);
    }
}
