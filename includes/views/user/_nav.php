<?php /** @var string $active */
$items = ['orders' => ['Orders', 'user/orders.php', 'bi-bag'], 'wallet' => ['Wallet', 'user/wallet.php', 'bi-wallet2'], 'addresses' => ['Addresses', 'user/addresses.php', 'bi-geo-alt'], 'profile' => ['Profile & security', 'user/profile.php', 'bi-person']];
?>
<nav class="list-group mb-4" aria-label="Account">
  <?php foreach ($items as $k => [$label, $href, $icon]): ?>
    <a href="<?= e(url($href)) ?>" class="list-group-item list-group-item-action <?= $active === $k ? 'active' : '' ?>" <?= $active === $k ? 'aria-current="page"' : '' ?>><i class="bi <?= e($icon) ?> me-2" aria-hidden="true"></i><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>
