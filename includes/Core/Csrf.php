<?php
declare(strict_types=1);

namespace ManasFresh\Core;

/** Per-session CSRF token: hidden field `_csrf` in forms, `X-CSRF-Token` header for the API. */
final class Csrf
{
    public static function token(): string
    {
        $t = Session::get('_csrf');
        if (!is_string($t) || strlen($t) !== 64) {
            $t = bin2hex(random_bytes(32));
            Session::set('_csrf', $t);
        }
        return $t;
    }

    public static function rotate(): string
    {
        Session::remove('_csrf');
        return self::token();
    }

    public static function check(?string $given): bool
    {
        $t = Session::get('_csrf');
        return is_string($t) && is_string($given) && $given !== '' && hash_equals($t, $given);
    }

    /** Throws 403 CSRF_INVALID unless the request carries the session token. */
    public static function verifyRequest(): void
    {
        $given = Request::header('X-CSRF-Token');
        if ($given === null) {
            $p = $_POST['_csrf'] ?? null;
            $given = is_string($p) ? $p : null;
        }
        if (!self::check($given)) {
            throw new ApiException(403, 'CSRF_INVALID', 'Your session has expired. Please reload the page and try again.');
        }
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . htmlspecialchars(self::token(), ENT_QUOTES) . '">';
    }
}
