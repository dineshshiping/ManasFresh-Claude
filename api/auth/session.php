<?php
declare(strict_types=1);

/** GET: current user (or null) + CSRF token. Works in maintenance mode. */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\Csrf;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Cart;
use ManasFresh\Services\Otp;
use ManasFresh\Services\User;

Api::run(['methods' => ['GET'], 'maintenance_exempt' => true], static function (ApiContext $c): array {
    $c->query([]);
    $u = $c->optionalUser();
    return [
        'user' => $u ? User::format($u) : null,
        'csrf_token' => Csrf::token(),
        'cart_count' => $u ? Cart::count((int) $u['id']) : 0,
        'otp_mode' => Otp::mode(),
    ];
});
