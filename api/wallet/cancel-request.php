<?php
declare(strict_types=1);

/** POST {request_id} + Idempotency-Key: cancel own pending top-up/withdrawal (withdrawal hold reversed). */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\Validator;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Idempotency;
use ManasFresh\Services\Wallet;

Api::run(['methods' => ['POST'], 'auth' => true], static function (ApiContext $c): array {
    $b = $c->body(['request_id']);
    $v = new Validator($b);
    $id = $v->int('request_id', 1, PHP_INT_MAX);
    $v->throwIfErrors();
    $user = $c->user();
    $c->message = 'Request cancelled.';
    return $c->idempotent('wallet.cancel_request', Idempotency::requestHashJson($b), static fn() => Wallet::cancelRequest($user, (int) $id));
});
