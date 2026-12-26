<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Database;
use ManasFresh\Core\Request;
use ManasFresh\Core\Session;
use ManasFresh\Core\Settings;
use ManasFresh\Core\Url;
use ManasFresh\Http\AdminPage;
use ManasFresh\Install\Installer;
use ManasFresh\Install\Migrator;
use ManasFresh\Services\AdminAuth;
use ManasFresh\Services\Audit;

$admin = AdminPage::start();
$self = Url::to('admin/maintenance.php');
if (Request::isPost()) {
    $a = Request::post('action');
    AdminPage::action(static function () use ($a, $admin) {
        switch ($a) {
            case 'maintenance':
                $on = Request::post('on') === '1' ? '1' : '0';
                Settings::set('maintenance_mode', $on, 'boolean');
                Audit::log($admin, 'maintenance.' . ($on === '1' ? 'on' : 'off'), 'settings', 'maintenance_mode');
                return $on === '1' ? 'Maintenance mode is ON.' : 'Maintenance mode is OFF.';
            case 'migrate':
                AdminAuth::confirmPassword($admin, Request::post('password'));
                $applied = (new Migrator(Database::pdo()))->applyPending();
                Audit::log($admin, 'maintenance.migrate', 'schema', null, null, ['applied' => $applied]);
                return $applied ? 'Applied: ' . implode(', ', $applied) : 'No pending migrations.';
            case 'installer':
                AdminAuth::confirmPassword($admin, Request::post('password'));
                $mode = Request::post('mode') === 'reset' ? 'reset' : 'upgrade';
                $token = Installer::enableMode($mode, (int) $admin['id']);
                Audit::log($admin, 'maintenance.installer_' . $mode, 'installer', null, null, ['expires_in_minutes' => 30]);
                if ($token) {
                    Session::set('_reset_token', $token);
                }
                return 'Installer enabled in ' . $mode . ' mode for 30 minutes.';
            case 'installer_off':
                Installer::disableMode();
                Audit::log($admin, 'maintenance.installer_off', 'installer');
                return 'Installer disabled.';
        }
        throw \ManasFresh\Core\ApiException::validation(['action' => 'Unknown action.']);
    }, 'Done.', $self);
}
$m = new Migrator(Database::pdo());
$token = Session::get('_reset_token');
Session::remove('_reset_token');
AdminPage::render('maintenance', [
    'on' => Settings::bool('maintenance_mode'),
    'pending' => $m->pending(),
    'applied' => Database::fetchAll('SELECT migration_id, status, completed_at FROM schema_migrations ORDER BY migration_id'),
    'mode' => Installer::mode(),
    'token' => is_string($token) ? $token : null,
], ['title' => 'Maintenance', 'active' => 'maintenance']);
