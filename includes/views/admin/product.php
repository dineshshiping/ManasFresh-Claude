<?php
/** @var ?array $p @var array $categories @var bool $ordered */
use ManasFresh\Core\Url;
use ManasFresh\Http\AdminPage;
$v = static fn(string $k, string $d = '') => (string) AdminPage::old($k, $p[$k] ?? $d);
$imgs = $p ? (json_decode((string) $p['images'], true) ?: []) : [];
?>
<h1 class="h3 mb-3"><?= $p ? 'Edit product' : 'New product' ?></h1>
<form method="post" enctype="multipart/form-data" class="card card-body mb-4" novalidate>
  <?= csrf_field() ?><input type="hidden" name="action" value="save">
  <div class="row g-3">
    <div class="col-md-8"><label class="form-label" for="name">Name</label><input class="form-control" id="name" name="name" maxlength="190" required value="<?= e($v('name')) ?>"></div>
    <div class="col-md-4"><label class="form-label" for="sku">SKU</label><input class="form-control mono" id="sku" name="sku" maxlength="80" required value="<?= e($v('sku')) ?>"></div>
    <div class="col-md-6"><label class="form-label" for="slug">Slug (URL)</label><input class="form-control" id="slug" name="slug" maxlength="190" value="<?= e($v('slug')) ?>" placeholder="auto from name"></div>
    <div class="col-md-3"><label class="form-label" for="category_id">Category</label><select class="form-select" id="category_id" name="category_id"><option value="">None</option><?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $v('category_id') === (string) $c['id'] ? 'selected' : '' ?>><?= $c['parent_id'] ? '— ' : '' ?><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label" for="unit_label">Unit label</label><input class="form-control" id="unit_label" name="unit_label" maxlength="40" value="<?= e($v('unit_label')) ?>" placeholder="500 g"></div>
    <div class="col-12"><label class="form-label" for="short_description">Short description</label><input class="form-control" id="short_description" name="short_description" maxlength="500" value="<?= e($v('short_description')) ?>"></div>
    <div class="col-12"><label class="form-label" for="description">Description (HTML: p, strong, em, ul, ol, li, h2–h4, blockquote, a, img from uploads)</label><textarea class="form-control mono" id="description" name="description" rows="6"><?= e($v('description')) ?></textarea></div>
    <div class="col-md-3"><label class="form-label" for="price">Price / MRP (₹, incl. GST)</label><input class="form-control" id="price" name="price" inputmode="decimal" required value="<?= e($v('price', '0.00')) ?>"></div>
    <div class="col-md-3"><label class="form-label" for="sale_price">Sale price (₹, optional)</label><input class="form-control" id="sale_price" name="sale_price" inputmode="decimal" value="<?= e($v('sale_price')) ?>"></div>
    <div class="col-md-3"><label class="form-label" for="gst_percent">GST %</label><select class="form-select" id="gst_percent" name="gst_percent"><?php foreach (['0', '0.25', '3', '5', '12', '18', '28', '40'] as $g): $gv = number_format((float) $g, 2, '.', ''); ?><option value="<?= e($g) ?>" <?= $v('gst_percent', '0.00') === $gv || $v('gst_percent') === $g ? 'selected' : '' ?>><?= e($g) ?>%</option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label" for="hsn_code">HSN (4/6/8 digits)</label><input class="form-control" id="hsn_code" name="hsn_code" maxlength="8" inputmode="numeric" value="<?= e($v('hsn_code')) ?>"></div>
    <div class="col-md-2"><label class="form-label" for="stock">Stock</label><input class="form-control" id="stock" name="stock" inputmode="numeric" value="<?= e($v('stock', '0')) ?>" <?= $p ? 'readonly aria-describedby="stock-help"' : '' ?>><?php if ($p): ?><div id="stock-help" class="form-text">Use “Adjust stock” below (audited).</div><?php endif; ?></div>
    <div class="col-md-2"><label class="form-label" for="weight">Weight (kg)</label><input class="form-control" id="weight" name="weight" inputmode="decimal" value="<?= e($v('weight', '0')) ?>"></div>
    <div class="col-md-2"><label class="form-label" for="length">Length (cm)</label><input class="form-control" id="length" name="length" inputmode="decimal" value="<?= e($v('length', '0')) ?>"></div>
    <div class="col-md-2"><label class="form-label" for="width">Width (cm)</label><input class="form-control" id="width" name="width" inputmode="decimal" value="<?= e($v('width', '0')) ?>"></div>
    <div class="col-md-2"><label class="form-label" for="height">Height (cm)</label><input class="form-control" id="height" name="height" inputmode="decimal" value="<?= e($v('height', '0')) ?>"></div>
    <div class="col-md-2"><label class="form-label" for="status">Status</label><select class="form-select" id="status" name="status"><?php foreach (['draft', 'active', 'inactive'] as $s): ?><option <?= $v('status', 'draft') === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></div>
    <div class="col-md-12 form-check ms-2"><input type="hidden" name="is_featured" value="0"><input class="form-check-input" type="checkbox" id="is_featured" name="is_featured" value="1" <?= $v('is_featured') === '1' ? 'checked' : '' ?>><label class="form-check-label" for="is_featured">Featured on the home page</label></div>
    <div class="col-12">
      <fieldset><legend class="form-label">Images (max 8, the first is the main image; JPEG/PNG/WebP up to 5 MB, 4000×4000 px)</legend>
        <div class="d-flex flex-wrap gap-3 mb-2">
          <?php foreach ($imgs as $i => $img): ?>
            <div class="border rounded p-2 text-center">
              <img src="<?= e(Url::upload('products', $img)) ?>" class="img-thumb d-block mx-auto mb-1" alt="Image <?= $i + 1 ?>">
              <div class="form-check small"><input class="form-check-input" type="radio" name="main_image" value="<?= e($img) ?>" id="main<?= $i ?>" <?= $i === 0 ? 'checked' : '' ?>><label class="form-check-label" for="main<?= $i ?>">Main</label></div>
              <div class="form-check small"><input class="form-check-input" type="checkbox" name="remove_images[]" value="<?= e($img) ?>" id="rm<?= $i ?>"><label class="form-check-label" for="rm<?= $i ?>">Remove</label></div>
            </div>
          <?php endforeach; ?>
        </div>
        <label class="visually-hidden" for="images">Add images</label>
        <input class="form-control" type="file" id="images" name="images[]" accept="image/jpeg,image/png,image/webp" multiple>
      </fieldset>
    </div>
  </div>
  <div class="mt-3"><button class="btn btn-success" type="submit">Save product</button> <a class="btn btn-link" href="<?= e(url('admin/products.php')) ?>">Back</a>
  <?php if ($p): ?><a class="btn btn-link" href="<?= e(url('product.php', ['slug' => $p['slug']])) ?>" target="_blank" rel="noopener">View in store</a><?php endif; ?></div>
