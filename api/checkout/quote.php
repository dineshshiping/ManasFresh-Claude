<?php
declare(strict_types=1);

/**
 * POST {address_id | pincode + state_code, payment_plan?, payment_method?, balance_mode?}
 * Full breakdown: items with GST split, shipping details, totals and payment_options.
 */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\IndianStates;
use ManasFresh\Core\Validator;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Address;
use ManasFresh\Services\Order;

Api::run(['methods' => ['POST'], 'auth' => true], static function (ApiContext $c): array {
    $b = $c->body(['address_id', 'pincode', 'state_code', 'payment_plan', 'payment_method', 'balance_mode']);
    $user = $c->user();
    $v = new Validator($b);
    $plan = $v->enum('payment_plan', ['full', 'partial_advance'], false);
    $method = $v->enum('payment_method', ['wallet', 'upi', 'bank_transfer', 'cod'], false);
    $mode = $v->enum('balance_mode', ['cod', 'online'], false);
    if (isset($b['address_id'])) {
        $aid = $v->int('address_id', 1, PHP_INT_MAX);
        $v->throwIfErrors();
        $a = Address::get((int) $user['id'], (int) $aid);
        $dest = ['pincode' => $a['pincode'], 'state_code' => $a['state_code']];
    } else {
        $pin = is_scalar($b['pincode'] ?? null) ? trim((string) $b['pincode']) : '';
        $code = IndianStates::normaliseCode($b['state_code'] ?? null);
        if (!Validator::isPincode($pin)) {
            $v->error('pincode', 'Enter a valid 6-digit pincode (or send address_id).');
        }
        if ($code === null) {
            $v->error('state_code', 'Choose a state.');
        }
        $v->throwIfErrors();
        $dest = ['pincode' => $pin, 'state_code' => (string) $code];
    }
    $v->throwIfErrors();
    return Order::formatQuote(Order::buildQuote($user, $dest, ['payment_plan' => $plan, 'payment_method' => $method, 'balance_mode' => $mode]));
});
