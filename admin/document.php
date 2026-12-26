<?php
declare(strict_types=1);

/** Admin print: ?type=invoice|credit-note|packing-slip&order_id=  or  ?type=receipt&payment_id= / &wallet_request_id= */

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/views/documents/render.php';

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Request;
use ManasFresh\Core\Url;
use ManasFresh\Http\AdminPage;
use ManasFresh\Services\Invoice;

AdminPage::start();
$type = Request::get('type');
$orderId = Request::getInt('order_id');
try {
    switch ($type) {
        case 'invoice':
            mf_render_document('invoice', Invoice::invoiceData($orderId, null), Url::to('admin/order.php', ['id' => $orderId]));
        case 'credit-note':
            mf_render_document('credit-note', Invoice::creditNoteData($orderId, null), Url::to('admin/order.php', ['id' => $orderId]));
        case 'packing-slip':
            mf_render_document('packing-slip', Invoice::packingSlipData($orderId), Url::to('admin/order.php', ['id' => $orderId]));
        case 'receipt':
            if (Request::getInt('payment_id') > 0) {
                $d = Invoice::paymentReceiptData(Request::getInt('payment_id'), null);
                mf_render_document('receipt', $d, Url::to('admin/order.php', ['id' => $d['order']['id']]));
            }
            mf_render_document('receipt', Invoice::walletReceiptData(Request::getInt('wallet_request_id'), null), Url::to('admin/wallet-requests.php'));
    }
} catch (ApiException $e) {
    AdminPage::notFound($e->getMessage());
}
AdminPage::notFound('Unknown document.');
