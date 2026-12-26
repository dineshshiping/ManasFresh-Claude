<?php
declare(strict_types=1);

/** Private proof download for admins (audited, attachment only). ?payment_id= or ?wallet_request_id= */

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Database;
use ManasFresh\Core\Request;
use ManasFresh\Http\AdminPage;
use ManasFresh\Services\Audit;
use ManasFresh\Services\Upload;

$admin = AdminPage::start();
$ref = null;
$name = 'proof';
if (Request::getInt('payment_id') > 0) {
    $r = Database::fetch('SELECT id, order_id, proof_file FROM order_payments WHERE id = ?', [Request::getInt('payment_id')]);
    $ref = $r['proof_file'] ?? null;
    $name = 'order-' . ($r['order_id'] ?? '') . '-payment-' . ($r['id'] ?? '');
    $res = ['order_payment', $r['id'] ?? null];
} else {
    $r = Database::fetch('SELECT id, payment_proof FROM wallet_requests WHERE id = ?', [Request::getInt('wallet_request_id')]);
    $ref = $r['payment_proof'] ?? null;
    $name = 'wallet-request-' . ($r['id'] ?? '');
    $res = ['wallet_request', $r['id'] ?? null];
}
$path = Upload::privatePath($ref);
if ($path === null) {
    AdminPage::notFound('File not found (it may have been removed by the retention policy).');
}
Audit::log($admin, 'proof.downloaded', $res[0], $res[1]);
Upload::sendAttachment($path, $name);
