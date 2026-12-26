<?php
declare(strict_types=1);

namespace ManasFresh\Core;

/**
 * Server-side validation helpers. Collect errors with the instance API, then call ->throwIfErrors().
 */
final class Validator
{
    /** Fields a client may never send (prices, totals, tax, status, discounts ...). */
    public const FORBIDDEN_FIELDS = [
        'price', 'prices', 'unit_price', 'sale_price', 'subtotal', 'total', 'totals', 'final_amount', 'amount_paid',
        'tax', 'tax_amount', 'taxable_amount', 'cgst', 'sgst', 'igst', 'cgst_amount', 'sgst_amount', 'igst_amount',
        'shipping', 'shipping_cost', 'shipping_charge', 'status', 'order_status', 'payment_status',
        'discount', 'discount_amount', 'coupon', 'coupon_code', 'advance_amount', 'balance_amount', 'is_admin',
        'wallet_balance', 'user_id',
    ];

    private array $errors = [];

    public function __construct(private readonly array $data = [])
    {
    }

    public function error(string $field, string $message): self
    {
        $this->errors[$field] ??= $message;
        return $this;
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }

    public function throwIfErrors(string $message = 'Please correct the highlighted fields.'): void
    {
        if ($this->errors !== []) {
            throw ApiException::validation($this->errors, $message);
        }
    }

    /** Reject unknown and forbidden fields (422 with each field name). */
    public static function assertAllowedKeys(array $data, array $allowed): void
    {
        $errors = [];
        foreach (array_keys($data) as $key) {
            $key = (string) $key;
            if (in_array($key, $allowed, true)) {
                continue;
            }
            $errors[$key] = in_array(strtolower($key), self::FORBIDDEN_FIELDS, true)
                ? 'This value is calculated by the server and cannot be sent.'
                : 'Unknown field.';
        }
        if ($errors !== []) {
            throw ApiException::validation($errors, 'The request contains fields that are not accepted.');
        }
    }

