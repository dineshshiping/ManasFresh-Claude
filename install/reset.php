<?php
declare(strict_types=1);

/**
 * DESTRUCTIVE reset (drops all ManasFresh tables). Requires: reset mode enabled in Admin → Maintenance
 * (30 minutes), the fresh setup token, admin email + password, the database name typed in, the
 * "dedicated DB" and "backup taken" acknowledgements, and a second confirmation.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Config;
use ManasFresh\Core\Csrf;
use ManasFresh\Core\Database;
use ManasFresh\Core\Request;
use ManasFresh\Core\SecurityHeaders;
use ManasFresh\Core\Session;
use ManasFresh\Core\Url;
use ManasFresh\Install\Installer;
use ManasFresh\Install\Migrator;

SecurityHeaders::send(false);
header('Cache-Control: no-store');
$mode = Installer::mode();
if (!Config::isInstalled() || $mode === null || $mode['mode'] !== 'reset') {
    http_response_code(404);
    exit('Not Found');
}
Session::start(Session::INSTALL);
$render = static function (string $title, string $content): never {
    $flash = Session::takeFlash();
    $step = 0;
    require MF_ROOT . '/includes/views/install/layout.php';
    exit;
};
$self = Url::to('install/reset.php');
$m = new Migrator(Database::pdo());
$dbName = $m->dbName();

if (Request::isPost()) {
    if (!Csrf::check(Request::post('_csrf'))) {
        Session::flash('danger', 'Session expired.');
        header('Location: ' . $self);
        exit;
    }
    if (Request::post('stage') === 'confirm') {
        $u = Database::fetch("SELECT * FROM users WHERE email = ? AND is_admin = 1 AND status = 'active'", [strtolower(trim(Request::post('email')))]);
        $errors = [];
        if (!Installer::checkToken(Request::post('setup_token'))) {
            $errors[] = 'Setup token is wrong.';
        }
        if (!$u || !password_verify(Request::post('password'), (string) $u['password'])) {
            $errors[] = 'Admin email or password is wrong.';
        }
        if (Request::post('db_name') !== $dbName) {
            $errors[] = 'Type the exact database name.';
        }
        if (Request::post('ack_dedicated') !== '1' || Request::post('ack_backup') !== '1') {
            $errors[] = 'Tick both acknowledgements.';
        }
        if ($errors) {
            usleep(500000);
            Session::flash('danger', implode(' ', $errors));
            header('Location: ' . $self);
            exit;
        }
        $nonce = bin2hex(random_bytes(16));
        Session::set('reset_nonce', ['v' => $nonce, 'at' => time(), 'admin' => (int) $u['id']]);
        ob_start(); ?>
        <h2 class="h5 text-danger">Final confirmation</h2>
        <p>All orders, customers, invoices, wallet balances and settings in <code><?= e($dbName) ?></code> will be permanently deleted. Uploaded files are not deleted.</p>
        <form method="post"><?= Csrf::field() ?><input type="hidden" name="stage" value="execute"><input type="hidden" name="nonce" value="<?= e($nonce) ?>">
          <button class="btn btn-danger">Yes, delete everything now</button> <a class="btn btn-link" href="<?= e(Url::to('admin/maintenance.php')) ?>">Cancel</a></form>
        <?php $render('Confirm reset', (string) ob_get_clean());
    }
    if (Request::post('stage') === 'execute') {
        $n = Session::get('reset_nonce');
        if (!is_array($n) || !hash_equals((string) $n['v'], Request::post('nonce')) || time() - (int) $n['at'] > 300) {
            Session::flash('danger', 'Confirmation expired. Start again.');
            header('Location: ' . $self);
            exit;
        }
        \ManasFresh\Core\Logger::warning('database reset executed', ['admin_id' => $n['admin'], 'db' => $dbName]);
        $m->reset(); // FOREIGN_KEY_CHECKS restored in finally
        @unlink(Config::lockPath());
        Installer::disableMode();
        Session::destroy();
        ob_start(); ?>
        <h2 class="h5">Reset complete</h2>
        <p>All tables were dropped and <code>install.lock</code> was removed. Run the installer again with the setup token.</p>
        <a class="btn btn-success" href="<?= e(Url::to('install/')) ?>">Open the installer</a>
        <?php $render('Reset complete', (string) ob_get_clean());
    }
}
ob_start(); ?>
<h2 class="h5 text-danger">Reset the store (delete all data)</h2>
<p>Reset mode is enabled until <?= e(gmdate('H:i', (int) $mode['expires'])) ?> UTC.</p>
<form method="post" class="row g-3 install-narrow" autocomplete="off"><?= Csrf::field() ?><input type="hidden" name="stage" value="confirm">
  <div class="col-12"><label class="form-label" for="t">Setup token (shown in Admin → Maintenance when reset mode was enabled)</label><input class="form-control" id="t" name="setup_token" type="password" required></div>
  <div class="col-md-6"><label class="form-label" for="e">Admin email</label><input class="form-control" id="e" name="email" type="email" required></div>
  <div class="col-md-6"><label class="form-label" for="p">Admin password</label><input class="form-control" id="p" name="password" type="password" required></div>
  <div class="col-12"><label class="form-label" for="d">Type the database name <code><?= e($dbName) ?></code></label><input class="form-control" id="d" name="db_name" required></div>
  <div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" id="a1" name="ack_dedicated" value="1"><label class="form-check-label" for="a1">This database is used only by ManasFresh.</label></div>
  <div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" id="a2" name="ack_backup" value="1"><label class="form-check-label" for="a2">I have a backup of the database and the private directory.</label></div>
  <div class="col-12"><button class="btn btn-outline-danger">Continue</button></div>
</form>
<?php $render('Reset', (string) ob_get_clean());
