<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Auth;
use ManasFresh\Core\Crypto;
use ManasFresh\Core\Database;
use ManasFresh\Core\RateLimiter;
use ManasFresh\Core\Time;

/**
 * Admin sign-in with email + password. 5 failed attempts in 15 minutes -> 429, counted from
 * admin_audit_logs (action admin.login_failed, resource_id = HMAC fingerprint of the email).
 */
final class AdminAuth
{
    public const MAX_FAILS = 5;
    public const WINDOW_SECONDS = 900;

    public static function fingerprint(string $email): string
    {
        return substr(Crypto::hmac(strtolower(trim($email)), 'admin-login'), 0, 64);
    }

    public static function validatePassword(string $password): ?string
    {
        if (strlen($password) < 12) {
            return 'Password must be at least 12 characters.';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            return 'Password must contain letters and digits.';
        }
        if (strlen($password) > 200) {
            return 'Password is too long.';
        }
        return null;
    }

    public static function recentFailures(string $fingerprint): int
    {
        return (int) Database::fetchValue(
            "SELECT COUNT(*) FROM admin_audit_logs WHERE action = 'admin.login_failed' AND resource_type = 'admin_login' AND resource_id = ? AND created_at > ?",
            [$fingerprint, Time::dbPlusSeconds(-self::WINDOW_SECONDS)]
        );
    }

    public static function attempt(string $email, string $password): array
    {
        $email = strtolower(trim($email));
        RateLimiter::hit('admin-login', 30, self::WINDOW_SECONDS);
        $fp = self::fingerprint($email);
        if (self::recentFailures($fp) >= self::MAX_FAILS) {
            throw ApiException::rateLimited(self::WINDOW_SECONDS, 'Too many failed sign-in attempts. Try again in 15 minutes.');
        }
        $u = $email !== '' ? Database::fetch('SELECT * FROM users WHERE email = ? AND is_admin = 1', [$email]) : null;
        $ok = $u && $u['password'] && password_verify($password, (string) $u['password']) && $u['status'] === 'active';
        if (!$ok) {
            if (!$u) {
                password_hash($password, PASSWORD_DEFAULT); // keep timing similar for unknown emails
            }
            Audit::log(null, 'admin.login_failed', 'admin_login', $fp, null, null);
            throw ApiException::unprocessable('INVALID_CREDENTIALS', 'Email or password is incorrect.');
        }
        if (password_needs_rehash((string) $u['password'], PASSWORD_DEFAULT)) {
            Database::execute('UPDATE users SET password = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), (int) $u['id']]);
        }
        Auth::loginAdmin($u);
        Audit::log($u, 'admin.login', 'user', (int) $u['id']);
        return $u;
    }

    /** Re-check the signed-in admin's password (maintenance actions). */
    public static function confirmPassword(array $admin, string $password): void
    {
        $hash = (string) Database::fetchValue('SELECT password FROM users WHERE id = ?', [(int) $admin['id']]);
        if ($hash === '' || !password_verify($password, $hash)) {
            Audit::log($admin, 'admin.password_confirm_failed', 'user', (int) $admin['id']);
            throw ApiException::unprocessable('INVALID_CREDENTIALS', 'Password is incorrect.');
        }
    }

    public static function setPassword(int $adminId, string $password, ?array $actor = null): void
    {
        $err = self::validatePassword($password);
        if ($err !== null) {
            throw ApiException::validation(['password' => $err]);
        }
        Database::execute('UPDATE users SET password = ?, session_version = session_version + 1 WHERE id = ? AND is_admin = 1', [password_hash($password, PASSWORD_DEFAULT), $adminId]);
        Audit::log($actor, 'admin.password_changed', 'user', $adminId);
    }
}
