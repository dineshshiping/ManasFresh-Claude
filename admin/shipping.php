<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Database;
use ManasFresh\Core\Request;
use ManasFresh\Core\Session;
use ManasFresh\Http\AdminPage;
use ManasFresh\Services\Settings as SettingsService;
use ManasFresh\Services\Shipping;

$admin = AdminPage::start();
if (Request::isPost()) {
    $a = Request::post('action');
    if ($a === 'zone') {
        AdminPage::action(static fn() => Shipping::saveZone($admin, Request::postInt('id') ?: null, $_POST), 'Zone saved.');
    } elseif ($a === 'rate') {
        AdminPage::action(static fn() => Shipping::saveRate($admin, Request::postInt('id') ?: null, $_POST), 'Rate saved.');
    } elseif ($a === 'rate_delete') {
        AdminPage::action(static fn() => Shipping::deleteRate($admin, Request::postInt('id')), 'Rate deleted.');
    } elseif ($a === 'settings') {
        AdminPage::action(static function () use ($admin) {
            foreach (SettingsService::save($admin, 'shipping', $_POST) as $w) {
                Session::flash('warning', $w);
            }
        }, 'Shipping settings saved.');
    }
}
$zones = Database::fetchAll('SELECT z.*, (SELECT COUNT(*) FROM pincodes p WHERE p.zone_id = z.id) AS pincode_count FROM shipping_zones z ORDER BY z.id');
$rates = Database::fetchAll('SELECT * FROM shipping_rates ORDER BY zone_id, slab_kg');
AdminPage::render('shipping', ['zones' => $zones, 'rates' => $rates], ['title' => 'Shipping', 'active' => 'shipping']);
