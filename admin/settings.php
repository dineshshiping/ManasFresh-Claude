<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Request;
use ManasFresh\Core\Session;
use ManasFresh\Core\Url;
use ManasFresh\Http\AdminPage;
use ManasFresh\Services\Settings as SettingsService;

$admin = AdminPage::start();
$tab = Request::get('tab') ?: 'general';
if (!isset(SettingsService::TAB_LABELS[$tab])) {
    $tab = 'general';
}
if (Request::isPost()) {
    AdminPage::action(static function () use ($admin, $tab) {
        foreach (SettingsService::save($admin, $tab, $_POST) as $w) {
            Session::flash('warning', $w);
        }
    }, 'Settings saved.', Url::to('admin/settings.php', ['tab' => $tab]));
}
AdminPage::render('settings', ['tab' => $tab], ['title' => 'Settings', 'active' => 'settings']);
