<?php
declare(strict_types=1);

namespace ManasFresh\Core;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Every DATETIME in the database is UTC. Display, document dates, financial year and order-number
 * dates use the store time zone (setting `timezone`, default Asia/Kolkata).
 */
final class Time
{
    private static ?DateTimeImmutable $frozen = null;
    private static ?string $storeTz = null;

    public static function utc(): DateTimeZone
    {
        return new DateTimeZone('UTC');
    }

    public static function storeTz(): DateTimeZone
    {
        $tz = self::$storeTz;
        if ($tz === null) {
            try {
                $tz = (string) Settings::get('timezone', 'Asia/Kolkata');
            } catch (\Throwable) {
                $tz = 'Asia/Kolkata';
            }
        }
        try {
            return new DateTimeZone($tz !== '' ? $tz : 'Asia/Kolkata');
        } catch (\Throwable) {
            return new DateTimeZone('Asia/Kolkata');
        }
    }

    public static function setStoreTimezone(?string $tz): void
    {
        self::$storeTz = $tz;
    }

    /** Freeze the clock (tests). */
    public static function freeze(?DateTimeImmutable $at): void
    {
        self::$frozen = $at?->setTimezone(self::utc());
    }

    public static function now(): DateTimeImmutable
    {
        return self::$frozen ?? new DateTimeImmutable('now', self::utc());
    }

    /** 'Y-m-d H:i:s' in UTC for DB writes. */
    public static function nowDb(): string
    {
        return self::now()->format('Y-m-d H:i:s');
    }

    public static function dbPlus(string $interval): string
    {
        return self::now()->add(new DateInterval($interval))->format('Y-m-d H:i:s');
    }

    public static function dbPlusSeconds(int $seconds): string
    {
        return self::now()->modify(($seconds >= 0 ? '+' : '') . $seconds . ' seconds')->format('Y-m-d H:i:s');
    }

    public static function fromDb(?string $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        return new DateTimeImmutable($value, self::utc());
    }

    /** DB UTC value -> API timestamp "YYYY-MM-DDTHH:MM:SSZ". */
    public static function iso(?string $dbValue): ?string
    {
        $d = self::fromDb($dbValue);
        return $d?->format('Y-m-d\TH:i:s\Z');
    }

    public static function toStore(DateTimeImmutable|string|null $value): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }
        $d = is_string($value) ? self::fromDb($value) : $value;
        return $d?->setTimezone(self::storeTz());
    }

    /** Human display in store time zone. */
    public static function display(?string $dbValue, string $format = 'd M Y, h:i A'): string
    {
        $d = self::toStore($dbValue);
        return $d ? $d->format($format) : '';
    }

    public static function displayDate(?string $dbValue): string
    {
        return self::display($dbValue, 'd M Y');
    }

    /** Financial year code (April-March) in store time zone, e.g. 2627 for Apr 2026 - Mar 2027. */
    public static function fiscalYear(?DateTimeImmutable $at = null): string
    {
        $d = ($at ?? self::now())->setTimezone(self::storeTz());
        $year = (int) $d->format('Y');
        $start = (int) $d->format('n') >= 4 ? $year : $year - 1;
        return substr((string) $start, -2) . substr((string) ($start + 1), -2);
    }

    /**
     * Start/end (UTC, DB format) of today / this week (Monday) / this month in the store time zone.
     *
     * @return array{0:string,1:string}
     */
    public static function storeRangeUtc(string $period, ?DateTimeImmutable $at = null): array
    {
        $local = ($at ?? self::now())->setTimezone(self::storeTz());
        $start = match ($period) {
            'today' => $local->setTime(0, 0),
            'week' => $local->modify('monday this week')->setTime(0, 0),
            'month' => $local->modify('first day of this month')->setTime(0, 0),
            default => throw new \InvalidArgumentException('Unknown period'),
        };
        $end = match ($period) {
            'today' => $start->modify('+1 day'),
            'week' => $start->modify('+7 days'),
            'month' => $start->modify('first day of next month'),
        };
        return [
            $start->setTimezone(self::utc())->format('Y-m-d H:i:s'),
            $end->setTimezone(self::utc())->format('Y-m-d H:i:s'),
        ];
    }

    /** Convert a store-local date (Y-m-d) to the UTC DB start of that day. */
    public static function storeDateToUtc(string $ymd, bool $endOfDay = false): ?string
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd)) {
            return null;
        }
        try {
            $d = new DateTimeImmutable($ymd . ' 00:00:00', self::storeTz());
        } catch (\Throwable) {
            return null;
        }
        if ($endOfDay) {
            $d = $d->modify('+1 day');
        }
        return $d->setTimezone(self::utc())->format('Y-m-d H:i:s');
    }
}
