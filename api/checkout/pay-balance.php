<?php
declare(strict_types=1);

/** POST {order_id, method: wallet|upi|bank_transfer}: pay / choose how to pay the online balance. */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\Validator;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Idempotency;
use ManasFresh\Services\Payment;

Api::run(['methods' => ['POST'], 'auth' => true], static function (ApiContext $c): array {
    $b = $c->body(['order_id', 'method']);
    $user = $c->user();
    $v = new Validator($b);
    $orderId = $v->int('order_id', 1, PHP_INT_MAX);
    $method = $v->enum('method', ['wallet', 'upi', 'bank_transfer']);
    $v->throwIfErrors();
    $c->message = $method === 'wallet' ? 'Balance paid from your wallet.' : 'Payment method saved. Pay and upload the proof.';
    return $c->idempotent('checkout.pay_balance', Idempotency::requestHashJson($b), static fn() => Payment::payBalance($user, (int) $orderId, (string) $method));
});
