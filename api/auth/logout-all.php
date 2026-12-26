<?php
declare(strict_types=1);

/** POST {reauth_challenge_id}: sign out of every device (session_version + 1). */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\Csrf;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\User;

Api::run(['methods' => ['POST'], 'auth' => true], static function (ApiContext $c): array {
    $b = $c->body(['reauth_challenge_id']);
    User::logoutAll($c->user(), (string) ($b['reauth_challenge_id'] ?? ''));
    $c->message = 'Signed out of all devices.';
    return ['csrf_token' => Csrf::token()];
});
