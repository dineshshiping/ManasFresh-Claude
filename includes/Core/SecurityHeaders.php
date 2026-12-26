<?php
declare(strict_types=1);

namespace ManasFresh\Core;

/** CSP and the other security headers. Firebase hosts are added only in firebase OTP mode. */
final class SecurityHeaders
{
    public static function csp(bool $firebase = false, ?string $firebaseAuthDomain = null): string
    {
        $script = ["'self'"];
        $connect = ["'self'"];
        $frame = ["'none'"];
        if ($firebase) {
            $script = array_merge($script, ['https://www.gstatic.com', 'https://www.google.com', 'https://apis.google.com']);
            $connect = array_merge($connect, ['https://identitytoolkit.googleapis.com', 'https://securetoken.googleapis.com', 'https://www.googleapis.com']);
            $frame = ['https://www.google.com'];
            if ($firebaseAuthDomain && preg_match('/^[a-z0-9.-]+$/i', $firebaseAuthDomain)) {
                $frame[] = 'https://' . $firebaseAuthDomain;
            }
        }
        return implode('; ', [
            "default-src 'self'",
            'script-src ' . implode(' ', $script),
            'connect-src ' . implode(' ', $connect),
            'frame-src ' . implode(' ', $frame),
            // Bootstrap's own form controls use data: SVG icons in CSS.
            "img-src 'self' data:",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }

    public static function send(bool $firebase = false): void
    {
        if (headers_sent()) {
            return;
        }
        $authDomain = null;
        if ($firebase) {
            try {
                $authDomain = Settings::str('firebase_auth_domain');
            } catch (\Throwable) {
            }
        }
        header('Content-Security-Policy: ' . self::csp($firebase, $authDomain));
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        if (Request::isHttps()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }
}
