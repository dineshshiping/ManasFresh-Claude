<?php
declare(strict_types=1);

/** POST {reauth_challenge_id}: anonymise the account (no open orders, zero wallet balance). */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\Csrf;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\User;

Api::run(['methods' => ['POST'], 'auth' => true], static function (ApiContext $c): array {
    $b = $c->body(['reauth_challenge_id']);
    User::deleteAccount($c->user(), (string) ($b['reauth_challenge_id'] ?? ''));
    $c->message = 'Your account was deleted.';
    return ['csrf_token' => Csrf::token()];
});
