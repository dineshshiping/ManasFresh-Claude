<?php /** @var string $active @var string $heading @var string $rootId @var array $data */ ?>
<div class="container py-4">
  <div class="row g-4">
    <div class="col-lg-3"><?php require __DIR__ . '/_nav.php'; ?></div>
    <div class="col-lg-9">
      <h1 class="h3 mb-3"><?= e($heading) ?></h1>
      <div id="<?= e($rootId) ?>" <?php foreach ($data ?? [] as $k => $v): ?>data-<?= e($k) ?>="<?= e($v) ?>" <?php endforeach; ?>>
        <p class="text-muted"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Loading…</p>
      </div>
    </div>
  </div>
</div>
