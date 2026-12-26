<?php
declare(strict_types=1);

namespace ManasFresh\Core;

/**
 * Session-based identity for customers (MFSESS) and admins (MFADMIN).
 * Every request re-checks the user's status and session_version in the database.
 */
final class Auth
{
    public const ADMIN_IDLE_SECONDS = 7200;

    private static ?array $customer = null;
    private static bool $customerResolved = false;
    private static ?array $admin = null;
    private static bool $adminResolved = false;

    // ---- customers -------------------------------------------------------------------------------

    public static function customer(): ?array
    {
        if (self::$customerResolved) {
            return self::$customer;
        }
        self::$customerResolved = true;
        $id = Session::get('uid');
        $ver = Session::get('uver');
        if (!is_int($id) || !is_int($ver)) {
            return self::$customer = null;
        }
        $u = Database::fetch('SELECT * FROM users WHERE id = ?', [$id]);
        if (!$u || (int) $u['is_admin'] === 1 || $u['status'] !== 'active' || (int) $u['session_version'] !== $ver || $u['anonymized_at'] !== null) {
            Session::remove('uid');
            Session::remove('uver');
            return self::$customer = null;
        }
        return self::$customer = $u;
    }

    public static function requireCustomer(): array
    {
        $u = self::customer();
        if ($u === null) {
            throw ApiException::unauthenticated();
        }
        return $u;
    }

    /** Sign a customer in: new session id, bind to the current session_version. */
    public static function loginCustomer(array $user): void
    {
        Session::regenerate();
        Session::set('uid', (int) $user['id']);
        Session::set('uver', (int) $user['session_version']);
        Session::set('login_at', time());
        Csrf::rotate();
        Database::execute('UPDATE users SET last_login_at = ?, last_login_ip = ? WHERE id = ?', [Time::nowDb(), Request::clientIp(), (int) $user['id']]);
        self::$customer = null;
        self::$customerResolved = false;
    }

    public static function logoutCustomer(): void
    {
        Session::restart();
        self::$customer = null;
        self::$customerResolved = true;
    }

    public static function forgetCustomer(): void
    {
        self::$customer = null;
        self::$customerResolved = false;
    }

    // ---- admins ----------------------------------------------------------------------------------

    public static function admin(): ?array
    {
        if (self::$adminResolved) {
            return self::$admin;
        }
        self::$adminResolved = true;
        $id = Session::get('aid');
        $ver = Session::get('aver');
        $last = Session::get('alast');
        if (!is_int($id) || !is_int($ver) || !is_int($last)) {
            return self::$admin = null;
        }
        if (time() - $last > self::ADMIN_IDLE_SECONDS) {
            Session::remove('aid');
            Session::flash('warning', 'You were signed out after 2 hours of inactivity.');
            return self::$admin = null;
        }
        $u = Database::fetch('SELECT * FROM users WHERE id = ?', [$id]);
        if (!$u || (int) $u['is_admin'] !== 1 || $u['status'] !== 'active' || (int) $u['session_version'] !== $ver) {
            Session::remove('aid');
            return self::$admin = null;
        }
        Session::set('alast', time());
        return self::$admin = $u;
    }

    public static function loginAdmin(array $user): void
    {
        Session::regenerate();
        Session::set('aid', (int) $user['id']);
        Session::set('aver', (int) $user['session_version']);
        Session::set('alast', time());
        Csrf::rotate();
        Database::execute('UPDATE users SET last_login_at = ?, last_login_ip = ? WHERE id = ?', [Time::nowDb(), Request::clientIp(), (int) $user['id']]);
        self::$admin = null;
        self::$adminResolved = false;
    }

    public static function logoutAdmin(): void
    {
        Session::restart();
        self::$admin = null;
        self::$adminResolved = true;
    }

    /** Is an admin signed in (checked from the MFADMIN cookie without opening that session)? */
    public static function adminSignedInElsewhere(): bool
    {
        $data = Session::peek(Session::ADMIN);
        $id = $data['aid'] ?? null;
        $ver = $data['aver'] ?? null;
        $last = $data['alast'] ?? null;
        if (!is_int($id) || !is_int($ver) || !is_int($last) || time() - $last > self::ADMIN_IDLE_SECONDS) {
            return false;
        }
        $u = Database::fetch('SELECT is_admin, status, session_version FROM users WHERE id = ?', [$id]);
        return $u && (int) $u['is_admin'] === 1 && $u['status'] === 'active' && (int) $u['session_version'] === $ver;
    }

    /** Test helper. */
    public static function reset(): void
    {
        self::$customer = null;
        self::$customerResolved = false;
        self::$admin = null;
        self::$adminResolved = false;
    }
}
