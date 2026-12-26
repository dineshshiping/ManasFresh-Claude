<?php
declare(strict_types=1);

/** DELETE ?product_id=: remove a cart line. */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\Validator;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Cart;

Api::run(['methods' => ['DELETE'], 'auth' => true], static function (ApiContext $c): array {
    $q = $c->query(['product_id']);
    $v = new Validator($q);
    $pid = $v->int('product_id', 1, PHP_INT_MAX);
    $v->throwIfErrors();
    $c->message = 'Removed from cart.';
    return Cart::remove((int) $c->user()['id'], (int) $pid);
});
