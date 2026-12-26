<?php
declare(strict_types=1);

/** POST: sign out of this browser. */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\Auth;
use ManasFresh\Core\Csrf;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;

Api::run(['methods' => ['POST'], 'auth' => true, 'maintenance_exempt' => true], static function (ApiContext $c): array {
    $c->body([]);
    Auth::logoutCustomer();
    $c->message = 'Signed out.';
    return ['csrf_token' => Csrf::token()];
});
