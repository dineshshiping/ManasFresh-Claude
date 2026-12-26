<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Database;
use ManasFresh\Core\Request;
use ManasFresh\Core\Session;
use ManasFresh\Core\Url;
use ManasFresh\Http\AdminPage;
use ManasFresh\Services\Shipping;

$admin = AdminPage::start();
if (Request::isPost()) {
    if (Request::post('action') === 'import') {
        $f = $_FILES['csv'] ?? null;
        if (!is_array($f) || (int) ($f['error'] ?? 1) !== UPLOAD_ERR_OK || (int) $f['size'] > 5 * 1024 * 1024) {
            Session::flash('danger', 'Choose a CSV file (max 5 MB).');
            AdminPage::redirect(Url::to('admin/pincodes.php'));
        }
        try {
            $res = Shipping::importCsv($admin, (string) $f['tmp_name']);
            Session::set('csv_report', $res);
            Session::flash($res['errors'] ? 'warning' : 'success', "Imported: {$res['inserted']} new, {$res['updated']} updated, " . count($res['errors']) . ' error(s).');
        } catch (ApiException $e) {
            Session::flash('danger', $e->getMessage());
        }
        AdminPage::redirect(Url::to('admin/pincodes.php'));
    }
    AdminPage::action(static fn() => Shipping::upsertPincode($admin, $_POST), 'Pincode saved.');
}
$q = trim(Request::get('q'));
$where = '1=1';
$params = [];
if ($q !== '') {
    $where = '(p.pincode LIKE ? OR p.city LIKE ?)';
    $params = [$q . '%', '%' . addcslashes($q, '%_\\') . '%'];
}
$page = max(1, Request::getInt('page', 1));
$total = (int) Database::fetchValue("SELECT COUNT(*) FROM pincodes p WHERE {$where}", $params);
$rows = Database::fetchAll("SELECT p.*, z.zone_name, z.status AS zone_status FROM pincodes p LEFT JOIN shipping_zones z ON z.id = p.zone_id WHERE {$where} ORDER BY p.pincode LIMIT 50 OFFSET " . (($page - 1) * 50), $params);
$report = Session::get('csv_report');
Session::remove('csv_report');
AdminPage::render('pincodes', [
    'rows' => $rows, 'zones' => Database::fetchAll('SELECT id, zone_name, status FROM shipping_zones ORDER BY id'), 'q' => $q, 'page' => $page, 'pages' => (int) ceil($total / 50),
    'total' => $total, 'report' => $report, 'edit' => Request::get('edit') !== '' ? Database::fetch('SELECT * FROM pincodes WHERE pincode = ?', [Request::get('edit')]) : null,
], ['title' => 'Pincodes', 'active' => 'pincodes']);
