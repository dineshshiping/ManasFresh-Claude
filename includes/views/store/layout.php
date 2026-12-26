<?php
/**
 * Storefront layout.
 * @var string $content
 * @var array $meta
 * @var array $site
 * @var ?array $user
 * @var int $cartCount
 * @var array $config
 */

use ManasFresh\Core\Url;

$title = isset($meta['title']) ? $meta['title'] . ' | ' . $site['name'] : $site['name'] . ($site['tagline'] ? ' – ' . $site['tagline'] : '');
$canonical = $meta['canonical'] ?? null;
$pageId = $meta['page'] ?? '';
$bare = !empty($meta['bare']);
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?></title>
  <?php if (!empty($meta['description'])): ?><meta name="description" content="<?= e(mb_substr($meta['description'], 0, 300)) ?>"><?php endif; ?>
  <?php if ($canonical): ?><link rel="canonical" href="<?= e($canonical) ?>"><?php endif; ?>
  <?php if (!empty($meta['noindex'])): ?><meta name="robots" content="noindex, nofollow"><?php endif; ?>
  <meta property="og:site_name" content="<?= e($site['name']) ?>">
  <meta property="og:title" content="<?= e($meta['title'] ?? $site['name']) ?>">
  <?php if (!empty($meta['image'])): ?><meta property="og:image" content="<?= e($meta['image']) ?>"><?php endif; ?>
  <meta name="theme-color" content="#2f7d32">
  <link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
  <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/css/bootstrap.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/store.css')) ?>">
  <?php if (!empty($meta['jsonld'])): ?>
  <script type="application/ld+json"><?= json_script($meta['jsonld']) ?></script>
  <?php endif; ?>
  <script type="application/json" id="mf-config"><?= json_script($config) ?></script>
</head>
<body data-page="<?= e($pageId) ?>">
<a class="visually-hidden-focusable skip-link" href="#main">Skip to main content</a>
<?php if ($site['maintenance']): ?>
  <div class="alert alert-warning rounded-0 mb-0 py-1 text-center small" role="status">Maintenance mode is on. Only signed-in admins can see the store.</div>
<?php endif; ?>
<?php if (!$bare): ?>
<header class="site-header border-bottom bg-white sticky-top">
  <nav class="navbar navbar-expand-lg" aria-label="Main">
    <div class="container">
      <a class="navbar-brand fw-bold text-success d-flex align-items-center gap-2" href="<?= e(url('')) ?>">
        <i class="bi bi-flower1" aria-hidden="true"></i><span><?= e($site['name']) ?></span>
      </a>
      <div class="d-flex align-items-center gap-2 order-lg-3">
        <a class="btn btn-outline-success position-relative" href="<?= e(url('cart.php')) ?>" aria-label="Cart, <?= (int) $cartCount ?> items">
          <i class="bi bi-basket" aria-hidden="true"></i>
          <span class="badge rounded-pill bg-success position-absolute top-0 start-100 translate-middle" data-cart-count><?= (int) $cartCount ?></span>
        </a>
        <?php if ($user): ?>
          <div class="dropdown">
            <button class="btn btn-success dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
              <i class="bi bi-person-circle" aria-hidden="true"></i> <span class="d-none d-sm-inline"><?= e($user['name'] ?: 'Account') ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
              <li><a class="dropdown-item" href="<?= e(url('user/orders.php')) ?>">My orders</a></li>
              <li><a class="dropdown-item" href="<?= e(url('user/wallet.php')) ?>">Wallet</a></li>
              <li><a class="dropdown-item" href="<?= e(url('user/addresses.php')) ?>">Addresses</a></li>
              <li><a class="dropdown-item" href="<?= e(url('user/profile.php')) ?>">Profile</a></li>
              <li><hr class="dropdown-divider"></li>
              <li><button class="dropdown-item" type="button" data-action="logout">Sign out</button></li>
            </ul>
          </div>
        <?php else: ?>
          <a class="btn btn-success" href="<?= e(url('login.php', ['next' => Url::current()])) ?>"><i class="bi bi-person" aria-hidden="true"></i> Sign in</a>
        <?php endif; ?>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
          <span class="navbar-toggler-icon"></span>
        </button>
      </div>
      <div class="collapse navbar-collapse order-lg-2" id="mainNav">
        <ul class="navbar-nav me-auto">
          <li class="nav-item"><a class="nav-link" href="<?= e(url('products.php')) ?>">Shop</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= e(url('categories.php')) ?>">Categories</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= e(url('blogs.php')) ?>">Blog</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= e(url('about.php')) ?>">About</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= e(url('contact.php')) ?>">Contact</a></li>
        </ul>
        <form class="d-flex my-2 my-lg-0 me-lg-3" role="search" action="<?= e(url('products.php')) ?>" method="get">
          <label class="visually-hidden" for="site-search">Search products</label>
          <input class="form-control" type="search" id="site-search" name="q" placeholder="Search organic products" maxlength="100" value="<?= e(is_string($_GET['q'] ?? null) ? $_GET['q'] : '') ?>">
        </form>
      </div>
    </div>
  </nav>
