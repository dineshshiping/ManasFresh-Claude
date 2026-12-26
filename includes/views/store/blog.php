<?php /** @var array $post */ ?>
<div class="container py-4">
  <article class="mx-auto article-width">
    <h1 class="h2"><?= e($post['title']) ?></h1>
    <p class="text-muted small"><?= e(\ManasFresh\Core\Time::displayDate(str_replace(['T', 'Z'], [' ', ''], (string) $post['published_at']))) ?></p>
    <?php if ($post['image']): ?><img src="<?= e($post['image']) ?>" class="img-fluid rounded mb-4" alt=""><?php endif; ?>
    <div class="rich-content"><?= $post['content'] /* sanitized on save */ ?></div>
    <p class="mt-4"><a href="<?= e(url('blogs.php')) ?>">&larr; All posts</a></p>
  </article>
</div>
