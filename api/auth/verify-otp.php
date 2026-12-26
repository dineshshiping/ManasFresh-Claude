<?php
declare(strict_types=1);

/** POST {challenge_id, phone, otp} -> signs in (creates the customer on first login). */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\Csrf;
use ManasFresh\Core\Phone;
use ManasFresh\Core\RateLimiter;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Otp;
use ManasFresh\Services\User;

Api::run(['methods' => ['POST']], static function (ApiContext $c): array {
    $b = $c->body(['challenge_id', 'phone', 'otp']);
    RateLimiter::hit('auth.verify-otp', 60, 600);
    $row = Otp::verify((string) ($b['challenge_id'] ?? ''), (string) ($b['phone'] ?? ''), (string) ($b['otp'] ?? ''), 'login', null);
    $user = User::loginByPhone((string) Phone::normalize($row['phone']));
    $c->message = 'Signed in.';
    return ['user' => User::format($user), 'csrf_token' => Csrf::token()];
});
