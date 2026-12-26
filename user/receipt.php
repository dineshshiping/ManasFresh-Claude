<?php
declare(strict_types=1);

/** ?payment_id= (order payment) or ?wallet_request_id= (wallet top-up). Owner only. */

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/views/documents/render.php';

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Auth;
use ManasFresh\Core\Request;
use ManasFresh\Core\Url;
use ManasFresh\Http\Page;
use ManasFresh\Services\Invoice;

Page::start(['auth' => true, 'account' => true]);
$uid = (int) Auth::customer()['id'];
try {
    if (Request::getInt('payment_id') > 0) {
        $d = Invoice::paymentReceiptData(Request::getInt('payment_id'), $uid);
        mf_render_document('receipt', $d, Url::to('user/order.php', ['id' => $d['order']['id']]));
    }
    mf_render_document('receipt', Invoice::walletReceiptData(Request::getInt('wallet_request_id'), $uid), Url::to('user/wallet.php'));
} catch (ApiException $e) {
    Page::error($e);
}
