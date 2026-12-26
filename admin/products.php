<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Database;
use ManasFresh\Core\Request;
use ManasFresh\Http\AdminPage;

AdminPage::start();
$q = trim(Request::get('q'));
$status = Request::get('status');
$where = ['1=1'];
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(p.name LIKE ? OR p.sku LIKE ?)';
    array_push($params, $like, $like);
}
if (in_array($status, ['active', 'inactive', 'draft'], true)) {
    $where[] = 'p.status = ?';
    $params[] = $status;
}
if (Request::get('low') === '1') {
    $where[] = 'p.stock <= ?';
    $params[] = \ManasFresh\Core\Settings::int('low_stock_threshold', 5);
}
$sql = implode(' AND ', $where);
$page = max(1, Request::getInt('page', 1));
$total = (int) Database::fetchValue("SELECT COUNT(*) FROM products p WHERE {$sql}", $params);
$rows = Database::fetchAll("SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE {$sql} ORDER BY p.id DESC LIMIT 30 OFFSET " . (($page - 1) * 30), $params);
AdminPage::render('products', ['rows' => $rows, 'q' => $q, 'status' => $status, 'page' => $page, 'pages' => (int) ceil($total / 30)], ['title' => 'Products', 'active' => 'products']);
