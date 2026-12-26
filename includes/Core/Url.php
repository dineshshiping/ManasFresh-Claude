<?php
declare(strict_types=1);

namespace ManasFresh\Core;

/** URL building from the configured canonical base URL. Base path is never hard-coded. */
final class Url
{
    private static ?string $base = null;

    /** Canonical base URL with trailing slash, e.g. https://example.com/shop/ */
    public static function base(): string
    {
        if (self::$base !== null) {
            return self::$base;
        }
        $b = (string) Config::get('base_url', '');
        if ($b === '') {
            $b = self::guessBase();
        }
        return self::$base = rtrim($b, '/') . '/';
    }

    public static function setBase(?string $base): void
    {
        self::$base = $base === null ? null : rtrim($base, '/') . '/';
    }

    /** Best guess during installation (before base_url exists). */
    public static function guessBase(): string
    {
        $https = Request::isHttps();
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        if (!preg_match('/^[a-z0-9.\-]+(:\d+)?$/i', $host)) {
            $host = 'localhost';
        }
        $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php');
        $docRel = str_replace('\\', '/', substr((string) realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')), strlen((string) realpath(MF_ROOT))));
        $path = $docRel !== '' && str_ends_with($script, $docRel) ? substr($script, 0, -strlen($docRel)) : dirname($script);
        return ($https ? 'https' : 'http') . '://' . $host . rtrim($path, '/') . '/';
    }

    /** Path part of the base URL, e.g. "/shop/". Used for cookie scope. */
    public static function basePath(): string
    {
        $p = (string) (parse_url(self::base(), PHP_URL_PATH) ?: '/');
        return rtrim($p, '/') . '/';
    }

    /** Root-relative URL: to('product.php', ['id' => 5]) -> /shop/product.php?id=5 */
    public static function to(string $path = '', array $query = []): string
    {
        $path = ltrim($path, '/');
        $q = array_filter($query, static fn($v) => $v !== null && $v !== '');
        return self::basePath() . $path . ($q ? '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986) : '');
    }

    public static function absolute(string $path = '', array $query = []): string
    {
        $q = array_filter($query, static fn($v) => $v !== null && $v !== '');
        return self::base() . ltrim($path, '/') . ($q ? '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986) : '');
    }

    public static function asset(string $path): string
    {
        $file = MF_ROOT . '/assets/' . ltrim($path, '/');
        $v = is_file($file) ? (string) filemtime($file) : '1';
        return self::to('assets/' . ltrim($path, '/'), ['v' => $v]);
    }

    public static function upload(string $type, ?string $file): string
    {
        if ($file === null || $file === '' || !preg_match('/^[a-z0-9_-]+\.(jpg|jpeg|png|webp)$/i', $file)) {
            return self::to('assets/img/placeholder.svg');
        }
        return self::to('uploads/images/' . $type . '/' . $file);
    }

    /**
     * Validate a post-login redirect target: same-site relative path under the base path only.
     * Returns a safe root-relative URL (default: home).
     */
    public static function safeNext(?string $next, string $default = ''): string
    {
        $fallback = self::to($default);
        if (!is_string($next) || $next === '' || strlen($next) > 500) {
            return $fallback;
        }
        if (preg_match('/[\x00-\x1F\x7F\\\\]/', $next) || str_starts_with($next, '//') || preg_match('#^[a-z][a-z0-9+.\-]*:#i', $next)) {
            return $fallback;
        }
        $parts = parse_url($next);
        if ($parts === false || isset($parts['host']) || isset($parts['scheme'])) {
            return $fallback;
        }
        $path = (string) ($parts['path'] ?? '');
        if (!str_starts_with($path, '/')) {
            $path = self::basePath() . $path;
        }
        if (!str_starts_with($path, self::basePath()) || str_contains($path, '/../') || str_ends_with($path, '/..')) {
            return $fallback;
        }
        return $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    public static function current(): string
    {
        return (string) ($_SERVER['REQUEST_URI'] ?? self::basePath());
    }
}
