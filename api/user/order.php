<?php
declare(strict_types=1);

/** GET ?id=: one owned order with payments, timeline and payment instructions. */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\Validator;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Order;

Api::run(['methods' => ['GET'], 'auth' => true], static function (ApiContext $c): array {
    $q = $c->query(['id']);
    $v = new Validator($q);
    $id = $v->int('id', 1, PHP_INT_MAX);
    $v->throwIfErrors();
    return Order::getForCustomer((int) $c->user()['id'], (int) $id);
});
