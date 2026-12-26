<?php
declare(strict_types=1);

namespace ManasFresh\Core;

/** India mobile numbers only, stored as +91 followed by 10 digits (first digit 6-9). */
final class Phone
{
    public static function normalize(mixed $input): ?string
    {
        if (!is_string($input) && !is_int($input)) {
            return null;
        }
        $s = trim((string) $input);
        if ($s === '' || strlen($s) > 32) {
            return null;
        }
        // Allow spaces, dashes, dots and brackets as separators only.
        if (!preg_match('/^\+?[0-9\s\-().]+$/', $s)) {
            return null;
        }
        $plus = str_starts_with($s, '+');
        $digits = preg_replace('/\D+/', '', $s);
        if ($plus) {
            if (!str_starts_with($digits, '91') || strlen($digits) !== 12) {
                return null;
            }
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        } elseif (strlen($digits) === 13 && str_starts_with($digits, '091')) {
            $digits = substr($digits, 3);
        }
        if (!preg_match('/^[6-9]\d{9}$/', $digits)) {
            return null;
        }
        return '+91' . $digits;
    }

    public static function isValid(mixed $input): bool
    {
        return self::normalize($input) !== null;
    }

    /** +919876543210 -> +91 98•••••210 */
    public static function mask(?string $phone): string
    {
        if ($phone === null || strlen($phone) !== 13) {
            return '';
        }
        return '+91 ' . substr($phone, 3, 2) . '•••••' . substr($phone, -3);
    }

    /** +919876543210 -> 98765 43210 */
    public static function display(?string $phone): string
    {
        if ($phone === null || strlen($phone) !== 13) {
            return (string) $phone;
        }
        return '+91 ' . substr($phone, 3, 5) . ' ' . substr($phone, 8);
    }
}
