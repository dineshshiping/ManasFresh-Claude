<?php
/**
 * @var array $list  result of Catalog::listProducts (or null on validation error)
 * @var array $filters raw GET values
 * @var array $categories formatted
 * @var ?array $error ApiException data
 * @var ?array $category
 */
$sorts = ['newest' => 'Newest', 'popular' => 'Popular', 'price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low', 'name_asc' => 'Name A–Z'];
$f = static fn(string $k) => is_string($filters[$k] ?? null) ? $filters[$k] : '';
?>
<div class="container py-4">
  <div class="row g-4">
    <aside class="col-lg-3" aria-label="Filters">
      <form method="get" action="<?= e(url('products.php')) ?>" class="card card-body" novalidate>
        <h2 class="h6">Filter</h2>
        <div class="mb-3">
          <label for="f-q" class="form-label small">Search</label>
          <input type="search" class="form-control form-control-sm" id="f-q" name="q" value="<?= e($f('q')) ?>" maxlength="100">
        </div>
        <div class="mb-3">
          <label for="f-cat" class="form-label small">Category</label>
          <select class="form-select form-select-sm" id="f-cat" name="category">
            <option value="">All</option>
            <?php foreach ($categories as $c): ?>
              <option value="<?= e($c['slug']) ?>" <?= $f('category') === $c['slug'] ? 'selected' : '' ?>><?= $c['parent_id'] ? '— ' : '' ?><?= e($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <fieldset class="mb-3">
          <legend class="form-label small">Price (₹)</legend>
          <div class="input-group input-group-sm">
            <input type="text" inputmode="decimal" class="form-control <?= isset($error['errors']['min_price']) ? 'is-invalid' : '' ?>" name="min_price" placeholder="Min" aria-label="Minimum price" value="<?= e($f('min_price')) ?>" <?= isset($error['errors']['min_price']) ? 'aria-describedby="err-min"' : '' ?>>
            <input type="text" inputmode="decimal" class="form-control <?= isset($error['errors']['max_price']) ? 'is-invalid' : '' ?>" name="max_price" placeholder="Max" aria-label="Maximum price" value="<?= e($f('max_price')) ?>" <?= isset($error['errors']['max_price']) ? 'aria-describedby="err-max"' : '' ?>>
          </div>
          <?php if (isset($error['errors']['min_price'])): ?><div id="err-min" class="invalid-feedback d-block"><?= e($error['errors']['min_price']) ?></div><?php endif; ?>
          <?php if (isset($error['errors']['max_price'])): ?><div id="err-max" class="invalid-feedback d-block"><?= e($error['errors']['max_price']) ?></div><?php endif; ?>
        </fieldset>
        <div class="form-check mb-3">
          <input class="form-check-input" type="checkbox" id="f-stock" name="in_stock" value="1" <?= $f('in_stock') === '1' ? 'checked' : '' ?>>
          <label class="form-check-label small" for="f-stock">In stock only</label>
        </div>
        <input type="hidden" name="sort" value="<?= e($f('sort') ?: 'newest') ?>">
        <button class="btn btn-success btn-sm" type="submit">Apply</button>
        <a class="btn btn-link btn-sm" href="<?= e(url('products.php')) ?>">Clear</a>
      </form>
    </aside>
    <section class="col-lg-9" aria-labelledby="list-heading">
      <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h1 id="list-heading" class="h4 mb-0"><?= e($category['name'] ?? ($f('q') !== '' ? 'Results for “' . $f('q') . '”' : 'All products')) ?></h1>
        <form method="get" class="d-flex align-items-center gap-2">
          <?php foreach (['q', 'category', 'min_price', 'max_price', 'in_stock'] as $k): if ($f($k) !== ''): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($f($k)) ?>"><?php endif; endforeach; ?>
          <label for="sort" class="small text-muted">Sort</label>
          <select id="sort" name="sort" class="form-select form-select-sm w-auto" data-autosubmit>
            <?php foreach ($sorts as $k => $l): ?><option value="<?= e($k) ?>" <?= ($f('sort') ?: 'newest') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
          </select>
          <noscript><button class="btn btn-sm btn-outline-success">Go</button></noscript>
        </form>
      </div>
      <?php if ($error): ?>
        <div class="alert alert-warning" role="alert"><strong><?= e($error['message']) ?></strong>
          <?php if ($error['errors']): ?><ul class="mb-0"><?php foreach ($error['errors'] as $k => $m): ?><li><?= e(str_replace('_', ' ', (string) $k)) ?>: <?= e($m) ?></li><?php endforeach; ?></ul><?php endif; ?>
        </div>
      <?php elseif (!$list['items']): ?>
        <p class="text-muted">No products match your filters.</p>
      <?php else: ?>
        <p class="small text-muted"><?= (int) $list['total'] ?> product(s)</p>
        <div class="row g-3">
          <?php foreach ($list['items'] as $p): ?><div class="col-6 col-md-4"><?php require __DIR__ . '/_product-card.php'; ?></div><?php endforeach; ?>
        </div>
        <?php if ($list['total_pages'] > 1): ?>
          <nav class="mt-4" aria-label="Pages">
            <ul class="pagination justify-content-center flex-wrap">
              <?php for ($i = 1; $i <= $list['total_pages']; $i++): $q = array_filter(['q' => $f('q'), 'category' => $f('category'), 'min_price' => $f('min_price'), 'max_price' => $f('max_price'), 'in_stock' => $f('in_stock'), 'sort' => $f('sort'), 'page' => $i]); ?>
                <li class="page-item <?= $i === $list['page'] ? 'active' : '' ?>"><a class="page-link" href="<?= e(url('products.php', $q)) ?>" <?= $i === $list['page'] ? 'aria-current="page"' : '' ?>><?= $i ?></a></li>
              <?php endfor; ?>
            </ul>
          </nav>
        <?php endif; ?>
      <?php endif; ?>
    </section>
  </div>
</div>
