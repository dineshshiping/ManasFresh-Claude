<?php
declare(strict_types=1);

namespace ManasFresh\Core;

/**
 * Private configuration (DB credentials, base URL, environment, trusted proxies).
 *
 * The file lives in the private directory and starts with a PHP exit header so that it never prints
 * even if the web server serves it. It is read with file_get_contents (never include), so OPcache
 * can never serve a stale copy.
 */
final class Config
{
    public const HEADER = '<?php /* ManasFresh private configuration (generated). Do not publish. */ exit; ?>';

    private static ?array $data = null;
    private static ?string $privateDir = null;

    /** Resolution order: MANASFRESH_PRIVATE_DIR env, ../manasfresh-private/, storage/private/. */
    public static function privateDir(): string
    {
        if (self::$privateDir !== null) {
            return self::$privateDir;
        }
        $env = getenv('MANASFRESH_PRIVATE_DIR');
        if (is_string($env) && $env !== '') {
            return self::$privateDir = rtrim($env, '/\\');
        }
        $outside = dirname(MF_ROOT) . '/manasfresh-private';
        if (is_dir($outside)) {
            return self::$privateDir = $outside;
        }
        return self::$privateDir = MF_ROOT . '/storage/private';
    }

    /** True when the private directory is inside the web root (fallback storage/private). */
    public static function privateDirIsInsideDocroot(): bool
    {
        $real = realpath(self::privateDir()) ?: self::privateDir();
        $root = realpath(MF_ROOT) ?: MF_ROOT;
        return str_starts_with($real . '/', rtrim($root, '/') . '/');
    }

    public static function setPrivateDir(?string $dir): void
    {
        self::$privateDir = $dir === null ? null : rtrim($dir, '/\\');
        self::$data = null;
    }

    public static function path(): string
    {
        return self::privateDir() . '/config.php';
    }

    public static function lockPath(): string
    {
        return self::privateDir() . '/install.lock';
    }

    public static function exists(): bool
    {
        return is_file(self::path());
    }

    public static function isInstalled(): bool
    {
        return is_file(self::lockPath()) && self::exists();
    }

    /** Parse a config file body: header line, then JSON. */
    public static function parse(string $raw): array
    {
        $pos = strpos($raw, '?>');
        $json = $pos === false ? $raw : substr($raw, $pos + 2);
        $data = json_decode(trim($json), true);
        if (!is_array($data)) {
            throw new \RuntimeException('The private configuration file is not valid JSON.');
        }
        return $data;
    }

    public static function load(bool $force = false): array
    {
        if (self::$data !== null && !$force) {
            return self::$data;
        }
        if (!self::exists()) {
            return self::$data = [];
        }
        $raw = file_get_contents(self::path());
        if ($raw === false) {
            throw new \RuntimeException('Cannot read the private configuration file.');
        }
        return self::$data = self::parse($raw);
    }

    /** Dot-notation getter, e.g. Config::get('db.host'). */
    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::load();
        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }
        return $value;
    }

    public static function environment(): string
    {
        $env = (string) self::get('environment', 'production');
        return in_array($env, ['production', 'staging', 'development', 'testing'], true) ? $env : 'production';
    }

    public static function isProduction(): bool
    {
        return self::environment() === 'production';
    }

    /** Tests and the installer can inject config without touching disk. */
    public static function override(?array $data): void
    {
        self::$data = $data;
    }

    /** Atomically write the config file with mode 0600. */
    public static function write(array $data): void
    {
        $dir = self::privateDir();
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create the private directory.');
        }
        $body = self::HEADER . "\n" . json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        $tmp = $dir . '/.config.' . bin2hex(random_bytes(6)) . '.tmp';
        $old = umask(0077);
        try {
            if (file_put_contents($tmp, $body, LOCK_EX) === false) {
                throw new \RuntimeException('Cannot write the configuration file.');
            }
            @chmod($tmp, 0600);
            if (!rename($tmp, self::path())) {
                @unlink($tmp);
                throw new \RuntimeException('Cannot move the configuration file into place.');
            }
        } finally {
            umask($old);
        }
        self::$data = $data;
    }
}
