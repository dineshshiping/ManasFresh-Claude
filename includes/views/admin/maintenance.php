<?php /** @var bool $on @var array $pending @var array $applied @var ?array $mode @var ?string $token */ use ManasFresh\Core\Time; ?>
<h1 class="h3 mb-3">Maintenance</h1>
<div class="row g-3">
  <div class="col-lg-6"><form method="post" class="card card-body h-100"><?= csrf_field() ?><input type="hidden" name="action" value="maintenance">
    <h2 class="h5">Maintenance mode</h2>
    <p class="small text-muted">Customers see a maintenance page and the API answers 503. Policy pages, public settings, the admin panel and the installer keep working. Signed-in admins can still browse the store.</p>
    <input type="hidden" name="on" value="<?= $on ? '0' : '1' ?>">
    <button class="btn <?= $on ? 'btn-success' : 'btn-warning' ?>" type="submit"><?= $on ? 'Turn maintenance OFF' : 'Turn maintenance ON' ?></button>
  </form></div>
  <div class="col-lg-6"><form method="post" class="card card-body h-100"><?= csrf_field() ?><input type="hidden" name="action" value="migrate">
    <h2 class="h5">Database upgrade</h2>
    <p class="small mb-1"><?= count($pending) ?> pending migration(s)<?= $pending ? ': ' . e(implode(', ', array_column($pending, 'id'))) : '' ?>.</p>
    <p class="small text-muted">Applied: <?= e(implode(', ', array_map(static fn($r) => $r['migration_id'] . ' (' . $r['status'] . ')', $applied))) ?>. Same as <code>php bin/migrate.php</code>. Take a backup first.</p>
    <label class="form-label small" for="mp">Your password</label><input class="form-control mb-2" type="password" id="mp" name="password" required autocomplete="current-password">
    <button class="btn btn-outline-success" type="submit" <?= $pending ? '' : 'disabled' ?>>Apply migrations</button>
  </form></div>
  <div class="col-12"><div class="card card-body">
    <h2 class="h5">Web installer</h2>
    <?php if ($mode): ?>
      <div class="alert alert-warning">Installer is enabled in <strong><?= e($mode['mode']) ?></strong> mode until <?= e(date('H:i', (int) $mode['expires'])) ?> UTC. Open <a href="<?= e(url($mode['mode'] === 'reset' ? 'install/reset.php' : 'install/')) ?>"><?= e(url($mode['mode'] === 'reset' ? 'install/reset.php' : 'install/')) ?></a>.</div>
      <?php if ($token): ?><div class="alert alert-danger">Reset setup token (shown once, also saved in the private directory as setup-token.txt): <code class="user-select-all"><?= e($token) ?></code></div><?php endif; ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="installer_off"><button class="btn btn-sm btn-outline-secondary">Disable installer now</button></form>
    <?php else: ?>
      <form method="post" class="row g-2 align-items-end"><?= csrf_field() ?><input type="hidden" name="action" value="installer">
        <div class="col-md-3"><label class="form-label small" for="im">Mode</label><select class="form-select" id="im" name="mode"><option value="upgrade">Upgrade (run migrations)</option><option value="reset">Reset (DELETE ALL DATA)</option></select></div>
        <div class="col-md-4"><label class="form-label small" for="ip">Your password</label><input class="form-control" type="password" id="ip" name="password" required autocomplete="current-password"></div>
        <div class="col-md-3"><button class="btn btn-outline-danger" type="submit">Enable for 30 minutes</button></div>
      </form>
      <p class="small text-muted mt-2 mb-0">Reset mode needs a fresh setup token, your admin email and password, the database name typed in, and two confirmations.</p>
    <?php endif; ?>
  </div></div>
  <div class="col-12"><div class="card card-body small">
    <h2 class="h6">Cron jobs</h2>
    <p class="mb-1">Every 15 minutes: <code>php <?= e(MF_ROOT) ?>/bin/cron.php</code> (expire unpaid orders, balance reminders, send emails).</p>
    <p class="mb-0">Daily: <code>php <?= e(MF_ROOT) ?>/bin/cleanup.php</code> (retention clean-up).</p>
  </div></div>
</div>
