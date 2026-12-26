<?php
declare(strict_types=1);

/** Download your own payment proof / top-up screenshot (?payment_id= or ?wallet_request_id=). Attachment only. */

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Auth;
use ManasFresh\Core\Database;
use ManasFresh\Core\Request;
use ManasFresh\Http\Page;
use ManasFresh\Services\Upload;

Page::start(['auth' => true, 'account' => true]);
$uid = (int) Auth::customer()['id'];
$ref = null;
$name = 'proof';
if (Request::getInt('payment_id') > 0) {
    $r = Database::fetch('SELECT id, proof_file FROM order_payments WHERE id = ? AND user_id = ?', [Request::getInt('payment_id'), $uid]);
    $ref = $r['proof_file'] ?? null;
    $name = 'payment-proof-' . ($r['id'] ?? '');
} elseif (Request::getInt('wallet_request_id') > 0) {
    $r = Database::fetch('SELECT id, payment_proof FROM wallet_requests WHERE id = ? AND user_id = ?', [Request::getInt('wallet_request_id'), $uid]);
    $ref = $r['payment_proof'] ?? null;
    $name = 'topup-proof-' . ($r['id'] ?? '');
}
$path = Upload::privatePath($ref);
if ($path === null) {
    Page::notFound('File not found.');
}
Upload::sendAttachment($path, $name);