</header>
<?php endif; ?>

<main id="main" tabindex="-1">
  <div class="container" aria-live="polite" id="mf-toast-area"></div>
  <?= $content ?>
</main>

<?php if (!$bare): ?>
<footer class="site-footer bg-dark text-light mt-5 pt-5 pb-3">
  <div class="container">
    <div class="row g-4">
      <div class="col-md-4">
        <h2 class="h5 text-white"><?= e($site['name']) ?></h2>
        <p class="small text-white-50"><?= e($site['tagline']) ?></p>
        <?php if ($site['address']): ?><p class="small mb-1"><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= e($site['address']) ?></p><?php endif; ?>
        <?php if ($site['phone']): ?><p class="small mb-1"><i class="bi bi-telephone" aria-hidden="true"></i> <?= e($site['phone']) ?></p><?php endif; ?>
        <?php if ($site['email']): ?><p class="small mb-1"><i class="bi bi-envelope" aria-hidden="true"></i> <?= e($site['email']) ?></p><?php endif; ?>
      </div>
      <div class="col-6 col-md-2">
        <h2 class="h6 text-white">Shop</h2>
        <ul class="list-unstyled small">
          <li><a href="<?= e(url('products.php')) ?>">All products</a></li>
          <li><a href="<?= e(url('categories.php')) ?>">Categories</a></li>
          <li><a href="<?= e(url('blogs.php')) ?>">Blog</a></li>
          <li><a href="<?= e(url('about.php')) ?>">About us</a></li>
        </ul>
      </div>
      <div class="col-6 col-md-3">
        <h2 class="h6 text-white">Policies</h2>
        <ul class="list-unstyled small">
          <li><a href="<?= e(url('page.php', ['slug' => 'terms'])) ?>">Terms &amp; Conditions</a></li>
          <li><a href="<?= e(url('page.php', ['slug' => 'privacy'])) ?>">Privacy Policy</a></li>
          <li><a href="<?= e(url('page.php', ['slug' => 'refund'])) ?>">Cancellation &amp; Refund</a></li>
          <li><a href="<?= e(url('page.php', ['slug' => 'shipping'])) ?>">Shipping Policy</a></li>
          <li><a href="<?= e(url('page.php', ['slug' => 'grievance'])) ?>">Grievance Redressal</a></li>
          <li><a href="<?= e(url('page.php', ['slug' => 'account-deletion'])) ?>">Account Deletion</a></li>
        </ul>
      </div>
      <div class="col-md-3">
        <h2 class="h6 text-white">Grievance Officer</h2>
        <p class="small mb-1"><?= e($site['grievance_name'] ?: '—') ?></p>
        <?php if ($site['grievance_email']): ?><p class="small mb-1"><?= e($site['grievance_email']) ?></p><?php endif; ?>
        <?php if ($site['grievance_phone']): ?><p class="small mb-1"><?= e($site['grievance_phone']) ?></p><?php endif; ?>
      </div>
    </div>
    <hr class="border-secondary">
    <p class="small text-white-50 mb-1">
      Sold by <strong class="text-white"><?= e($site['seller_legal_name'] ?: $site['name']) ?></strong><?php if ($site['seller_address']): ?>, <?= e($site['seller_address']) ?><?php endif; ?><?php if ($site['seller_gstin']): ?> · GSTIN <?= e($site['seller_gstin']) ?><?php endif; ?>.
      All prices are in ₹ and include GST.
    </p>
    <p class="small text-white-50 mb-0">&copy; <?= date('Y') ?> <?= e($site['name']) ?></p>
  </div>
</footer>
<?php endif; ?>
<script src="<?= e(asset('vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>" defer></script>
<script src="<?= e(asset('vendor/qrcode-generator/qrcode.js')) ?>" defer></script>
<script src="<?= e(asset('js/api-client.js')) ?>" defer></script>
<script src="<?= e(asset('js/store.js')) ?>" defer></script>
</body>
</html>
