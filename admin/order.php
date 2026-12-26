<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Database;
use ManasFresh\Core\Money;
use ManasFresh\Core\Request;
use ManasFresh\Core\Url;
use ManasFresh\Http\AdminPage;
use ManasFresh\Services\Order;
use ManasFresh\Services\Payment;

$admin = AdminPage::start();
$id = Request::getInt('id');
$o = Database::fetch('SELECT * FROM orders WHERE id = ?', [$id]);
if (!$o) {
    AdminPage::notFound('Order not found.');
}
$self = Url::to('admin/order.php', ['id' => $id]);
if (Request::isPost()) {
    $rv = Request::postInt('row_version');
    $action = Request::post('action');
    AdminPage::action(static function () use ($action, $admin, $id, $rv) {
        switch ($action) {
            case 'confirm':
                Order::adminConfirm($admin, $id, $rv);
                return 'Order confirmed.';
            case 'processing':
                Order::markProcessing($admin, $id, $rv);
                return 'Marked as processing.';
            case 'ship':
                $n = Order::ship($admin, $id, $rv, Request::post('courier_name'), Request::post('tracking_number'), Request::post('eway_ack') === '1');
                return 'Shipped. Document ' . $n . ' issued.';
            case 'deliver':
                Order::deliver($admin, $id, $rv);
                return 'Marked as delivered.';
            case 'cancel':
                Order::cancel($id, 'admin', Request::post('reason'), $admin, $rv);
                return 'Order cancelled and paid amount refunded to the wallet.';
            case 'return':
                $ded = Money::parseInput(Request::post('deduction') ?: '0', true);
                if ($ded === null) {
                    throw \ManasFresh\Core\ApiException::validation(['deduction' => 'Enter a valid amount.']);
                }
                Order::markReturned($admin, $id, $rv, Request::post('restock', '0') === '1', $ded, Request::post('reason'));
                return 'Marked as returned (RTO).';
            case 'verify':
                Payment::verify($admin, Request::postInt('payment_id'), $rv, false);
                return 'Payment verified.';
            case 'override':
                Payment::verify($admin, Request::postInt('payment_id'), $rv, true, Request::post('reason'), Request::post('method') ?: null);
                return 'Payment marked as received (manual override).';
            case 'reject':
                Payment::reject($admin, Request::postInt('payment_id'), $rv, Request::post('reason'));
                return 'Proof rejected. The customer was notified.';
            case 'shipping':
                $p = Money::parseInput(Request::post('shipping_cost'), true);
                if ($p === null) {
                    throw \ManasFresh\Core\ApiException::validation(['shipping_cost' => 'Enter a valid amount.']);
                }
                Order::overrideShipping($admin, $id, $rv, $p, Request::post('reason'));
                return 'Shipping changed and GST recalculated.';
            case 'notes':
                Order::updateAdminNotes($admin, $id, $rv, Request::post('admin_notes'));
                return 'Notes saved.';
        }
        throw \ManasFresh\Core\ApiException::validation(['action' => 'Unknown action.']);
    }, 'Done.', $self);
}
$customer = Database::fetch('SELECT id, name, email, phone, wallet_balance, status FROM users WHERE id = ?', [(int) $o['user_id']]);
AdminPage::render('order', [
    'o' => $o,
    'items' => Order::items($id),
    'payments' => Order::payments($id),
    'logs' => Database::fetchAll('SELECT * FROM order_status_logs WHERE order_id = ? ORDER BY id DESC', [$id]),
    'customer' => $customer,
    'reconcile' => Order::reconcile($id),
    'maxDeduction' => Order::maxRtoDeduction($o),
    'eway' => Order::needsEwayWarning($o),
], ['title' => 'Order ' . $o['order_number'], 'active' => 'orders']);
