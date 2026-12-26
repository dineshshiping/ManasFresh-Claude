<?php
/** @var array $slides @var array $featured @var array $categories @var array $posts */
?>
<?php if ($slides): ?>
<section aria-label="Highlights" class="mb-4">
  <div id="heroCarousel" class="carousel slide" data-bs-ride="carousel">
    <?php if (count($slides) > 1): ?>
    <div class="carousel-indicators">
      <?php foreach ($slides as $i => $s): ?>
        <button type="button" data-bs-target="#heroCarousel" data-bs-slide-to="<?= $i ?>" <?= $i === 0 ? 'class="active" aria-current="true"' : '' ?> aria-label="Slide <?= $i + 1 ?>"></button>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div class="carousel-inner">
      <?php foreach ($slides as $i => $s): ?>
        <div class="carousel-item <?= $i === 0 ? 'active' : '' ?>">
          <img src="<?= e($s['image']) ?>" class="d-block w-100 hero-img" alt="<?= e($s['title']) ?>">
          <div class="carousel-caption text-start hero-caption">
            <h2 class="display-6 fw-bold"><?= e($s['title']) ?></h2>
            <?php if ($s['subtitle']): ?><p class="lead"><?= e($s['subtitle']) ?></p><?php endif; ?>
            <?php if ($s['button_text'] && $s['button_link']): ?><a class="btn btn-success btn-lg" href="<?= e($s['button_link']) ?>"><?= e($s['button_text']) ?></a><?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php if (count($slides) > 1): ?>
    <button class="carousel-control-prev" type="button" data-bs-target="#heroCarousel" data-bs-slide="prev"><span class="carousel-control-prev-icon" aria-hidden="true"></span><span class="visually-hidden">Previous</span></button>
    <button class="carousel-control-next" type="button" data-bs-target="#heroCarousel" data-bs-slide="next"><span class="carousel-control-next-icon" aria-hidden="true"></span><span class="visually-hidden">Next</span></button>
    <?php endif; ?>
  </div>
</section>
<?php else: ?>
<section class="hero-fallback py-5 mb-4">
  <div class="container py-4">
    <h1 class="display-5 fw-bold text-success"><?= e($siteName) ?></h1>
    <p class="lead"><?= e($tagline) ?></p>
    <a href="<?= e(url('products.php')) ?>" class="btn btn-success btn-lg">Shop now</a>
  </div>
</section>
<?php endif; ?>

<div class="container">
  <?php if ($categories): ?>
  <section class="mb-5" aria-labelledby="cat-heading">
    <div class="d-flex justify-content-between align-items-end mb-3">
      <h2 id="cat-heading" class="h4 mb-0">Shop by category</h2>
      <a href="<?= e(url('categories.php')) ?>" class="small">All categories</a>
    </div>
    <div class="row g-3">
      <?php foreach (array_slice($categories, 0, 6) as $c): ?>
        <div class="col-6 col-md-4 col-lg-2">
          <a class="card text-center h-100 text-decoration-none category-tile" href="<?= e($c['url']) ?>">
            <?php if ($c['image']): ?><img src="<?= e($c['image']) ?>" alt="" class="card-img-top object-fit-cover category-img" loading="lazy"><?php else: ?><div class="category-img d-flex align-items-center justify-content-center bg-success-subtle"><i class="bi bi-flower2 fs-1 text-success" aria-hidden="true"></i></div><?php endif; ?>
            <div class="card-body p-2"><span class="small fw-semibold text-dark"><?= e($c['name']) ?></span></div>
          </a>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="mb-5" aria-labelledby="feat-heading">
    <div class="d-flex justify-content-between align-items-end mb-3">
      <h2 id="feat-heading" class="h4 mb-0">Featured products</h2>
      <a href="<?= e(url('products.php')) ?>" class="small">View all</a>
    </div>
    <?php if ($featured): ?>
      <div class="row g-3">
        <?php foreach ($featured as $p): ?><div class="col-6 col-md-4 col-lg-3"><?php require __DIR__ . '/_product-card.php'; ?></div><?php endforeach; ?>
      </div>
    <?php else: ?>
      <p class="text-muted">New products are coming soon.</p>
    <?php endif; ?>
  </section>

  <?php if ($posts): ?>
  <section class="mb-5" aria-labelledby="blog-heading">
    <div class="d-flex justify-content-between align-items-end mb-3">
      <h2 id="blog-heading" class="h4 mb-0">From our blog</h2>
      <a href="<?= e(url('blogs.php')) ?>" class="small">All posts</a>
    </div>
    <div class="row g-3">
      <?php foreach ($posts as $b): ?>
        <div class="col-md-4">
          <article class="card h-100">
            <?php if ($b['image']): ?><img src="<?= e($b['image']) ?>" class="card-img-top object-fit-cover blog-thumb" alt="" loading="lazy"><?php endif; ?>
            <div class="card-body">
              <h3 class="h6"><a href="<?= e($b['url']) ?>" class="text-reset"><?= e($b['title']) ?></a></h3>
              <p class="small text-muted mb-0"><?= e($b['excerpt']) ?></p>
            </div>
          </article>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>
</div>
