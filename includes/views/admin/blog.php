<?php /** @var array $rows @var ?array $edit @var bool $showForm */ use ManasFresh\Core\Time; use ManasFresh\Core\Url; ?>
<div class="d-flex justify-content-between align-items-center mb-3"><h1 class="h3 mb-0">Blog</h1><a class="btn btn-success" href="<?= e(url('admin/blog.php', ['new' => '1'])) ?>">New post</a></div>
<?php if ($showForm): ?>
<form method="post" enctype="multipart/form-data" class="card card-body mb-4" novalidate><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
  <div class="row g-3">
    <div class="col-md-8"><label class="form-label" for="b-title">Title</label><input class="form-control" id="b-title" name="title" maxlength="190" required value="<?= e($edit['title'] ?? '') ?>"></div>
    <div class="col-md-4"><label class="form-label" for="b-slug">Slug</label><input class="form-control" id="b-slug" name="slug" maxlength="190" value="<?= e($edit['slug'] ?? '') ?>" placeholder="auto"></div>
    <div class="col-12"><label class="form-label" for="b-ex">Excerpt</label><input class="form-control" id="b-ex" name="excerpt" maxlength="500" value="<?= e($edit['excerpt'] ?? '') ?>"></div>
    <div class="col-12"><label class="form-label" for="b-content">Content (HTML, sanitized on save)</label><textarea class="form-control mono" id="b-content" name="content" rows="12" required><?= e($edit['content'] ?? '') ?></textarea></div>
    <div class="col-md-3"><label class="form-label" for="b-status">Status</label><select class="form-select" id="b-status" name="status"><?php foreach (['draft', 'published', 'inactive'] as $s): ?><option <?= ($edit['status'] ?? 'draft') === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label" for="b-pub">Publish date</label><input type="date" class="form-control" id="b-pub" name="published_at" value="<?= e($edit && $edit['published_at'] ? Time::toStore($edit['published_at'])->format('Y-m-d') : '') ?>"></div>
    <div class="col-md-6"><label class="form-label" for="b-img">Cover image</label><input class="form-control" type="file" id="b-img" name="image" accept="image/jpeg,image/png,image/webp"><?php if (!empty($edit['image'])): ?><img src="<?= e(Url::upload('blog', $edit['image'])) ?>" class="img-thumb mt-2" alt=""><?php endif; ?></div>
  </div>
  <div class="mt-3"><button class="btn btn-success" type="submit">Save post</button>
  <?php if ($edit): ?><a class="btn btn-link" href="<?= e(url('blog.php', ['slug' => $edit['slug']])) ?>" target="_blank" rel="noopener">View</a><?php endif; ?></div>
</form>
<?php if ($edit): ?><form method="post" class="mb-4"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><button class="btn btn-sm btn-outline-danger" data-confirm="Delete this post?">Delete post</button></form><?php endif; ?>
<?php endif; ?>
<table class="table table-sm bg-white"><thead><tr><th>Title</th><th>Status</th><th>Published</th><th class="num">Views</th></tr></thead><tbody>
<?php foreach ($rows as $b): ?><tr><td><a href="<?= e(url('admin/blog.php', ['edit' => $b['id']])) ?>"><?= e($b['title']) ?></a></td><td><?= e($b['status']) ?></td><td class="small"><?= e(Time::displayDate($b['published_at'])) ?></td><td class="num"><?= (int) $b['views'] ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="4" class="text-muted">No posts yet.</td></tr><?php endif; ?>
</tbody></table>
