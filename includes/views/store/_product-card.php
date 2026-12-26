<?php
/** @var array $p formatted product */
?>
<div class="card h-100 product-card shadow-sm">
  <a href="<?= e($p['url']) ?>" class="ratio ratio-1x1 bg-light d-block">
    <img src="<?= e($p['image']) ?>" alt="<?= e($p['name']) ?>" class="object-fit-cover rounded-top" loading="lazy">
  </a>
  <div class="card-body d-flex flex-column">
    <h3 class="h6 card-title mb-1"><a class="text-reset text-decoration-none stretched-link-sm" href="<?= e($p['url']) ?>"><?= e($p['name']) ?></a></h3>
    <?php if ($p['unit_label']): ?><p class="small text-muted mb-2"><?= e($p['unit_label']) ?></p><?php endif; ?>
    <div class="mt-auto">
      <p class="mb-2">
        <span class="fw-bold"><?= e(money($p['effective_price'])) ?></span>
        <?php if ($p['sale_price'] !== null): ?>
          <del class="text-muted small ms-1" aria-label="MRP"><?= e(money($p['price'])) ?></del>
          <span class="badge text-bg-success ms-1"><?= (int) $p['discount_percent'] ?>% off</span>
        <?php endif; ?>
      </p>
      <?php if ($p['in_stock']): ?>
        <button type="button" class="btn btn-sm btn-success w-100" data-add-to-cart="<?= (int) $p['id'] ?>" data-qty="1"><i class="bi bi-basket" aria-hidden="true"></i> Add to cart</button>
      <?php else: ?>
        <button type="button" class="btn btn-sm btn-outline-secondary w-100" disabled>Out of stock</button>
      <?php endif; ?>
    </div>
  </div>
</div>
