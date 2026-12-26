<?php /** @var array $list */ ?>
<div class="container py-4">
  <h1 class="h3 mb-4">Blog</h1>
  <?php if (!$list['items']): ?><p class="text-muted">No posts yet.</p><?php endif; ?>
  <div class="row g-4">
    <?php foreach ($list['items'] as $b): ?>
      <div class="col-md-6 col-lg-4">
        <article class="card h-100">
          <?php if ($b['image']): ?><img src="<?= e($b['image']) ?>" class="card-img-top object-fit-cover blog-thumb" alt="" loading="lazy"><?php endif; ?>
          <div class="card-body">
            <h2 class="h5"><a class="text-reset" href="<?= e($b['url']) ?>"><?= e($b['title']) ?></a></h2>
            <p class="small text-muted"><?= e(\ManasFresh\Core\Time::displayDate(str_replace(['T', 'Z'], [' ', ''], (string) $b['published_at']))) ?></p>
            <p class="mb-0"><?= e($b['excerpt']) ?></p>
          </div>
        </article>
      </div>
    <?php endforeach; ?>
  </div>
  <?php if ($list['total_pages'] > 1): ?>
    <nav class="mt-4" aria-label="Pages"><ul class="pagination justify-content-center">
      <?php for ($i = 1; $i <= $list['total_pages']; $i++): ?><li class="page-item <?= $i === $list['page'] ? 'active' : '' ?>"><a class="page-link" href="<?= e(url('blogs.php', ['page' => $i])) ?>"><?= $i ?></a></li><?php endfor; ?>
    </ul></nav>
  <?php endif; ?>
</div>
