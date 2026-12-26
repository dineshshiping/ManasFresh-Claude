<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Database;
use ManasFresh\Core\Phone;
use ManasFresh\Core\Request;
use ManasFresh\Core\Time;
use ManasFresh\Http\AdminPage;

AdminPage::start();
$f = [
    'q' => trim(Request::get('q')), 'status' => Request::get('status'), 'payment_status' => Request::get('payment_status'),
    'plan' => Request::get('plan'), 'method' => Request::get('method'), 'pay_row' => Request::get('pay_row'),
    'overdue' => Request::get('overdue'), 'from' => Request::get('from'), 'to' => Request::get('to'),
];
$where = ['1=1'];
$params = [];
if ($f['q'] !== '') {
    $like = '%' . addcslashes($f['q'], '%_\\') . '%';
    $phone = Phone::normalize($f['q']);
    $where[] = '(o.order_number LIKE ? OR o.invoice_number LIKE ? OR u.name LIKE ? OR u.phone LIKE ?' . ($phone ? ' OR u.phone = ?' : '') . ')';
    array_push($params, $like, $like, $like, $like);
    if ($phone) {
        $params[] = $phone;
    }
}
$enum = static fn($v, array $ok) => in_array($v, $ok, true) ? $v : null;
if ($s = $enum($f['status'], ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'returned', 'cancelled'])) {
    $where[] = 'o.order_status = ?';
    $params[] = $s;
}
if ($s = $enum($f['payment_status'], ['pending', 'proof_uploaded', 'partially_paid', 'paid', 'failed', 'refunded', 'partially_refunded', 'retained', 'void'])) {
    $where[] = 'o.payment_status = ?';
    $params[] = $s;
}
if ($s = $enum($f['plan'], ['full', 'partial_advance'])) {
    $where[] = 'o.payment_plan = ?';
    $params[] = $s;
}
if ($s = $enum($f['method'], ['wallet', 'upi', 'bank_transfer', 'cod'])) {
    $where[] = 'o.payment_method = ?';
    $params[] = $s;
}
if ($f['pay_row'] === 'proof_uploaded' || $f['pay_row'] === 'rejected') {
    $where[] = "EXISTS (SELECT 1 FROM order_payments p WHERE p.order_id = o.id AND p.status = ?) AND o.order_status NOT IN ('cancelled','returned')";
    $params[] = $f['pay_row'];
} elseif ($f['pay_row'] === 'cod_due') {
    $where[] = "EXISTS (SELECT 1 FROM order_payments p WHERE p.order_id = o.id AND p.method = 'cod_cash' AND p.status = 'awaiting_payment') AND o.order_status IN ('confirmed','processing','shipped')";
}
if ($f['overdue'] === '1') {
    $where[] = "o.balance_mode = 'online' AND o.order_status IN ('confirmed','processing') AND o.balance_due_by < UTC_TIMESTAMP() AND EXISTS (SELECT 1 FROM order_payments p WHERE p.order_id = o.id AND p.purpose = 'balance' AND p.status <> 'verified')";
}
if ($from = Time::storeDateToUtc($f['from'])) {
    $where[] = 'o.created_at >= ?';
    $params[] = $from;
}
if ($to = Time::storeDateToUtc($f['to'], true)) {
    $where[] = 'o.created_at < ?';
    $params[] = $to;
}
$sql = implode(' AND ', $where);
$page = max(1, Request::getInt('page', 1));
$size = 30;
$total = (int) Database::fetchValue("SELECT COUNT(*) FROM orders o JOIN users u ON u.id = o.user_id WHERE {$sql}", $params);
$rows = Database::fetchAll("SELECT o.*, u.name AS customer_name, u.phone AS customer_phone FROM orders o JOIN users u ON u.id = o.user_id WHERE {$sql} ORDER BY o.id DESC LIMIT {$size} OFFSET " . (($page - 1) * $size), $params);
AdminPage::render('orders', ['rows' => $rows, 'f' => $f, 'page' => $page, 'pages' => (int) ceil($total / $size), 'total' => $total], ['title' => 'Orders', 'active' => 'orders']);
