<?php
declare(strict_types=1);

namespace ManasFresh\Core;

/**
 * Money is always integer paise in PHP. DECIMAL(12,2) in MySQL. Decimal strings ("1120.00") in JSON.
 */
final class Money
{
    /** "1120.00" | "1120" | "1120.5" | int rupees -> paise. Rejects floats, signs and garbage. */
    public static function toPaise(string|int|null $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        if (is_int($value)) {
            return $value * 100;
        }
        $value = trim($value);
        if (!preg_match('/^(-?)(\d{1,12})(?:\.(\d{1,2}))?$/', $value, $m)) {
            throw new \InvalidArgumentException('Invalid money value.');
        }
        $paise = (int) $m[2] * 100 + (int) str_pad($m[3] ?? '0', 2, '0');
        return $m[1] === '-' ? -$paise : $paise;
    }

    /** Validate customer/admin input in rupees ("499", "499.5", "499.50"). Returns paise or null. */
    public static function parseInput(mixed $value, bool $allowZero = false): ?int
    {
        if (is_int($value)) {
            $value = (string) $value;
        }
        if (!is_string($value)) {
            return null;
        }
        $value = trim(str_replace([',', '₹', ' '], '', $value));
        if (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $value)) {
            return null;
        }
        $p = self::toPaise($value);
        if ($p === 0 && !$allowZero) {
            return null;
        }
        return $p;
    }

    /** paise -> "1120.00" */
    public static function toDecimal(int $paise): string
    {
        $neg = $paise < 0;
        $paise = abs($paise);
        return ($neg ? '-' : '') . intdiv($paise, 100) . '.' . str_pad((string) ($paise % 100), 2, '0', STR_PAD_LEFT);
    }

    /** paise -> "₹1,12,000.00" (Indian digit grouping). */
    public static function format(int $paise, bool $symbol = true): string
    {
        $neg = $paise < 0;
        $paise = abs($paise);
        $rupees = (string) intdiv($paise, 100);
        $last3 = substr($rupees, -3);
        $rest = substr($rupees, 0, -3);
        if ($rest !== '' && $rest !== false) {
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $rupees = $rest . ',' . $last3;
        }
        $out = $rupees . '.' . str_pad((string) ($paise % 100), 2, '0', STR_PAD_LEFT);
        return ($neg ? '-' : '') . ($symbol ? '₹' : '') . $out;
    }

    /** 112000 -> "Rupees One Thousand One Hundred Twenty Only" (Indian numbering). */
    public static function inWords(int $paise): string
    {
        $rupees = intdiv(abs($paise), 100);
        $p = abs($paise) % 100;
        $out = 'Rupees ' . ($rupees === 0 ? 'Zero' : self::words($rupees));
        if ($p > 0) {
            $out .= ' and ' . self::words($p) . ' Paise';
        }
        return $out . ' Only';
    }

    private static function words(int $n): string
    {
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        $two = static fn(int $x): string => $x < 20 ? $ones[$x] : trim($tens[intdiv($x, 10)] . ' ' . $ones[$x % 10]);
        $parts = [];
        foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand'], [100, 'Hundred']] as [$div, $label]) {
            if ($n >= $div) {
                $q = intdiv($n, $div);
                $parts[] = ($div === 10000000 ? self::words($q) : $two($q)) . ' ' . $label;
                $n %= $div;
            }
        }
        if ($n > 0) {
            $parts[] = $two($n);
        }
        return implode(' ', $parts);
    }

    /** Round a rational paise value num/den half up (non-negative inputs). */
    public static function divHalfUp(int $num, int $den): int
    {
        if ($den <= 0) {
            throw new \InvalidArgumentException('Denominator must be positive.');
        }
        if ($num < 0) {
            return -self::divHalfUp(-$num, $den);
        }
        return intdiv($num * 2 + $den, 2 * $den);
    }

    public static function ceilDiv(int $num, int $den): int
    {
        if ($num <= 0) {
            return intdiv($num, $den);
        }
        return intdiv($num + $den - 1, $den);
    }

    /** Round paise up to the next whole rupee. */
    public static function ceilToRupee(int $paise): int
    {
        return self::ceilDiv($paise, 100) * 100;
    }
}
