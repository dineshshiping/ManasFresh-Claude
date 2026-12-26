<?php /** @var array $info */ ?>
<div class="container py-4">
  <div class="mx-auto article-width">
    <h1 class="h2 mb-4">Contact us</h1>
    <div class="row g-4">
      <div class="col-md-6">
        <h2 class="h5">Customer care</h2>
        <ul class="list-unstyled">
          <?php if ($info['address']): ?><li class="mb-2"><i class="bi bi-geo-alt text-success" aria-hidden="true"></i> <?= e($info['address']) ?></li><?php endif; ?>
          <?php if ($info['phone']): ?><li class="mb-2"><i class="bi bi-telephone text-success" aria-hidden="true"></i> <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $info['phone'])) ?>"><?= e($info['phone']) ?></a></li><?php endif; ?>
          <?php if ($info['email']): ?><li class="mb-2"><i class="bi bi-envelope text-success" aria-hidden="true"></i> <a href="mailto:<?= e($info['email']) ?>"><?= e($info['email']) ?></a></li><?php endif; ?>
        </ul>
      </div>
      <div class="col-md-6">
        <h2 class="h5">Seller</h2>
        <p class="mb-1"><?= e($info['seller_legal_name']) ?></p>
        <p class="small text-muted mb-1"><?= e($info['seller_address']) ?></p>
        <?php if ($info['seller_gstin']): ?><p class="small mb-0">GSTIN: <?= e($info['seller_gstin']) ?></p><?php endif; ?>
        <p class="small mt-3"><a href="<?= e(url('page.php', ['slug' => 'grievance'])) ?>">Grievance Officer details</a></p>
      </div>
    </div>
  </div>
</div>
