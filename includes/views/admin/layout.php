<?php
/**
 * @var string $content @var array $meta @var ?array $admin @var array $flash
 */
$active = $meta['active'] ?? '';
$nav = [
    'dashboard' => ['Dashboard', 'admin/', 'bi-speedometer2'],
    'orders' => ['Orders', 'admin/orders.php', 'bi-bag-check'],
    'products' => ['Products', 'admin/products.php', 'bi-box-seam'],
    'categories' => ['Categories', 'admin/categories.php', 'bi-tags'],
    'wallet' => ['Wallet requests', 'admin/wallet-requests.php', 'bi-wallet2'],
    'users' => ['Customers', 'admin/users.php', 'bi-people'],
    'shipping' => ['Shipping', 'admin/shipping.php', 'bi-truck'],
    'pincodes' => ['Pincodes', 'admin/pincodes.php', 'bi-geo-alt'],
    'slides' => ['Hero slides', 'admin/slides.php', 'bi-images'],
    'blog' => ['Blog', 'admin/blog.php', 'bi-journal-text'],
    'pages' => ['Pages', 'admin/pages.php', 'bi-file-earmark-text'],
    'settings' => ['Settings', 'admin/settings.php', 'bi-gear'],
    'emails' => ['Email outbox', 'admin/email-outbox.php', 'bi-envelope'],
    'audit' => ['Audit logs', 'admin/audit-logs.php', 'bi-shield-check'],
    'maintenance' => ['Maintenance', 'admin/maintenance.php', 'bi-tools'],
];
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= e(($meta['title'] ?? 'Admin') . ' | ' . \ManasFresh\Core\Settings::str('site_name', 'ManasFresh') . ' Admin') ?></title>
  <link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
  <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/css/bootstrap.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head>
<body>
<a class="visually-hidden-focusable position-absolute m-2 p-2 bg-white" href="#main">Skip to content</a>
<?php if (!empty($meta['bare'])): ?>
  <main id="main" class="container py-5"><?php foreach ($flash as $f): ?><div class="alert alert-<?= e($f['type']) ?>" role="alert"><?= e($f['message']) ?></div><?php endforeach; ?><?= $content ?></main>
<?php else: ?>
<div class="container-fluid">
  <div class="row">
    <nav class="col-lg-2 admin-sidebar p-3" aria-label="Admin">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <a class="brand text-decoration-none" href="<?= e(url('admin/')) ?>"><i class="bi bi-flower1" aria-hidden="true"></i> Admin</a>
        <a class="small text-white-50" href="<?= e(url('')) ?>" target="_blank" rel="noopener">View store</a>
      </div>
      <ul class="nav flex-column gap-1">
        <?php foreach ($nav as $k => [$l, $h, $i]): ?>
          <li class="nav-item"><a class="nav-link <?= $active === $k ? 'active' : '' ?>" href="<?= e(url($h)) ?>" <?= $active === $k ? 'aria-current="page"' : '' ?>><i class="bi <?= e($i) ?> me-2" aria-hidden="true"></i><?= e($l) ?></a></li>
        <?php endforeach; ?>
      </ul>
      <hr class="border-secondary">
      <p class="small text-white-50 mb-1"><?= e($admin['name'] ?? '') ?></p>
      <form method="post" action="<?= e(url('admin/logout.php')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-light" type="submit">Sign out</button></form>
    </nav>
    <main id="main" class="col-lg-10 p-4" tabindex="-1">
      <?php if (\ManasFresh\Core\Settings::bool('maintenance_mode')): ?><div class="alert alert-warning py-2">Maintenance mode is ON – the storefront shows a maintenance page to customers.</div><?php endif; ?>
      <?php foreach ($flash as $f): ?><div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show" role="<?= $f['type'] === 'danger' ? 'alert' : 'status' ?>"><?= e($f['message']) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div><?php endforeach; ?>
      <?= $content ?>
    </main>
  </div>
</div>
<?php endif; ?>
<script src="<?= e(asset('vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>" defer></script>
<script src="<?= e(asset('js/admin.js')) ?>" defer></script>
</body>
</html>
