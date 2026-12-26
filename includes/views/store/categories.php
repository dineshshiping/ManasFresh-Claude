<?php
/** @var array $categories formatted */
$parents = array_filter($categories, static fn($c) => $c['parent_id'] === null);
?>
<div class="container py-4">
  <h1 class="h3 mb-4">Categories</h1>
  <?php if (!$categories): ?><p class="text-muted">No categories yet.</p><?php endif; ?>
  <div class="row g-3">
    <?php foreach ($parents as $c): ?>
      <div class="col-sm-6 col-lg-4">
        <div class="card h-100">
          <?php if ($c['image']): ?><img src="<?= e($c['image']) ?>" class="card-img-top object-fit-cover category-banner" alt="" loading="lazy"><?php endif; ?>
          <div class="card-body">
            <h2 class="h5"><a href="<?= e($c['url']) ?>"><?= e($c['name']) ?></a> <span class="badge text-bg-light"><?= (int) $c['product_count'] ?></span></h2>
            <?php if ($c['description']): ?><p class="small text-muted"><?= e($c['description']) ?></p><?php endif; ?>
            <?php $kids = array_filter($categories, static fn($k) => $k['parent_id'] === $c['id']); ?>
            <?php if ($kids): ?>
              <ul class="list-inline mb-0">
                <?php foreach ($kids as $k): ?><li class="list-inline-item"><a class="badge text-bg-success-subtle text-success-emphasis text-decoration-none" href="<?= e($k['url']) ?>"><?= e($k['name']) ?></a></li><?php endforeach; ?>
              </ul>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>
