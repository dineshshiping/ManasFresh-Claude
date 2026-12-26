<?php
declare(strict_types=1);

/** GET ?page=&page_size=: wallet ledger (newest first) + balance. */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Wallet;

Api::run(['methods' => ['GET'], 'auth' => true], static function (ApiContext $c): array {
    [$page, $size] = $c->page($c->query(['page', 'page_size']));
    $u = $c->user();
    return Wallet::transactions((int) $u['id'], $page, $size) + ['balance' => $u['wallet_balance']];
});
