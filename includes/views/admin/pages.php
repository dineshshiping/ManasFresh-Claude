<?php /** @var array $pages @var string $key @var string $content */ ?>
<h1 class="h3 mb-3">Pages</h1>
<ul class="nav nav-tabs mb-3"><?php foreach ($pages as $k => $l): ?><li class="nav-item"><a class="nav-link <?= $k === $key ? 'active' : '' ?>" href="<?= e(url('admin/pages.php', ['key' => $k])) ?>"><?= e($l) ?></a></li><?php endforeach; ?></ul>
<form method="post" class="card card-body"><?= csrf_field() ?>
  <label class="form-label" for="content"><?= e($pages[$key]) ?> – HTML (p, br, strong, em, u, ul, ol, li, h2–h4, blockquote, a, img from uploads)</label>
  <textarea class="form-control mono" id="content" name="content" rows="16"><?= e($content) ?></textarea>
  <p class="small text-muted mt-2">The Grievance page is generated from Settings → Legal. Partial advance terms are edited in Settings → Partial Advance.</p>
  <div><button class="btn btn-success" type="submit">Save</button></div>
</form>
