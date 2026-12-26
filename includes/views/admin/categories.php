<?php /** @var array $rows @var ?array $edit */
use ManasFresh\Core\Url;
$parents = array_filter($rows, static fn($c) => $c['parent_id'] === null);
?>
<h1 class="h3 mb-3">Categories</h1>
<div class="row g-3">
  <div class="col-lg-7"><div class="table-responsive"><table class="table table-sm bg-white align-middle">
    <thead><tr><th></th><th>Name</th><th>Slug</th><th>Parent</th><th class="num">Order</th><th>Status</th><th class="num">Active products</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $c): ?>
      <tr><td><?php if ($c['image']): ?><img class="img-thumb" src="<?= e(Url::upload('categories', $c['image'])) ?>" alt=""><?php endif; ?></td>
        <td><?= $c['parent_id'] ? '— ' : '' ?><?= e($c['name']) ?></td><td class="mono"><?= e($c['slug']) ?></td>
        <td><?php foreach ($rows as $pp) { if ((int) $pp['id'] === (int) $c['parent_id']) { echo e($pp['name']); } } ?></td>
        <td class="num"><?= (int) $c['display_order'] ?></td><td><?= e($c['status']) ?></td><td class="num"><?= (int) $c['product_count'] ?></td>
        <td class="text-end"><a class="btn btn-sm btn-outline-success" href="<?= e(url('admin/categories.php', ['edit' => $c['id']])) ?>">Edit</a>
          <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="btn btn-sm btn-outline-danger" data-confirm="Delete this category?">Delete</button></form></td></tr>
    <?php endforeach; ?>
    </tbody></table></div></div>
  <div class="col-lg-5">
    <form method="post" enctype="multipart/form-data" class="card card-body" novalidate><?= csrf_field() ?>
      <h2 class="h6"><?= $edit ? 'Edit ' . e($edit['name']) : 'New category' ?></h2>
      <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
      <label class="form-label small" for="c-name">Name</label><input class="form-control mb-2" id="c-name" name="name" maxlength="150" required value="<?= e($edit['name'] ?? '') ?>">
      <label class="form-label small" for="c-slug">Slug</label><input class="form-control mb-2" id="c-slug" name="slug" maxlength="190" value="<?= e($edit['slug'] ?? '') ?>" placeholder="auto">
      <label class="form-label small" for="c-parent">Parent (one level)</label><select class="form-select mb-2" id="c-parent" name="parent_id"><option value="">None (top level)</option><?php foreach ($parents as $pp): if ($edit && (int) $pp['id'] === (int) $edit['id']) { continue; } ?><option value="<?= (int) $pp['id'] ?>" <?= (int) ($edit['parent_id'] ?? 0) === (int) $pp['id'] ? 'selected' : '' ?>><?= e($pp['name']) ?></option><?php endforeach; ?></select>
      <label class="form-label small" for="c-desc">Description</label><textarea class="form-control mb-2" id="c-desc" name="description" rows="2" maxlength="2000"><?= e($edit['description'] ?? '') ?></textarea>
      <div class="row g-2"><div class="col"><label class="form-label small" for="c-order">Display order</label><input class="form-control" id="c-order" name="display_order" inputmode="numeric" value="<?= (int) ($edit['display_order'] ?? 0) ?>"></div>
      <div class="col"><label class="form-label small" for="c-status">Status</label><select class="form-select" id="c-status" name="status"><?php foreach (['active', 'inactive'] as $s): ?><option <?= ($edit['status'] ?? 'active') === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></div></div>
      <label class="form-label small mt-2" for="c-img">Image</label><input class="form-control mb-3" type="file" id="c-img" name="image" accept="image/jpeg,image/png,image/webp">
      <button class="btn btn-success" type="submit">Save</button><?php if ($edit): ?> <a class="btn btn-link" href="<?= e(url('admin/categories.php')) ?>">New instead</a><?php endif; ?>
    </form>
  </div>
</div>
