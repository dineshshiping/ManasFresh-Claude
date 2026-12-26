<?php
/** @var array $p formatted product (detail) @var array $related */
?>
<div class="container py-4">
  <nav aria-label="breadcrumb">
    <ol class="breadcrumb small">
      <li class="breadcrumb-item"><a href="<?= e(url('')) ?>">Home</a></li>
      <li class="breadcrumb-item"><a href="<?= e(url('products.php')) ?>">Shop</a></li>
      <?php if ($p['category']): ?><li class="breadcrumb-item"><a href="<?= e(url('products.php', ['category' => $p['category']['slug']])) ?>"><?= e($p['category']['name']) ?></a></li><?php endif; ?>
      <li class="breadcrumb-item active" aria-current="page"><?= e($p['name']) ?></li>
    </ol>
  </nav>
  <div class="row g-4">
    <div class="col-md-6">
      <div id="productImages" class="carousel slide border rounded bg-light" data-bs-ride="false">
        <div class="carousel-inner">
          <?php $imgs = $p['images'] ?: [$p['image']]; foreach ($imgs as $i => $img): ?>
            <div class="carousel-item <?= $i === 0 ? 'active' : '' ?>"><div class="ratio ratio-1x1"><img src="<?= e($img) ?>" class="object-fit-contain" alt="<?= e($p['name']) ?> image <?= $i + 1 ?>"></div></div>
          <?php endforeach; ?>
        </div>
        <?php if (count($imgs) > 1): ?>
          <button class="carousel-control-prev" type="button" data-bs-target="#productImages" data-bs-slide="prev"><span class="carousel-control-prev-icon bg-dark rounded" aria-hidden="true"></span><span class="visually-hidden">Previous image</span></button>
          <button class="carousel-control-next" type="button" data-bs-target="#productImages" data-bs-slide="next"><span class="carousel-control-next-icon bg-dark rounded" aria-hidden="true"></span><span class="visually-hidden">Next image</span></button>
        <?php endif; ?>
      </div>
    </div>
    <div class="col-md-6">
      <h1 class="h3"><?= e($p['name']) ?></h1>
      <?php if ($p['unit_label']): ?><p class="text-muted mb-2"><?= e($p['unit_label']) ?></p><?php endif; ?>
      <p class="fs-3 mb-1">
        <strong><?= e(money($p['effective_price'])) ?></strong>
        <?php if ($p['sale_price'] !== null): ?>
          <del class="fs-6 text-muted ms-2"><span class="visually-hidden">MRP </span><?= e(money($p['price'])) ?></del>
          <span class="badge text-bg-success fs-6 ms-1"><?= (int) $p['discount_percent'] ?>% off</span>
        <?php endif; ?>
      </p>
      <p class="small text-muted">Inclusive of all taxes<?= $p['gst_percent'] !== '0.00' ? ' (GST ' . e(rtrim(rtrim($p['gst_percent'], '0'), '.')) . '%)' : '' ?>. SKU <?= e($p['sku']) ?></p>
      <?php if ($p['in_stock']): ?>
        <p class="text-success fw-semibold"><i class="bi bi-check-circle" aria-hidden="true"></i> In stock<?= $p['low_stock'] ? ' – only ' . (int) $p['stock'] . ' left' : '' ?></p>
        <div class="d-flex gap-2 align-items-end mb-3">
          <div>
            <label for="qty" class="form-label small">Quantity</label>
            <input type="number" id="qty" class="form-control qty-input" min="1" max="<?= (int) $p['max_quantity'] ?>" value="1">
          </div>
          <button type="button" class="btn btn-success btn-lg" data-add-to-cart="<?= (int) $p['id'] ?>" data-qty-input="#qty"><i class="bi bi-basket" aria-hidden="true"></i> Add to cart</button>
        </div>
      <?php else: ?>
        <p class="text-danger fw-semibold">Out of stock</p>
      <?php endif; ?>
      <?php if ($p['short_description']): ?><p><?= e($p['short_description']) ?></p><?php endif; ?>

      <div class="card bg-light border-0 mt-3" data-pincode-check>
        <div class="card-body">
          <h2 class="h6">Check delivery</h2>
          <form class="d-flex gap-2" data-pincode-form novalidate>
            <label class="visually-hidden" for="pin">Pincode</label>
            <input type="text" id="pin" class="form-control" inputmode="numeric" maxlength="6" pattern="[1-9][0-9]{5}" placeholder="Enter 6-digit pincode" aria-describedby="pin-result">
            <button class="btn btn-outline-success" type="submit">Check</button>
          </form>
          <div id="pin-result" class="small mt-2" role="status"></div>
        </div>
      </div>
    </div>
  </div>
  <?php if ($p['description']): ?>
    <section class="mt-5" aria-labelledby="desc-heading">
      <h2 id="desc-heading" class="h5">Description</h2>
      <div class="rich-content"><?= $p['description'] /* sanitized on save */ ?></div>
    </section>
  <?php endif; ?>
  <?php if ($related): ?>
    <section class="mt-5" aria-labelledby="rel-heading">
      <h2 id="rel-heading" class="h5 mb-3">You may also like</h2>
      <div class="row g-3">
        <?php foreach ($related as $p): ?><div class="col-6 col-md-3"><?php require __DIR__ . '/_product-card.php'; ?></div><?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>
</div>