</form>
<?php if ($p): ?>
<div class="row g-3">
  <div class="col-md-6"><form method="post" class="card card-body"><?= csrf_field() ?><input type="hidden" name="action" value="stock">
    <h2 class="h6">Adjust stock (current <?= (int) $p['stock'] ?>)</h2>
    <div class="row g-2"><div class="col-4"><label class="form-label small" for="delta">Change (+/-)</label><input class="form-control" id="delta" name="delta" inputmode="numeric" required placeholder="+10"></div>
    <div class="col-8"><label class="form-label small" for="reason">Reason</label><input class="form-control" id="reason" name="reason" maxlength="255" required placeholder="New batch received"></div></div>
    <button class="btn btn-outline-success btn-sm mt-2" type="submit">Apply</button>
  </form></div>
  <div class="col-md-6"><form method="post" class="card card-body"><?= csrf_field() ?><input type="hidden" name="action" value="delete">
    <h2 class="h6">Delete</h2>
    <?php if ($ordered): ?><p class="small text-muted mb-0">This product has been ordered, so it cannot be deleted. Set its status to inactive instead.</p>
    <?php else: ?><button class="btn btn-outline-danger btn-sm" type="submit" data-confirm="Delete this product permanently?">Delete product</button><?php endif; ?>
  </form></div>
</div>
<?php endif; ?>
