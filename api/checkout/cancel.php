<?php
declare(strict_types=1);

/** POST {order_id, reason?}: customer cancels a pending/confirmed order; paid amount goes to the wallet. */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\Validator;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Idempotency;
use ManasFresh\Services\Order;

Api::run(['methods' => ['POST'], 'auth' => true], static function (ApiContext $c): array {
    $b = $c->body(['order_id', 'reason']);
    $user = $c->user();
    $v = new Validator($b);
    $orderId = $v->int('order_id', 1, PHP_INT_MAX);
    $reason = $v->text('reason', 1000, false, true);
    $v->throwIfErrors();
    $c->message = 'Order cancelled.';
    return $c->idempotent('checkout.cancel', Idempotency::requestHashJson($b), static function () use ($user, $orderId, $reason): array {
        $o = Order::cancel((int) $orderId, 'customer', $reason, null, null, (int) $user['id']);
        return Order::formatForCustomer($o);
    });
});
