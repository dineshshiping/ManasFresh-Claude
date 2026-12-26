<?php
declare(strict_types=1);

namespace ManasFresh\Core;

/** Request helpers: method, JSON body, headers, trusted client IP and HTTPS detection. */
final class Request
{
    private static ?array $json = null;
    private static ?string $rawBody = null;

    public static function method(): string
    {
        return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    }

    public static function isPost(): bool
    {
        return self::method() === 'POST';
    }

    public static function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        if (isset($_SERVER[$key])) {
            return (string) $_SERVER[$key];
        }
        if (strcasecmp($name, 'Content-Type') === 0 && isset($_SERVER['CONTENT_TYPE'])) {
            return (string) $_SERVER['CONTENT_TYPE'];
        }
        return null;
    }

    public static function contentType(): string
    {
        return strtolower(trim(explode(';', (string) self::header('Content-Type'))[0]));
    }

    public static function rawBody(): string
    {
        return self::$rawBody ??= (string) file_get_contents('php://input');
    }

    /** Test helper. */
    public static function setRawBody(?string $body): void
    {
        self::$rawBody = $body;
        self::$json = null;
    }

    /**
     * Decoded JSON object body. Throws 415 for a non-JSON content type and 400 for invalid JSON.
     */
    public static function json(): array
    {
        if (self::$json !== null) {
            return self::$json;
        }
        $raw = self::rawBody();
        if (trim($raw) === '') {
            return self::$json = [];
        }
        if (self::contentType() !== 'application/json') {
            throw new ApiException(415, 'UNSUPPORTED_MEDIA_TYPE', 'Send the request body as application/json.');
        }
        try {
            $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            throw new ApiException(400, 'INVALID_JSON', 'The request body is not valid JSON.');
        }
        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new ApiException(400, 'INVALID_JSON', 'The request body must be a JSON object.');
        }
        return self::$json = $data;
    }

    public static function remoteAddr(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    /** @return list<string> */
    public static function trustedProxies(): array
    {
        $p = Config::get('trusted_proxies', []);
        if (is_string($p)) {
            $p = array_filter(array_map('trim', explode(',', $p)));
        }
        return is_array($p) ? array_values(array_filter($p, 'is_string')) : [];
    }

    /**
     * REMOTE_ADDR, unless it is a trusted proxy: then X-Forwarded-For is read right-to-left and the
     * first untrusted address is returned.
     */
    public static function clientIp(): string
    {
        $remote = self::remoteAddr();
        $proxies = self::trustedProxies();
        if ($proxies === [] || !self::ipInAny($remote, $proxies)) {
            return $remote;
        }
        $xff = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        if ($xff === '') {
            return $remote;
        }
        $hops = array_reverse(array_map('trim', explode(',', $xff)));
        foreach ($hops as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                return $remote;
            }
            if (!self::ipInAny($ip, $proxies)) {
                return $ip;
            }
        }
        return $remote;
    }

    public static function ipInAny(string $ip, array $cidrs): bool
    {
        foreach ($cidrs as $cidr) {
            if (self::ipInCidr($ip, $cidr)) {
                return true;
            }
        }
        return false;
    }

    public static function ipInCidr(string $ip, string $cidr): bool
    {
        $cidr = trim($cidr);
        if (!str_contains($cidr, '/')) {
            $cidr .= str_contains($cidr, ':') ? '/128' : '/32';
        }
        [$net, $bits] = explode('/', $cidr, 2);
        $ipBin = @inet_pton($ip);
        $netBin = @inet_pton($net);
        if ($ipBin === false || $netBin === false || strlen($ipBin) !== strlen($netBin) || !ctype_digit($bits)) {
            return false;
        }
        $bits = (int) $bits;
        if ($bits > strlen($ipBin) * 8) {
            return false;
        }
        $bytes = intdiv($bits, 8);
        $rem = $bits % 8;
        if (strncmp($ipBin, $netBin, $bytes) !== 0) {
            return false;
        }
        if ($rem === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rem)) & 0xFF;
        return (ord($ipBin[$bytes]) & $mask) === (ord($netBin[$bytes]) & $mask);
    }

    public static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443') {
            return true;
        }
        $proxies = [];
        try {
            $proxies = self::trustedProxies();
        } catch (\Throwable) {
        }
        if ($proxies !== [] && self::ipInAny(self::remoteAddr(), $proxies)) {
            return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        }
        return false;
    }

    public static function userAgent(): string
    {
        return substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
    }

    public static function isBot(): bool
    {
        $ua = strtolower(self::userAgent());
        return $ua === '' || preg_match('/bot|crawl|spider|slurp|facebookexternalhit|preview|curl|wget|python|headless|lighthouse/', $ua) === 1;
    }

    /** GET parameter as string ('' when absent or not a string). */
    public static function get(string $key, string $default = ''): string
    {
        $v = $_GET[$key] ?? $default;
        return is_string($v) ? $v : $default;
    }

    public static function post(string $key, string $default = ''): string
    {
        $v = $_POST[$key] ?? $default;
        return is_string($v) ? $v : $default;
    }

    public static function postInt(string $key, int $default = 0): int
    {
        $v = $_POST[$key] ?? null;
        return is_string($v) && preg_match('/^\d{1,18}$/', $v) ? (int) $v : $default;
    }

    public static function getInt(string $key, int $default = 0): int
    {
        $v = $_GET[$key] ?? null;
        return is_string($v) && preg_match('/^\d{1,18}$/', $v) ? (int) $v : $default;
    }
}
