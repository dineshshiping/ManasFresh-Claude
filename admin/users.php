<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Database;
use ManasFresh\Core\Phone;
use ManasFresh\Core\Request;
use ManasFresh\Http\AdminPage;

AdminPage::start();
$q = trim(Request::get('q'));
$where = 'u.is_admin = 0';
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $phone = Phone::normalize($q);
    $where .= ' AND (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?' . ($phone ? ' OR u.phone = ?' : '') . ')';
    array_push($params, $like, $like, $like);
    if ($phone) {
        $params[] = $phone;
    }
}
$page = max(1, Request::getInt('page', 1));
$total = (int) Database::fetchValue("SELECT COUNT(*) FROM users u WHERE {$where}", $params);
$rows = Database::fetchAll("SELECT u.*, (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id) AS order_count FROM users u WHERE {$where} ORDER BY u.id DESC LIMIT 30 OFFSET " . (($page - 1) * 30), $params);
AdminPage::render('users', ['rows' => $rows, 'q' => $q, 'page' => $page, 'pages' => (int) ceil($total / 30)], ['title' => 'Customers', 'active' => 'users']);
