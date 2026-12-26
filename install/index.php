<?php
declare(strict_types=1);

/**
 * Web installer (6 steps). Guarded by a setup token (env MANASFRESH_SETUP_TOKEN or
 * <private dir>/setup-token.txt). After install.lock exists this returns 404, unless an admin enabled
 * upgrade mode from Admin → Maintenance (30 minutes).
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Config;
use ManasFresh\Core\Csrf;
use ManasFresh\Core\Database;
use ManasFresh\Core\IndianStates;
use ManasFresh\Core\Request;
use ManasFresh\Core\SecurityHeaders;
use ManasFresh\Core\Session;
use ManasFresh\Core\Url;
use ManasFresh\Install\InstallException;
use ManasFresh\Install\Installer;
use ManasFresh\Install\Migrator;
use ManasFresh\Services\AdminAuth;

SecurityHeaders::send(false);
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$render = static function (string $title, string $content, int $step = 0): never {
    $flash = Session::takeFlash();
    require MF_ROOT . '/includes/views/install/layout.php';
    exit;
};
$self = static fn(array $q = []) => Url::to('install/', $q);
$go = static function (string $to): never {
    header('Location: ' . $to);
    exit;
};

// ---- already installed: 404 unless upgrade mode -------------------------------------------------
if (Config::isInstalled()) {
    $mode = Installer::mode();
    if ($mode === null) {
        http_response_code(404);
        exit('Not Found');
    }
    if ($mode['mode'] === 'reset') {
        $go(Url::to('install/reset.php'));
    }
    Session::start(Session::INSTALL);
    $m = new Migrator(Database::pdo());
    $msg = '';
    if (Request::isPost()) {
        if (!Csrf::check(Request::post('_csrf'))) {
            Session::flash('danger', 'Session expired, try again.');
            $go($self());
        }
        $u = Database::fetch('SELECT * FROM users WHERE email = ? AND is_admin = 1 AND status = \'active\'', [strtolower(trim(Request::post('email')))]);
        if (!$u || !password_verify(Request::post('password'), (string) $u['password'])) {
            Session::flash('danger', 'Admin email or password is incorrect.');
            $go($self());
        }
        try {
            $applied = $m->applyPending();
            \ManasFresh\Services\Audit::log($u, 'installer.upgrade', 'schema', null, null, ['applied' => $applied]);
            Installer::disableMode();
            Session::flash('success', $applied ? 'Applied: ' . implode(', ', $applied) . '. Upgrade mode was turned off.' : 'Nothing to apply. Upgrade mode was turned off.');
        } catch (InstallException $e) {
            Session::flash('danger', $e->getMessage());
        }
        $go(Url::to('admin/maintenance.php'));
    }
    $pending = $m->pending();
    ob_start(); ?>
    <h2 class="h5">Upgrade</h2>
    <p><?= count($pending) ?> pending migration(s): <?= e(implode(', ', array_column($pending, 'id')) ?: 'none') ?>. Back up the database first.</p>
    <form method="post" class="row g-2 install-narrow"><?= Csrf::field() ?>
      <div class="col-12"><label class="form-label" for="e">Admin email</label><input class="form-control" id="e" name="email" type="email" required></div>
      <div class="col-12"><label class="form-label" for="p">Admin password</label><input class="form-control" id="p" name="password" type="password" required></div>
      <div class="col-12"><button class="btn btn-success">Apply migrations</button></div>
    </form>
    <?php $render('Upgrade', (string) ob_get_clean());
}

// ---- fresh install ------------------------------------------------------------------------------
Session::start(Session::INSTALL);
if (Installer::setupToken() === null) {
    ob_start(); ?>
    <h2 class="h5">Setup token required</h2>
    <p>Create a setup token (at least 16 random characters) before installing, in one of these ways:</p>
    <ul>
      <li>Set the environment variable <code>MANASFRESH_SETUP_TOKEN</code>, or</li>
      <li>Create the file <code><?= e(Config::privateDir()) ?>/setup-token.txt</code> containing the token.</li>
    </ul>
    <p class="small text-muted">Private directory order: <code>MANASFRESH_PRIVATE_DIR</code> env → <code>../manasfresh-private/</code> next to the site folder (recommended, outside the web root) → <code>storage/private/</code>.</p>
    <a class="btn btn-success" href="<?= e($self()) ?>">I have created it</a>
    <?php $render('Setup token', (string) ob_get_clean());
}
if (Session::get('token_ok') !== true) {
    if (Request::isPost() && Request::post('setup_token') !== '') {
        if (Csrf::check(Request::post('_csrf')) && Installer::checkToken(Request::post('setup_token'))) {
            Session::regenerate();
            Session::set('token_ok', true);
            Session::set('step', 1);
            $go($self());
        }
        usleep(500000);
        Session::flash('danger', 'Invalid setup token.');
        $go($self());
    }
    ob_start(); ?>
    <h2 class="h5">Enter the setup token</h2>
    <form method="post" class="row g-2 install-narrow"><?= Csrf::field() ?>
      <div class="col-12"><label class="form-label" for="t">Setup token</label><input class="form-control" id="t" name="setup_token" type="password" required autocomplete="off"></div>
      <div class="col-12"><button class="btn btn-success">Continue</button></div>
    </form>
    <?php $render('Setup token', (string) ob_get_clean());
}

$step = max(1, min(6, (int) Session::get('step', 1)));
$want = Request::getInt('step', $step);
if ($want >= 1 && $want <= $step) {
    $step = $want;
}
$advance = static function (int $to) use ($go, $self): never {
    if ((int) Session::get('step', 1) < $to) {
        Session::set('step', $to);
    }
    $go($self(['step' => $to]));
};
if (Request::isPost() && !Csrf::check(Request::post('_csrf'))) {
    Session::flash('danger', 'Session expired, please try again.');
    $go($self(['step' => $step]));
}
$env = (string) Config::get('environment', 'production');

try {
    switch ($step) {
        case 1:
            $req = Installer::requirements();
            if (Request::isPost() && Installer::requirementsOk($req)) {
                $advance(2);
            }
            ob_start(); ?>
            <h2 class="h5">1. Requirements</h2>
            <table class="table table-sm"><tbody>
            <?php foreach ($req as $r): ?><tr class="<?= $r['ok'] ? '' : ($r['blocking'] ? 'table-danger' : 'table-warning') ?>"><td><?= $r['ok'] ? '✔' : ($r['blocking'] ? '✖' : '!') ?></td><td><?= e($r['label']) ?></td><td class="small"><?= e($r['detail']) ?></td></tr><?php endforeach; ?>
            </tbody></table>
            <form method="post"><?= Csrf::field() ?><button class="btn btn-success" <?= Installer::requirementsOk($req) ? '' : 'disabled' ?>>Continue</button> <a class="btn btn-link" href="<?= e($self(['step' => 1])) ?>">Re-check</a></form>
            <?php $render('Requirements', (string) ob_get_clean(), 1);

        case 2:
            if (Request::isPost()) {
                $db = ['host' => trim(Request::post('db_host')), 'port' => (int) Request::post('db_port', '3306'), 'name' => trim(Request::post('db_name')), 'user' => trim(Request::post('db_user')), 'password' => Request::post('db_password')];
                $environment = in_array(Request::post('environment'), ['production', 'staging', 'development'], true) ? Request::post('environment') : 'production';
                $base = trim(Request::post('base_url'));
                Session::set('_form2', ['db_host' => $db['host'], 'db_port' => $db['port'], 'db_name' => $db['name'], 'db_user' => $db['user'], 'base_url' => $base, 'environment' => $environment, 'trusted_proxies' => Request::post('trusted_proxies')]);
                if ($db['name'] === '' || $db['user'] === '' || !preg_match('/^[A-Za-z0-9_$-]{1,64}$/', $db['name'])) {
                    throw new InstallException('DB_INVALID', 'Enter the database name and user.');
                }
                if (($e = Installer::validateBaseUrl($base, $environment)) !== null) {
                    throw new InstallException('BASE_URL', $e);
                }
                [$pdo, $err] = Installer::connect($db);
                if ($pdo === null) {
                    throw new InstallException('DB_CONNECT', (string) $err);
                }
                Installer::writeConfig($db, $base, $environment, Installer::parseProxies(Request::post('trusted_proxies')));
                Session::remove('_form2');
                $advance(3);
            }
            $cfg = Config::load(true);
            $old = Session::get('_form2', []) + ['db_host' => $cfg['db']['host'] ?? 'localhost', 'db_port' => $cfg['db']['port'] ?? 3306, 'db_name' => $cfg['db']['name'] ?? '', 'db_user' => $cfg['db']['user'] ?? '', 'base_url' => $cfg['base_url'] ?? Url::guessBase(), 'environment' => $cfg['environment'] ?? 'production', 'trusted_proxies' => implode(', ', $cfg['trusted_proxies'] ?? [])];
            ob_start(); ?>
            <h2 class="h5">2. Database and site URL</h2>
            <form method="post" class="row g-3" autocomplete="off"><?= Csrf::field() ?>
              <div class="col-md-6"><label class="form-label" for="h">Database host</label><input class="form-control" id="h" name="db_host" value="<?= e($old['db_host']) ?>" required></div>
              <div class="col-md-2"><label class="form-label" for="pt">Port</label><input class="form-control" id="pt" name="db_port" value="<?= e((string) $old['db_port']) ?>" inputmode="numeric"></div>
              <div class="col-md-4"><label class="form-label" for="n">Database name (empty, dedicated)</label><input class="form-control" id="n" name="db_name" value="<?= e($old['db_name']) ?>" required></div>
              <div class="col-md-6"><label class="form-label" for="u">Database user</label><input class="form-control" id="u" name="db_user" value="<?= e($old['db_user']) ?>" required></div>
              <div class="col-md-6"><label class="form-label" for="pw">Database password</label><input class="form-control" id="pw" name="db_password" type="password" autocomplete="new-password"></div>
              <div class="col-md-8"><label class="form-label" for="b">Canonical site URL (scheme, host, port, sub-directory)</label><input class="form-control" id="b" name="base_url" value="<?= e($old['base_url']) ?>" required></div>
              <div class="col-md-4"><label class="form-label" for="en">Environment</label><select class="form-select" id="en" name="environment"><?php foreach (['production', 'staging', 'development'] as $x): ?><option <?= $old['environment'] === $x ? 'selected' : '' ?>><?= $x ?></option><?php endforeach; ?></select></div>
              <div class="col-12"><label class="form-label" for="tp">Trusted proxies (CIDR, comma separated; only if behind a load balancer / CDN)</label><input class="form-control" id="tp" name="trusted_proxies" value="<?= e((string) $old['trusted_proxies']) ?>" placeholder="10.0.0.0/8"></div>
              <div class="col-12"><button class="btn btn-success">Test connection and save</button></div>
            </form>
            <?php $render('Database', (string) ob_get_clean(), 2);

        case 3:
            $m = new Migrator(Database::pdo());
            if (Request::isPost()) {
                $res = $m->installBaseline();
                Session::flash('success', 'Database ready: schema ' . $res['schema'] . ', seed ' . $res['seed'] . ' (' . $res['statements'] . ' statements, ' . $res['skipped'] . ' already existed).');
                $advance(4);
            }
            $foreign = $m->foreignTables();
            $problem = $m->triggerPrivilegeProblem();
            ob_start(); ?>
            <h2 class="h5">3. Database schema</h2>
            <p>Creates 23 tables and 2 triggers in <code><?= e($m->dbName()) ?></code>, loads the default settings and shipping rates. If a step failed earlier, this resumes and skips what already exists.</p>
            <?php if ($foreign): ?><div class="alert alert-danger">This database already contains other tables (<?= e(implode(', ', array_slice($foreign, 0, 10))) ?>). Use an empty, dedicated database.</div><?php endif; ?>
            <?php if ($problem): ?><div class="alert alert-warning"><?= e($problem) ?></div><?php endif; ?>
            <form method="post"><?= Csrf::field() ?><button class="btn btn-success" <?= $foreign ? 'disabled' : '' ?>><?= $m->tableExists('schema_migrations') ? 'Retry / continue' : 'Install database' ?></button></form>
            <?php $render('Schema', (string) ob_get_clean(), 3);

        case 4:
            if (Request::isPost()) {
                if (Request::post('password') !== Request::post('password2')) {
                    throw new InstallException('PASSWORD_MISMATCH', 'Passwords do not match.');
                }
                Installer::createAdmin(Request::post('name'), Request::post('email'), Request::post('phone'), Request::post('password'));
                $advance(5);
            }
            ob_start(); ?>
            <h2 class="h5">4. Administrator</h2>
            <form method="post" class="row g-3 install-narrow" autocomplete="off"><?= Csrf::field() ?>
              <div class="col-md-6"><label class="form-label" for="an">Name</label><input class="form-control" id="an" name="name" required maxlength="150"></div>
              <div class="col-md-6"><label class="form-label" for="ae">Email</label><input class="form-control" id="ae" name="email" type="email" required></div>
              <div class="col-md-6"><label class="form-label" for="ap">Mobile (+91)</label><input class="form-control" id="ap" name="phone" required inputmode="numeric"><div class="form-text">This number can never sign in to the storefront.</div></div>
              <div class="col-md-6"></div>
              <div class="col-md-6"><label class="form-label" for="pw1">Password (12+ characters, letters and digits)</label><input class="form-control" id="pw1" name="password" type="password" required minlength="12" autocomplete="new-password"></div>
              <div class="col-md-6"><label class="form-label" for="pw2">Repeat password</label><input class="form-control" id="pw2" name="password2" type="password" required autocomplete="new-password"></div>
              <div class="col-12"><button class="btn btn-success">Create administrator</button></div>
            </form>
            <?php $render('Administrator', (string) ob_get_clean(), 4);

        case 5:
            if (Request::isPost()) {
                Session::set('_form5', array_diff_key($_POST, array_flip(['_csrf', 'sms_webhook_token', 'dummy_otp'])));
                Installer::saveStoreSettings(array_map(static fn($v) => is_string($v) ? $v : '', $_POST), Config::environment());
                Session::remove('_form5');
                $advance(6);
            }
            $o = Session::get('_form5', []);
            $v = static fn(string $k, string $d = '') => e((string) ($o[$k] ?? $d));
            $chk = static fn(string $k, bool $d = false) => (isset($o[$k]) ? $o[$k] === '1' : $d) ? 'checked' : '';
            ob_start(); ?>
            <h2 class="h5">5. Store settings</h2>
            <form method="post" class="row g-3" autocomplete="off"><?= Csrf::field() ?>
              <h3 class="h6 mt-3">Seller (printed on invoices)</h3>
              <div class="col-md-4"><label class="form-label" for="sn">Store name</label><input class="form-control" id="sn" name="site_name" value="<?= $v('site_name', 'ManasFresh') ?>"></div>
              <div class="col-md-4"><label class="form-label" for="ln">Seller legal name</label><input class="form-control" id="ln" name="seller_legal_name" value="<?= $v('seller_legal_name') ?>" required></div>
              <div class="col-md-4"><label class="form-label" for="tz">Time zone</label><input class="form-control" id="tz" name="timezone" value="<?= $v('timezone', 'Asia/Kolkata') ?>"></div>
              <div class="col-md-4"><label class="form-label" for="ss">Seller state</label><select class="form-select" id="ss" name="seller_state_code" required><option value="">Choose</option><?php foreach (IndianStates::STATES as $c => $n): ?><option value="<?= e((string) $c) ?>" <?= ($o['seller_state_code'] ?? '') === (string) $c ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></div>
              <div class="col-md-4"><label class="form-label" for="gs">GSTIN (optional)</label><input class="form-control" id="gs" name="seller_gstin" value="<?= $v('seller_gstin') ?>" maxlength="15"><div class="form-text">Without a GSTIN no GST is charged and delivery is limited to your state (default).</div></div>
              <div class="col-md-4"><label class="form-label" for="ip">Invoice prefix (1–3 letters)</label><input class="form-control" id="ip" name="invoice_prefix" value="<?= $v('invoice_prefix', 'MF') ?>" maxlength="3"></div>
              <div class="col-12"><label class="form-label" for="sa">Seller address</label><textarea class="form-control" id="sa" name="seller_address" rows="2" required><?= $v('seller_address') ?></textarea></div>

              <h3 class="h6 mt-3">Customer sign-in (OTP)</h3>
              <div class="col-md-4"><label class="form-label" for="om">OTP provider</label><select class="form-select" id="om" name="otp_mode"><?php foreach (['sms_webhook' => 'SMS webhook', 'firebase' => 'Firebase phone auth', 'dummy' => 'Dummy (development only)'] as $k => $l): ?><option value="<?= $k ?>" <?= ($o['otp_mode'] ?? '') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
              <div class="col-md-4"><label class="form-label" for="du">Dummy OTP (6 digits, dev only)</label><input class="form-control" id="du" name="dummy_otp" maxlength="6" inputmode="numeric"></div>
              <div class="col-md-4"><label class="form-label" for="si">SMS sender ID</label><input class="form-control" id="si" name="sms_sender_id" value="<?= $v('sms_sender_id') ?>" maxlength="20"></div>
              <div class="col-md-6"><label class="form-label" for="su">SMS webhook URL (https)</label><input class="form-control" id="su" name="sms_webhook_url" value="<?= $v('sms_webhook_url') ?>"></div>
              <div class="col-md-6"><label class="form-label" for="st">SMS webhook token</label><input class="form-control" id="st" name="sms_webhook_token" type="password"></div>
              <?php foreach (['firebase_web_api_key' => 'Firebase web API key', 'firebase_auth_domain' => 'Firebase auth domain', 'firebase_project_id' => 'Firebase project ID', 'firebase_app_id' => 'Firebase app ID'] as $k => $l): ?>
                <div class="col-md-3"><label class="form-label small" for="<?= $k ?>"><?= $l ?></label><input class="form-control" id="<?= $k ?>" name="<?= $k ?>" value="<?= $v($k) ?>"></div>
              <?php endforeach; ?>

              <h3 class="h6 mt-3">Payments</h3>
              <div class="col-md-3 form-check ms-2"><input type="hidden" name="wallet_enabled" value="0"><input class="form-check-input" type="checkbox" id="we" name="wallet_enabled" value="1" <?= $chk('wallet_enabled', true) ?>><label class="form-check-label" for="we">Wallet</label></div>
              <div class="col-md-3 form-check ms-2"><input type="hidden" name="upi_enabled" value="0"><input class="form-check-input" type="checkbox" id="ue" name="upi_enabled" value="1" <?= $chk('upi_enabled') ?>><label class="form-check-label" for="ue">UPI</label></div>
              <div class="col-md-3 form-check ms-2"><input type="hidden" name="bank_enabled" value="0"><input class="form-check-input" type="checkbox" id="be" name="bank_enabled" value="1" <?= $chk('bank_enabled') ?>><label class="form-check-label" for="be">Bank transfer</label></div>
              <div class="col-md-2 form-check ms-2"><input type="hidden" name="cod_enabled" value="0"><input class="form-check-input" type="checkbox" id="ce" name="cod_enabled" value="1" <?= $chk('cod_enabled') ?>><label class="form-check-label" for="ce">Cash on delivery</label></div>
              <div class="col-md-6"><label class="form-label small" for="ui">UPI ID</label><input class="form-control" id="ui" name="upi_id" value="<?= $v('upi_id') ?>"></div>
              <div class="col-md-6"><label class="form-label small" for="up">UPI payee name</label><input class="form-control" id="up" name="upi_payee_name" value="<?= $v('upi_payee_name') ?>"></div>
              <div class="col-md-3"><label class="form-label small" for="bn">Bank name</label><input class="form-control" id="bn" name="bank_name" value="<?= $v('bank_name') ?>"></div>
              <div class="col-md-3"><label class="form-label small" for="ban">Account name</label><input class="form-control" id="ban" name="bank_account_name" value="<?= $v('bank_account_name') ?>"></div>
              <div class="col-md-3"><label class="form-label small" for="bac">Account number</label><input class="form-control" id="bac" name="bank_account_number" value="<?= $v('bank_account_number') ?>"></div>
              <div class="col-md-3"><label class="form-label small" for="bi">IFSC</label><input class="form-control" id="bi" name="bank_ifsc" value="<?= $v('bank_ifsc') ?>"></div>
              <div class="col-md-3 form-check ms-2"><input type="hidden" name="partial_advance_enabled" value="0"><input class="form-check-input" type="checkbox" id="pae" name="partial_advance_enabled" value="1" <?= $chk('partial_advance_enabled') ?>><label class="form-check-label" for="pae">Partial advance</label></div>
              <div class="col-md-3"><label class="form-label small" for="pat">Advance type</label><select class="form-select" id="pat" name="partial_advance_type"><option value="percent">Percent</option><option value="fixed" <?= ($o['partial_advance_type'] ?? '') === 'fixed' ? 'selected' : '' ?>>Fixed ₹</option></select></div>
              <div class="col-md-2"><label class="form-label small" for="pav">Value</label><input class="form-control" id="pav" name="partial_advance_value" value="<?= $v('partial_advance_value', '20') ?>"></div>
              <div class="col-md-3"><label class="form-label small" for="pab">Balance</label><select class="form-select" id="pab" name="partial_advance_balance_modes"><?php foreach (['cod' => 'On delivery', 'online' => 'Online', 'both' => 'Both'] as $k => $l): ?><option value="<?= $k ?>" <?= ($o['partial_advance_balance_modes'] ?? 'cod') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>

              <h3 class="h6 mt-3">Shipping</h3>
              <p class="small text-muted mb-0">Starter rates are loaded for Local (zone 1), Regional (zone 2) and Fallback (zone 3); edit them later in Admin → Shipping.</p>
              <div class="col-md-6"><label class="form-label small" for="sp">Starter pincodes, one per line: <code>pincode,zone_id,cod_policy</code> (cod_policy none / full / advance_only)</label><textarea class="form-control mono" id="sp" name="starter_pincodes" rows="4" placeholder="411001,1,full&#10;400001,2,advance_only"><?= $v('starter_pincodes') ?></textarea></div>
              <div class="col-md-6">
                <p class="form-label small mb-1">Pincodes not in the list</p>
                <div class="form-check"><input type="hidden" name="unmapped_pincode_prepaid" value="0"><input class="form-check-input" type="checkbox" id="unp" name="unmapped_pincode_prepaid" value="1" <?= $chk('unmapped_pincode_prepaid', true) ?>><label class="form-check-label" for="unp">Allow full prepaid</label></div>
                <label class="form-label small mt-2" for="unc">COD policy</label><select class="form-select" id="unc" name="unmapped_pincode_cod_policy"><?php foreach (['none' => 'None', 'full' => 'Full COD', 'advance_only' => 'COD only with advance'] as $k => $l): ?><option value="<?= $k ?>" <?= ($o['unmapped_pincode_cod_policy'] ?? 'none') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
              </div>
              <div class="col-12"><button class="btn btn-success">Save store settings</button></div>
            </form>
            <?php $render('Store', (string) ob_get_clean(), 5);

        case 6:
            if (Request::isPost()) {
                $checks = Installer::verify(true);
                if (!Installer::allOk($checks)) {
                    throw new InstallException('VERIFY_FAILED', 'Some checks failed. Fix them and try again.');
                }
                if (!Installer::finish()) {
                    http_response_code(409);
                    throw new InstallException('ALREADY_FINISHED', 'The installation was already completed in another browser.');
                }
                Session::destroy();
                ob_start(); ?>
                <h2 class="h5 text-success">Installation complete</h2>
                <p>The installer is now locked (<code>install.lock</code>) and <code>/install/</code> returns 404.</p>
                <ul>
                  <li>Add the cron jobs: every 15 minutes <code>php <?= e(MF_ROOT) ?>/bin/cron.php</code>, and daily <code>php <?= e(MF_ROOT) ?>/bin/cleanup.php</code>.</li>
                  <li>Back up the private directory (<code><?= e(Config::privateDir()) ?></code>); it holds the config and the database password. The app secret key lives in the <code>settings</code> table – include the database in every backup and never change it.</li>
                </ul>
                <a class="btn btn-success" href="<?= e(Url::to('admin/')) ?>">Open the admin panel</a> <a class="btn btn-outline-success" href="<?= e(Url::to('')) ?>">View the store</a>
                <?php $render('Done', (string) ob_get_clean(), 0);
            }
            $checks = Installer::verify(true);
            ob_start(); ?>
            <h2 class="h5">6. Verify and finish</h2>
            <table class="table table-sm"><tbody>
              <?php foreach ($checks as $c): ?><tr class="<?= $c['ok'] ? '' : 'table-danger' ?>"><td><?= $c['ok'] ? '✔' : '✖' ?></td><td><?= e($c['label']) ?></td><td class="small"><?= e($c['detail']) ?></td></tr><?php endforeach; ?>
            </tbody></table>
            <form method="post"><?= Csrf::field() ?><button class="btn btn-success" <?= Installer::allOk($checks) ? '' : 'disabled' ?>>Finish installation</button> <a class="btn btn-link" href="<?= e($self(['step' => 6])) ?>">Re-check</a></form>
            <?php $render('Verify', (string) ob_get_clean(), 6);
    }
} catch (InstallException $e) {
    Session::flash('danger', $e->getMessage() . ($e->step ? ' (statement ' . $e->step . ')' : ''));
    $go($self(['step' => $step]));
} catch (\PDOException $e) {
    \ManasFresh\Core\Logger::error('installer db error', ['error' => $e->getMessage()]);
    Session::flash('danger', 'Database error: ' . preg_replace('/\(using password: \w+\)/', '', $e->getMessage()));
    $go($self(['step' => $step]));
}
