<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Database;
use ManasFresh\Core\Request;
use ManasFresh\Core\Session;
use ManasFresh\Core\Url;
use ManasFresh\Http\AdminPage;
use ManasFresh\Services\Wallet;

$admin = AdminPage::start();
if (Request::isPost()) {
    $id = Request::postInt('id');
    $a = Request::post('action');
    if ($a === 'reveal') {
        AdminPage::action(static function () use ($admin, $id) {
            Session::set('revealed_payout', ['id' => $id, 'details' => Wallet::revealPayout($admin, $id), 'at' => time()]);
        }, 'Payout details shown below (this view was logged).');
    }
    if ($a === 'approve') {
        AdminPage::action(static fn() => Wallet::approve($admin, $id, Request::post('payout_reference') ?: null, Request::post('admin_notes') ?: null), 'Request approved.');
    }
    if ($a === 'reject') {
        AdminPage::action(static fn() => Wallet::reject($admin, $id, Request::post('reason')), 'Request rejected.');
    }
    AdminPage::redirect(Url::to('admin/wallet-requests.php'));
}
$status = Request::get('status') ?: 'pending';
$type = Request::get('type');
$where = ['1=1'];
$params = [];
if (in_array($status, ['pending', 'approved', 'rejected', 'cancelled'], true)) {
    $where[] = 'w.status = ?';
    $params[] = $status;
}
if (in_array($type, ['topup', 'withdrawal'], true)) {
    $where[] = 'w.request_type = ?';
    $params[] = $type;
}
$rows = Database::fetchAll('SELECT w.*, u.name, u.phone, u.wallet_balance FROM wallet_requests w JOIN users u ON u.id = w.user_id WHERE ' . implode(' AND ', $where) . ' ORDER BY w.id DESC LIMIT 200', $params);
$revealed = Session::get('revealed_payout');
Session::remove('revealed_payout');
if (is_array($revealed) && time() - (int) $revealed['at'] > 60) {
    $revealed = null;
}
AdminPage::render('wallet-requests', ['rows' => $rows, 'status' => $status, 'type' => $type, 'revealed' => $revealed, 'adminId' => (int) $admin['id']], ['title' => 'Wallet requests', 'active' => 'wallet']);
