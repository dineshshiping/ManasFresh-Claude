<?php /** @var string $title @var string $content @var int $step @var array $flash */ ?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
  <title><?= e($title) ?> | ManasFresh installer</title>
  <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/css/bootstrap.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head>
<body>
<main class="container py-4" id="main">
  <h1 class="h3 text-success mb-1">ManasFresh installer</h1>
  <?php if ($step > 0): ?>
  <ol class="list-inline small text-muted mb-4" aria-label="Steps">
    <?php foreach (['Requirements', 'Database', 'Schema', 'Administrator', 'Store', 'Verify'] as $i => $l): ?>
      <li class="list-inline-item <?= $i + 1 === $step ? 'fw-bold text-success' : '' ?>" <?= $i + 1 === $step ? 'aria-current="step"' : '' ?>><?= $i + 1 ?>. <?= e($l) ?></li>
    <?php endforeach; ?>
  </ol>
  <?php endif; ?>
  <?php foreach ($flash as $f): ?><div class="alert alert-<?= e($f['type']) ?>" role="alert"><?= e($f['message']) ?></div><?php endforeach; ?>
  <div class="card"><div class="card-body"><?= $content ?></div></div>
</main>
</body>
</html>
