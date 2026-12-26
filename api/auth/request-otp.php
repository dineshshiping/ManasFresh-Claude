<?php
declare(strict_types=1);

/** POST {phone, purpose: login|change_phone|reauth}. Same response for every phone. */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\RateLimiter;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Otp;

Api::run(['methods' => ['POST']], static function (ApiContext $c): array {
    $b = $c->body(['phone', 'purpose']);
    RateLimiter::hit('auth.request-otp', 30, 600);
    $purpose = is_string($b['purpose'] ?? null) ? $b['purpose'] : 'login';
    $user = $purpose === 'login' ? null : $c->user();
    $res = Otp::request((string) ($b['phone'] ?? ''), $purpose, $user);
    $c->message = $res['message'];
    unset($res['message']);
    return $res;
});
