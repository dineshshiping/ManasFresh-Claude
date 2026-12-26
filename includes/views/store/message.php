<?php /** @var string $heading @var string $text */ ?>
<div class="container py-5 text-center">
  <h1 class="h3"><?= e($heading) ?></h1>
  <p class="text-muted"><?= e($text) ?></p>
  <a href="<?= e(url('')) ?>" class="btn btn-success">Go to the home page</a>
</div>
