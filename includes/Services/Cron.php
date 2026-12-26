<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\Logger;

/** bin/cron.php every 15 minutes (lock file): auto-expiry, balance reminders, email outbox. */
final class Cron
{
    public static function lockFile(): string
    {
        return MF_ROOT . '/storage/cache/cron.lock';
    }

    /**
     * Run all jobs unless another run holds the lock. Returns null when skipped.
     */
    public static function run(): ?array
    {
        $fh = @fopen(self::lockFile(), 'c');
        if ($fh === false) {
            throw new \RuntimeException('Cannot open the cron lock file.');
        }
        if (!flock($fh, LOCK_EX | LOCK_NB)) {
            fclose($fh);
            return null;
        }
        try {
            $out = [];
            foreach ([
                'expired_orders' => static fn() => Order::expireUnpaid(),
                'balance_reminders' => static fn() => Order::balanceReminders(),
                'emails' => static fn() => Email::sendQueued(100),
            ] as $job => $fn) {
                try {
                    $out[$job] = $fn();
                } catch (\Throwable $e) {
                    Logger::error('cron job failed', ['job' => $job, 'error' => $e->getMessage()]);
                    $out[$job] = 'error: ' . $e->getMessage();
                }
            }
            return $out;
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }
}
