<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Database;
use ManasFresh\Core\Request;
use ManasFresh\Http\AdminPage;
use ManasFresh\Services\Audit;
use ManasFresh\Services\Email;

$admin = AdminPage::start();
if (Request::isPost()) {
    $id = Request::postInt('id');
    AdminPage::action(static function () use ($admin, $id) {
        if (!Email::retry($id)) {
            throw \ManasFresh\Core\ApiException::conflict('NOT_FAILED', 'Only failed emails can be retried.');
        }
        Audit::log($admin, 'email.retry', 'email_outbox', $id);
    }, 'Queued again. The next cron run will send it.');
}
$status = Request::get('status');
$where = in_array($status, ['queued', 'sent', 'failed'], true) ? 'WHERE status = ?' : '';
$rows = Database::fetchAll("SELECT id, to_email, template, subject, status, attempts, last_error, send_after, sent_at, created_at FROM email_outbox {$where} ORDER BY id DESC LIMIT 200", $where ? [$status] : []);
AdminPage::render('email-outbox', ['rows' => $rows, 'status' => $status, 'smtp' => \ManasFresh\Core\Settings::bool('smtp_enabled')], ['title' => 'Email outbox', 'active' => 'emails']);
