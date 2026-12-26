<?php /** @var array $rows @var ?array $edit */ use ManasFresh\Core\Url; ?>
<h1 class="h3 mb-3">Hero slides</h1>
<div class="row g-3">
  <div class="col-lg-7"><table class="table table-sm bg-white align-middle"><thead><tr><th></th><th>Title</th><th>Link</th><th class="num">Order</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $s): ?>
      <tr><td><img class="img-thumb" src="<?= e(Url::upload('slides', $s['image'])) ?>" alt=""></td><td><?= e($s['title']) ?><div class="small text-muted"><?= e($s['subtitle']) ?></div></td><td class="small"><?= e($s['button_text']) ?> <span class="mono"><?= e($s['button_link']) ?></span></td><td class="num"><?= (int) $s['display_order'] ?></td><td><?= e($s['status']) ?></td>
      <td class="text-end"><a class="btn btn-sm btn-outline-success" href="<?= e(url('admin/slides.php', ['edit' => $s['id']])) ?>">Edit</a>
        <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $s['id'] ?>"><button class="btn btn-sm btn-outline-danger" data-confirm="Delete this slide?">Delete</button></form></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="text-muted">No slides. The home page shows a simple banner.</td></tr><?php endif; ?>
  </tbody></table></div>
  <div class="col-lg-5"><form method="post" enctype="multipart/form-data" class="card card-body" novalidate><?= csrf_field() ?>
    <h2 class="h6"><?= $edit ? 'Edit slide' : 'New slide' ?></h2><input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
    <label class="form-label small" for="s-title">Title</label><input class="form-control mb-2" id="s-title" name="title" maxlength="190" required value="<?= e($edit['title'] ?? '') ?>">
    <label class="form-label small" for="s-sub">Subtitle</label><input class="form-control mb-2" id="s-sub" name="subtitle" maxlength="500" value="<?= e($edit['subtitle'] ?? '') ?>">
    <div class="row g-2"><div class="col"><label class="form-label small" for="s-bt">Button text</label><input class="form-control" id="s-bt" name="button_text" maxlength="80" value="<?= e($edit['button_text'] ?? '') ?>"></div>
    <div class="col"><label class="form-label small" for="s-bl">Button link (same site)</label><input class="form-control" id="s-bl" name="button_link" maxlength="255" value="<?= e($edit['button_link'] ?? '') ?>" placeholder="products.php"></div></div>
    <div class="row g-2 mt-1"><div class="col"><label class="form-label small" for="s-o">Order</label><input class="form-control" id="s-o" name="display_order" inputmode="numeric" value="<?= (int) ($edit['display_order'] ?? 0) ?>"></div>
    <div class="col"><label class="form-label small" for="s-st">Status</label><select class="form-select" id="s-st" name="status"><?php foreach (['active', 'inactive'] as $st): ?><option <?= ($edit['status'] ?? 'active') === $st ? 'selected' : '' ?>><?= $st ?></option><?php endforeach; ?></select></div></div>
    <label class="form-label small mt-2" for="s-img">Image (wide, e.g. 1600×600)</label><input class="form-control mb-3" type="file" id="s-img" name="image" accept="image/jpeg,image/png,image/webp" <?= $edit ? '' : 'required' ?>>
    <button class="btn btn-success" type="submit">Save</button>
  </form></div>
</div>
