<?php /** @var array $page */ ?>
<div class="container py-4">
  <article class="mx-auto article-width">
    <h1 class="h2 mb-4"><?= e($page['title']) ?></h1>
    <div class="rich-content"><?= $page['content'] /* sanitized */ ?></div>
  </article>
</div>
