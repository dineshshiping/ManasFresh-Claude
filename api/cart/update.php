<?php
declare(strict_types=1);

/** PATCH {product_id, quantity}: set the quantity of a cart line. */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\Validator;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Cart;

Api::run(['methods' => ['PATCH', 'POST'], 'auth' => true], static function (ApiContext $c): array {
    $b = $c->body(['product_id', 'quantity']);
    $v = new Validator($b);
    $pid = $v->int('product_id', 1, PHP_INT_MAX);
    $qty = $v->int('quantity', 1, Cart::MAX_QTY);
    $v->throwIfErrors();
    $c->message = 'Cart updated.';
    return Cart::update((int) $c->user()['id'], (int) $pid, (int) $qty);
});
