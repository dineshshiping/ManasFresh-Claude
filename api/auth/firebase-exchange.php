<?php
declare(strict_types=1);

/** POST {id_token}: verify a Firebase phone-auth ID token and start a server session. */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\Csrf;
use ManasFresh\Core\RateLimiter;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Firebase;
use ManasFresh\Services\User;

Api::run(['methods' => ['POST']], static function (ApiContext $c): array {
    $b = $c->body(['id_token']);
    RateLimiter::hit('auth.firebase-exchange', 30, 600);
    $fb = Firebase::verify((string) ($b['id_token'] ?? ''));
    $user = User::loginByPhone($fb['phone']);
    $c->message = 'Signed in.';
    return ['user' => User::format($user), 'csrf_token' => Csrf::token()];
});
