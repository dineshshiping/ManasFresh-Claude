<?php
declare(strict_types=1);

/**
 * POST {amount, payout_method: upi|bank_transfer, upi_id? | bank_account_name, bank_account_number, bank_ifsc}
 * + Idempotency-Key. The amount is held (debited) immediately; payout details are encrypted.
 */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\Validator;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Idempotency;
use ManasFresh\Services\Wallet;

Api::run(['methods' => ['POST'], 'auth' => true], static function (ApiContext $c): array {
    $b = $c->body(['amount', 'payout_method', 'upi_id', 'bank_account_name', 'bank_account_number', 'bank_ifsc']);
    $v = new Validator($b);
    $amount = $v->money('amount');
    $v->throwIfErrors();
    [$method, $details] = Wallet::validatePayout($b);
    $user = $c->user();
    $c->status = 201;
    $c->message = 'Withdrawal requested. The amount is on hold until it is paid out.';
    return $c->idempotent('wallet.withdrawal', Idempotency::requestHashJson($b), static fn(string $keyHash) => Wallet::createWithdrawal($user, (int) $amount, $method, $details, $keyHash));
});
