<?php
/** @var int $page @var int $pages @var string $path @var array $query */
if ($pages > 1): ?>
<nav aria-label="Pages"><ul class="pagination pagination-sm flex-wrap">
  <?php $start = max(1, $page - 5); $end = min($pages, $page + 5); ?>
  <?php if ($start > 1): ?><li class="page-item"><a class="page-link" href="<?= e(url($path, ['page' => 1] + $query)) ?>">1</a></li><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
  <?php for ($i = $start; $i <= $end; $i++): ?>
    <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="<?= e(url($path, ['page' => $i] + $query)) ?>"><?= $i ?></a></li>
  <?php endfor; ?>
  <?php if ($end < $pages): ?><li class="page-item disabled"><span class="page-link">…</span></li><li class="page-item"><a class="page-link" href="<?= e(url($path, ['page' => $pages] + $query)) ?>"><?= $pages ?></a></li><?php endif; ?>
</ul></nav>
<?php endif;
