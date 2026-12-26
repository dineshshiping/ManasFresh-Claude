<?php
declare(strict_types=1);

/** POST {product_id, quantity}: add to cart (qty 1..min(stock, 50), max 50 products). */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\Validator;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Cart;

Api::run(['methods' => ['POST'], 'auth' => true], static function (ApiContext $c): array {
    $b = $c->body(['product_id', 'quantity']);
    $v = new Validator($b);
    $pid = $v->int('product_id', 1, PHP_INT_MAX);
    $qty = $v->int('quantity', 1, Cart::MAX_QTY, false) ?? 1;
    $v->throwIfErrors();
    $c->message = 'Added to cart.';
    return Cart::add((int) $c->user()['id'], (int) $pid, $qty);
});
