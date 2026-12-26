<?php /** @var array $about */ ?>
<div class="container py-4">
  <article class="mx-auto article-width">
    <h1 class="h2 mb-4"><?= e($about['title']) ?></h1>
    <div class="rich-content"><?= $about['content'] /* sanitized */ ?></div>
  </article>
</div>
