<?php
declare(strict_types=1);

namespace ManasFresh\Core;

/**
 * File-based fixed-window rate limiter in storage/cache/ratelimit/.
 * Key = SHA-256(trusted client IP + endpoint [+ extra]). Uses flock for concurrency.
 */
final class RateLimiter
{
    public static function dir(): string
    {
        return MF_ROOT . '/storage/cache/ratelimit';
    }

    /**
     * Count one hit. Throws 429 RATE_LIMITED when more than $max hits happen in $window seconds.
     */
    public static function hit(string $endpoint, int $max, int $window, ?string $extra = null): void
    {
        $remaining = self::consume($endpoint, $max, $window, $extra);
        if ($remaining < 0) {
            throw ApiException::rateLimited($window);
        }
    }

    /** Returns remaining hits after this one (negative = over the limit). */
    public static function consume(string $endpoint, int $max, int $window, ?string $extra = null): int
    {
        $key = hash('sha256', Request::clientIp() . '|' . $endpoint . ($extra !== null ? '|' . $extra : ''));
        return self::consumeKey($key, $max, $window);
    }

    public static function consumeKey(string $key, int $max, int $window): int
    {
        $dir = self::dir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $file = $dir . '/' . $key . '.json';
        $fh = @fopen($file, 'c+');
        if ($fh === false) {
            Logger::warning('rate limiter unavailable');
            return $max; // fail open on a broken cache dir rather than blocking all users
        }
        try {
            flock($fh, LOCK_EX);
            $raw = stream_get_contents($fh);
            $state = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
            $now = time();
            if (!is_array($state) || !isset($state['start'], $state['count']) || $now - (int) $state['start'] >= $window) {
                $state = ['start' => $now, 'count' => 0];
            }
            $state['count'] = (int) $state['count'] + 1;
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, (string) json_encode($state));
            fflush($fh);
            return $max - (int) $state['count'];
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    /** Peek: how many hits are recorded in the current window (no increment). */
    public static function count(string $key, int $window): int
    {
        $file = self::dir() . '/' . $key . '.json';
        if (!is_file($file)) {
            return 0;
        }
        $state = json_decode((string) @file_get_contents($file), true);
        if (!is_array($state) || time() - (int) ($state['start'] ?? 0) >= $window) {
            return 0;
        }
        return (int) ($state['count'] ?? 0);
    }

    /** Delete files older than $maxAgeSeconds (cleanup cron). */
    public static function purge(int $maxAgeSeconds = 7200): int
    {
        $n = 0;
        foreach (glob(self::dir() . '/*.json') ?: [] as $f) {
            if (filemtime($f) < time() - $maxAgeSeconds && @unlink($f)) {
                $n++;
            }
        }
        return $n;
    }
}
