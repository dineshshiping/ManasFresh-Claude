<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Database;
use ManasFresh\Core\Time;
use ManasFresh\Http\AdminPage;
use ManasFresh\Services\Catalog;

AdminPage::start();
$sales = [];
foreach (['today' => 'Today', 'week' => 'This week', 'month' => 'This month'] as $k => $label) {
    [$from, $to] = Time::storeRangeUtc($k);
    $r = Database::fetch("SELECT COUNT(*) AS n, COALESCE(SUM(final_amount), 0) AS total FROM orders WHERE created_at >= ? AND created_at < ? AND order_status NOT IN ('cancelled')", [$from, $to]);
    $adv = Database::fetchValue("SELECT COALESCE(SUM(p.amount), 0) FROM order_payments p WHERE p.purpose = 'advance' AND p.status = 'verified' AND p.verified_at >= ? AND p.verified_at < ?", [$from, $to]);
    $sales[$k] = ['label' => $label, 'count' => (int) $r['n'], 'total' => $r['total'], 'advance' => $adv, 'from' => Time::toStore($from)->format('Y-m-d'), 'to' => Time::toStore($to)->modify('-1 second')->format('Y-m-d')];
}
$metrics = [
    'proofs' => (int) Database::fetchValue("SELECT COUNT(*) FROM order_payments p JOIN orders o ON o.id = p.order_id WHERE p.status = 'proof_uploaded' AND o.order_status NOT IN ('cancelled','returned')"),
    'rejected' => (int) Database::fetchValue("SELECT COUNT(*) FROM order_payments p JOIN orders o ON o.id = p.order_id WHERE p.status = 'rejected' AND o.order_status NOT IN ('cancelled','returned')"),
    'cod_due' => (string) Database::fetchValue("SELECT COALESCE(SUM(p.amount), 0) FROM order_payments p JOIN orders o ON o.id = p.order_id WHERE p.method = 'cod_cash' AND p.status = 'awaiting_payment' AND o.order_status IN ('confirmed','processing','shipped')"),
    'cod_due_count' => (int) Database::fetchValue("SELECT COUNT(*) FROM order_payments p JOIN orders o ON o.id = p.order_id WHERE p.method = 'cod_cash' AND p.status = 'awaiting_payment' AND o.order_status IN ('confirmed','processing','shipped')"),
    'overdue' => (int) Database::fetchValue("SELECT COUNT(*) FROM orders o JOIN order_payments p ON p.order_id = o.id AND p.purpose = 'balance' WHERE o.balance_mode = 'online' AND o.order_status IN ('confirmed','processing') AND p.status <> 'verified' AND o.balance_due_by < UTC_TIMESTAMP()"),
    'to_ship' => (int) Database::fetchValue("SELECT COUNT(*) FROM orders WHERE order_status IN ('confirmed','processing')"),
    'pending_orders' => (int) Database::fetchValue("SELECT COUNT(*) FROM orders WHERE order_status = 'pending'"),
    'wallet_requests' => (int) Database::fetchValue("SELECT COUNT(*) FROM wallet_requests WHERE status = 'pending'"),
    'failed_emails' => (int) Database::fetchValue("SELECT COUNT(*) FROM email_outbox WHERE status = 'failed'"),
];
$recent = Database::fetchAll('SELECT id, order_number, final_amount, order_status, payment_status, payment_plan, created_at FROM orders ORDER BY id DESC LIMIT 10');
AdminPage::render('dashboard', ['sales' => $sales, 'm' => $metrics, 'low' => Catalog::lowStock(), 'recent' => $recent], ['title' => 'Dashboard', 'active' => 'dashboard']);
