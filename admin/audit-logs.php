<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Database;
use ManasFresh\Core\Request;
use ManasFresh\Http\AdminPage;

AdminPage::start();
$action = trim(Request::get('action_q'));
$resource = trim(Request::get('resource'));
$where = ['1=1'];
$params = [];
if ($action !== '') {
    $where[] = 'action LIKE ?';
    $params[] = addcslashes($action, '%_\\') . '%';
}
if ($resource !== '') {
    $where[] = 'resource_type = ?';
    $params[] = $resource;
}
$page = max(1, Request::getInt('page', 1));
$sql = implode(' AND ', $where);
$total = (int) Database::fetchValue("SELECT COUNT(*) FROM admin_audit_logs WHERE {$sql}", $params);
$rows = Database::fetchAll("SELECT * FROM admin_audit_logs WHERE {$sql} ORDER BY id DESC LIMIT 50 OFFSET " . (($page - 1) * 50), $params);
AdminPage::render('audit-logs', ['rows' => $rows, 'action' => $action, 'resource' => $resource, 'page' => $page, 'pages' => (int) ceil($total / 50)], ['title' => 'Audit logs', 'active' => 'audit']);
