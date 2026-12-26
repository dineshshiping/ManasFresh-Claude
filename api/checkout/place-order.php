<?php
declare(strict_types=1);

/**
 * POST {address_id, payment_plan, payment_method, balance_mode?, accept_advance_policy?, notes?}
 * Requires Idempotency-Key. 201 with the order.
 */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Idempotency;
use ManasFresh\Services\Order;

Api::run(['methods' => ['POST'], 'auth' => true], static function (ApiContext $c): array {
    $b = $c->body(['address_id', 'payment_plan', 'payment_method', 'balance_mode', 'accept_advance_policy', 'notes']);
    $user = $c->user();
    $c->status = 201;
    $c->message = 'Order placed.';
    return $c->idempotent('checkout.place_order', Idempotency::requestHashJson($b), static function (string $keyHash) use ($user, $b): array {
        $id = Order::place($user, $b, $keyHash);
        return Order::formatForCustomer(Order::row($id));
    });
});
