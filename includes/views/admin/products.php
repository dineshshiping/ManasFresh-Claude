<?php /** @var array $rows @var string $q @var string $status @var int $page @var int $pages */ ?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">Products</h1>
  <a class="btn btn-success" href="<?= e(url('admin/product.php')) ?>"><i class="bi bi-plus" aria-hidden="true"></i> New product</a>
</div>
<form class="row g-2 mb-3" method="get">
  <div class="col-md-4"><label class="visually-hidden" for="q">Search</label><input class="form-control form-control-sm" id="q" name="q" value="<?= e($q) ?>" placeholder="Name or SKU"></div>
  <div class="col-md-2"><label class="visually-hidden" for="st">Status</label><select class="form-select form-select-sm" id="st" name="status" data-autosubmit><option value="">Any status</option><?php foreach (['active', 'inactive', 'draft'] as $s): ?><option <?= $status === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></div>
  <div class="col-auto"><button class="btn btn-sm btn-outline-success">Search</button> <a class="btn btn-sm btn-link" href="<?= e(url('admin/products.php', ['low' => '1'])) ?>">Low stock</a></div>
</form>
<div class="table-responsive"><table class="table table-sm table-hover bg-white align-middle">
  <thead><tr><th></th><th>Name</th><th>SKU</th><th>Category</th><th class="num">Price</th><th class="num">Stock</th><th>Status</th><th class="num">Sold</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $p): $imgs = json_decode((string) $p['images'], true) ?: []; ?>
    <tr>
      <td><img class="img-thumb" src="<?= e(\ManasFresh\Core\Url::upload('products', $imgs[0] ?? null)) ?>" alt=""></td>
      <td><a href="<?= e(url('admin/product.php', ['id' => $p['id']])) ?>"><?= e($p['name']) ?></a><?= (int) $p['is_featured'] ? ' <span class="badge text-bg-warning">featured</span>' : '' ?></td>
      <td class="mono"><?= e($p['sku']) ?></td>
      <td><?= e($p['category_name']) ?></td>
      <td class="num"><?= e(money($p['sale_price'] ?? $p['price'])) ?><?= $p['sale_price'] !== null ? '<div class="small text-muted"><del>' . e(money($p['price'])) . '</del></div>' : '' ?></td>
      <td class="num <?= (int) $p['stock'] <= \ManasFresh\Core\Settings::int('low_stock_threshold', 5) ? 'text-danger fw-bold' : '' ?>"><?= (int) $p['stock'] ?></td>
      <td><?= e($p['status']) ?></td>
      <td class="num"><?= (int) $p['sold_count'] ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="8" class="text-muted">No products.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?php $path = 'admin/products.php'; $query = array_filter(['q' => $q, 'status' => $status]); require __DIR__ . '/_pager.php'; ?>
