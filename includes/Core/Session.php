<?php
declare(strict_types=1);

namespace ManasFresh\Core;

/**
 * Native PHP sessions with separate cookies per area:
 *   MFSESS (customer), MFADMIN (admin), MFINSTALL (installer).
 * HttpOnly, SameSite=Lax, Secure on HTTPS, scoped to the base path, strict mode.
 */
final class Session
{
    public const CUSTOMER = 'MFSESS';
    public const ADMIN = 'MFADMIN';
    public const INSTALL = 'MFINSTALL';

    private static ?string $active = null;

    private static function configure(string $name): void
    {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cookie_httponly', '1');
        if (PHP_VERSION_ID < 80400) {
            ini_set('session.sid_length', '48');
            ini_set('session.sid_bits_per_character', '6');
        }
        ini_set('session.gc_maxlifetime', '86400');
        session_name($name);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => Url::basePath(),
            'secure' => Request::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public static function start(string $name = self::CUSTOMER): void
    {
        if (PHP_SAPI === 'cli' && !defined('MF_TESTING_HTTP')) {
            if (!isset($_SESSION) || !is_array($_SESSION)) {
                $_SESSION = [];
            }
            self::$active = $name;
            return;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            if (self::$active === $name) {
                return;
            }
            session_write_close();
        }
        self::configure($name);
        $cookie = $_COOKIE[$name] ?? null;
        session_id(is_string($cookie) && preg_match('/^[a-zA-Z0-9,-]{22,128}$/', $cookie) ? $cookie : '');
        session_start();
        self::$active = $name;
    }

    /**
     * Read another area's session without keeping it open (e.g. "is an admin signed in?" on the
     * storefront during maintenance). Must be called before start().
     */
    public static function peek(string $name): array
    {
        if (PHP_SAPI === 'cli') {
            return [];
        }
        $cookie = $_COOKIE[$name] ?? null;
        if (!is_string($cookie) || !preg_match('/^[a-zA-Z0-9,-]{22,128}$/', $cookie)) {
            return [];
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
            self::$active = null;
        }
        self::configure($name);
        session_id($cookie);
        $ok = @session_start(['read_and_close' => true]);
        $data = $ok && is_array($_SESSION ?? null) ? $_SESSION : [];
        $_SESSION = [];
        return $data;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function remove(string $key): void
    {
        unset($_SESSION[$key]);
    }

    /** New session id (login / privilege change). Keeps data. */
    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $name = session_name();
            session_destroy();
            if (!headers_sent()) {
                setcookie((string) $name, '', [
                    'expires' => time() - 3600,
                    'path' => Url::basePath(),
                    'secure' => Request::isHttps(),
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
        }
        self::$active = null;
    }

    /** Destroy and start a clean session of the same area (logout keeps a CSRF token usable). */
    public static function restart(): void
    {
        $name = self::$active ?? self::CUSTOMER;
        self::destroy();
        if (PHP_SAPI === 'cli' && !defined('MF_TESTING_HTTP')) {
            $_SESSION = [];
            self::$active = $name;
            return;
        }
        self::configure($name);
        session_id('');
        session_start();
        session_regenerate_id(true);
        self::$active = $name;
    }

    public static function flash(string $type, string $message): void
    {
        $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
    }

    /** @return list<array{type:string,message:string}> */
    public static function takeFlash(): array
    {
        $f = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return is_array($f) ? $f : [];
    }
}
