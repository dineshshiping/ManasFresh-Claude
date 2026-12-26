<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Database;
use ManasFresh\Core\Money;
use ManasFresh\Core\Request;
use ManasFresh\Core\Url;
use ManasFresh\Http\AdminPage;
use ManasFresh\Services\User;
use ManasFresh\Services\Wallet;

$admin = AdminPage::start();
$id = Request::getInt('id');
$u = Database::fetch('SELECT * FROM users WHERE id = ? AND is_admin = 0', [$id]);
if (!$u) {
    AdminPage::notFound('Customer not found.');
}
if (Request::isPost()) {
    $a = Request::post('action');
    AdminPage::action(static function () use ($a, $admin, $id) {
        switch ($a) {
            case 'status':
                User::adminSetStatus($admin, $id, Request::post('status'));
                return 'Status updated. All sessions of this customer were signed out.';
            case 'phone':
                User::adminChangePhone($admin, $id, Request::post('phone'), Request::post('reason'));
                return 'Phone changed. All sessions were signed out.';
            case 'wallet':
                $amt = Money::parseInput(Request::post('amount'));
                if ($amt === null) {
                    throw \ManasFresh\Core\ApiException::validation(['amount' => 'Enter a valid amount.']);
                }
                Wallet::manualAdjust($admin, $id, Request::post('type'), $amt, Request::post('reason'));
                return 'Wallet adjusted.';
            case 'anonymize':
                User::adminAnonymize($admin, $id);
                return 'Customer anonymised.';
        }
        throw \ManasFresh\Core\ApiException::validation(['action' => 'Unknown action.']);
    }, 'Done.', Url::to('admin/user.php', ['id' => $id]));
}
AdminPage::render('user', [
    'u' => $u,
    'orders' => Database::fetchAll('SELECT id, order_number, order_status, payment_status, final_amount, created_at FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 50', [$id]),
    'tx' => Database::fetchAll('SELECT * FROM wallet_transactions WHERE user_id = ? ORDER BY id DESC LIMIT 50', [$id]),
    'addresses' => Database::fetchAll('SELECT * FROM addresses WHERE user_id = ?', [$id]),
    'blocker' => User::deletionBlocker($id),
], ['title' => 'Customer #' . $id, 'active' => 'users']);
