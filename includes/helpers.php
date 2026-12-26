<?php
declare(strict_types=1);

/**
 * Small global helpers for templates. Everything else lives in namespaced classes.
 */

use ManasFresh\Core\Csrf;
use ManasFresh\Core\Money;
use ManasFresh\Core\Url;

if (!function_exists('e')) {
    /** HTML-escape for text and attribute context. */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}

if (!function_exists('url')) {
    function url(string $path = '', array $query = []): string
    {
        return Url::to($path, $query);
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        return Url::asset($path);
    }
}

if (!function_exists('money')) {
    /** Decimal string ("1120.00") or paise int -> "₹1,120.00". */
    function money(string|int|null $value): string
    {
        if ($value === null) {
            return '';
        }
        return Money::format(is_int($value) ? $value : Money::toPaise($value));
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return Csrf::field();
    }
}

if (!function_exists('json_script')) {
    /** JSON safe for a <script type="application/json"> block. */
    function json_script(mixed $data): string
    {
        return (string) json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}

if (!function_exists('label_status')) {
    function label_status(?string $s): string
    {
        return ucwords(str_replace('_', ' ', (string) $s));
    }
}