    /** Remove control characters (keeps \n and \t when $multiline), trim, collapse to max length check. */
    public static function cleanText(mixed $value, bool $multiline = false): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $s = (string) $value;
        if (!mb_check_encoding($s, 'UTF-8')) {
            $s = mb_convert_encoding($s, 'UTF-8', 'UTF-8');
        }
        $pattern = $multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u';
        $s = (string) preg_replace($pattern, '', $s);
        if ($multiline) {
            $s = str_replace("\r", '', $s);
        }
        return trim($s);
    }

    /** Required/optional text with max length. Returns cleaned string or null. */
    public function text(string $field, int $max, bool $required = false, bool $multiline = false, int $min = 0): ?string
    {
        $raw = $this->data[$field] ?? null;
        if ($raw !== null && !is_scalar($raw)) {
            $this->error($field, 'Invalid value.');
            return null;
        }
        $v = self::cleanText($raw, $multiline);
        if ($v === '') {
            if ($required) {
                $this->error($field, 'This field is required.');
            }
            return null;
        }
        if (mb_strlen($v) > $max) {
            $this->error($field, "Must be at most {$max} characters.");
        } elseif ($min > 0 && mb_strlen($v) < $min) {
            $this->error($field, "Must be at least {$min} characters.");
        }
        return $v;
    }

    public function phone(string $field, bool $required = true): ?string
    {
        $raw = $this->data[$field] ?? null;
        if ($raw === null || $raw === '') {
            if ($required) {
                $this->error($field, 'Mobile number is required.');
            }
            return null;
        }
        $p = Phone::normalize($raw);
        if ($p === null) {
            $this->error($field, 'Enter a valid 10-digit Indian mobile number.');
        }
        return $p;
    }

    public function email(string $field, bool $required = false): ?string
    {
        $v = $this->text($field, 190, $required);
        if ($v === null) {
            return null;
        }
        $v = strtolower($v);
        if (!filter_var($v, FILTER_VALIDATE_EMAIL)) {
            $this->error($field, 'Enter a valid email address.');
            return null;
        }
        return $v;
    }

    public function int(string $field, int $min, int $max, bool $required = true): ?int
    {
        $raw = $this->data[$field] ?? null;
        if ($raw === null || $raw === '') {
            if ($required) {
                $this->error($field, 'This field is required.');
            }
            return null;
        }
        if (is_int($raw)) {
            $v = $raw;
        } elseif (is_string($raw) && preg_match('/^-?\d{1,10}$/', trim($raw))) {
            $v = (int) trim($raw);
        } else {
            $this->error($field, 'Must be a whole number.');
            return null;
        }
        if ($v < $min || $v > $max) {
            $this->error($field, "Must be between {$min} and {$max}.");
            return null;
        }
        return $v;
    }

    public function enum(string $field, array $allowed, bool $required = true): ?string
    {
        $raw = $this->data[$field] ?? null;
        if ($raw === null || $raw === '') {
            if ($required) {
                $this->error($field, 'This field is required.');
            }
            return null;
        }
        if (!is_string($raw) || !in_array($raw, $allowed, true)) {
            $this->error($field, 'Must be one of: ' . implode(', ', $allowed) . '.');
            return null;
        }
        return $raw;
    }

    public function bool(string $field, bool $default = false): bool
    {
        $raw = $this->data[$field] ?? null;
        if ($raw === null) {
            return $default;
        }
        if (is_bool($raw)) {
            return $raw;
        }
        if (in_array($raw, [1, '1', 'true', 'on', 'yes'], true)) {
            return true;
        }
        if (in_array($raw, [0, '0', 'false', 'off', 'no', ''], true)) {
            return false;
        }
        $this->error($field, 'Must be true or false.');
        return $default;
    }

    /** Rupee amount -> paise. */
    public function money(string $field, bool $required = true, bool $allowZero = false): ?int
    {
        $raw = $this->data[$field] ?? null;
        if ($raw === null || $raw === '') {
            if ($required) {
                $this->error($field, 'Amount is required.');
            }
            return null;
        }
        $p = Money::parseInput($raw, $allowZero);
        if ($p === null) {
            $this->error($field, 'Enter a valid amount in rupees (up to 2 decimals).');
        }
        return $p;
    }

    // ---- static format checks -------------------------------------------------------------------

    public static function isPincode(mixed $v): bool
    {
        return is_string($v) && preg_match('/^[1-9]\d{5}$/', $v) === 1;
    }

    public static function isIfsc(mixed $v): bool
    {
        return is_string($v) && preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $v) === 1;
    }

    public static function isBankAccount(mixed $v): bool
    {
        return is_string($v) && preg_match('/^\d{9,18}$/', $v) === 1;
    }

    public static function isUpiId(mixed $v): bool
    {
        return is_string($v) && preg_match('/^[a-zA-Z0-9._-]{2,256}@[a-zA-Z]{2,64}$/', $v) === 1;
    }

    public static function isHsn(mixed $v): bool
    {
        return is_string($v) && preg_match('/^(\d{4}|\d{6}|\d{8})$/', $v) === 1;
    }

    public static function isSlug(mixed $v): bool
    {
        return is_string($v) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $v) === 1 && strlen($v) <= 190;
    }

    public static function isDummyOtp(mixed $v): bool
    {
        return is_string($v) && preg_match('/^\d{6}$/', $v) === 1;
    }

    public const GST_RATES = ['0', '0.25', '3', '5', '12', '18', '28', '40'];

    /** Accepts "5", "5.00", "0.25" ... and returns the canonical decimal ("5.00") or null. */
    public static function gstPercent(mixed $v): ?string
    {
        if (is_int($v)) {
            $v = (string) $v;
        }
        if (!is_string($v) || !preg_match('/^\d{1,2}(\.\d{1,2})?$/', trim($v))) {
            return null;
        }
        $bp = Money::toPaise(trim($v));
        foreach (self::GST_RATES as $r) {
            if (Money::toPaise($r) === $bp) {
                return Money::toDecimal($bp);
            }
        }
        return null;
    }

    /** GSTIN format + checksum. When $stateCode is given, the first 2 digits must match it. */
    public static function isGstin(mixed $v, ?string $stateCode = null): bool
    {
        if (!is_string($v) || !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $v)) {
            return false;
        }
        if (!IndianStates::isValidCode(substr($v, 0, 2)) && !in_array(substr($v, 0, 2), ['97', '99'], true)) {
            return false;
        }
        if ($stateCode !== null && substr($v, 0, 2) !== $stateCode) {
            return false;
        }
        return self::gstinCheckChar(substr($v, 0, 14)) === $v[14];
    }

    public static function gstinCheckChar(string $first14): string
    {
        $chars = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $sum = 0;
        for ($i = 0; $i < 14; $i++) {
            $val = strpos($chars, $first14[$i]);
            if ($val === false) {
                return '?';
            }
            $product = $val * (($i % 2) === 0 ? 1 : 2);
            $sum += intdiv($product, 36) + ($product % 36);
        }
        return $chars[(36 - ($sum % 36)) % 36];
    }
}
