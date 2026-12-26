<?php
/**
 * Printable document layout (A4 default, ?format=thermal for 80 mm).
 * @var string $title @var string $body @var string $format @var string $back
 */
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= e($title) ?></title>
  <link rel="stylesheet" href="<?= e(asset('css/documents.css')) ?>">
</head>
<body class="doc doc-<?= e($format) ?>">
  <div class="doc-toolbar no-print">
    <a href="<?= e($back) ?>">&larr; Back</a>
    <span>
      <a href="?<?= e(http_build_query(array_merge(array_filter($_GET, 'is_string'), ['format' => 'a4']))) ?>">A4</a> ·
      <a href="?<?= e(http_build_query(array_merge(array_filter($_GET, 'is_string'), ['format' => 'thermal']))) ?>">80 mm</a>
    </span>
    <button type="button" data-print>Print</button>
  </div>
  <div class="doc-page">
    <?= $body ?>
  </div>
  <script src="<?= e(asset('js/documents.js')) ?>" defer></script>
</body>
</html>
