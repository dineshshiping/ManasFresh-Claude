<?php
declare(strict_types=1);

/** GET: the signed-in customer's cart. */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Cart;

Api::run(['methods' => ['GET'], 'auth' => true], static function (ApiContext $c): array {
    $c->query([]);
    return Cart::summary((int) $c->user()['id']);
});
