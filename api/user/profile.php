<?php
declare(strict_types=1);

/** GET: profile. PATCH {name?, email?}: update. */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\User;

Api::run(['methods' => ['GET', 'PATCH'], 'auth' => true], static function (ApiContext $c): array {
    $user = $c->user();
    if ($c->method === 'GET') {
        $c->query([]);
        return User::format($user);
    }
    $c->message = 'Profile saved.';
    return User::updateProfile($user, $c->body(['name', 'email']));
});
