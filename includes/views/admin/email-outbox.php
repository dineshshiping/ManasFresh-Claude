<?php /** @var array $rows @var string $status @var bool $smtp */ use ManasFresh\Core\Time; ?>
<h1 class="h3 mb-3">Email outbox</h1>
<?php if (!$smtp): ?><div class="alert alert-info py-2">SMTP is disabled (Settings → Email). Emails stay queued until it is enabled.</div><?php endif; ?>
<ul class="nav nav-pills mb-3"><?php foreach (['' => 'All', 'queued' => 'Queued', 'sent' => 'Sent', 'failed' => 'Failed'] as $k => $l): ?><li class="nav-item"><a class="nav-link <?= $status === $k ? 'active' : '' ?>" href="<?= e(url('admin/email-outbox.php', ['status' => $k])) ?>"><?= e($l) ?></a></li><?php endforeach; ?></ul>
<table class="table table-sm bg-white"><thead><tr><th>#</th><th>To</th><th>Subject</th><th>Status</th><th class="num">Attempts</th><th>When</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= (int) $r['id'] ?></td><td class="small"><?= e($r['to_email']) ?></td><td class="small"><?= e($r['subject']) ?><div class="text-muted"><?= e($r['template']) ?></div><?= $r['last_error'] ? '<div class="text-danger">' . e($r['last_error']) . '</div>' : '' ?></td><td><?= e($r['status']) ?></td><td class="num"><?= (int) $r['attempts'] ?></td><td class="small"><?= e(Time::display($r['sent_at'] ?? $r['created_at'])) ?></td>
<td><?php if ($r['status'] === 'failed'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-outline-success">Retry</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="7" class="text-muted">No emails.</td></tr><?php endif; ?>
</tbody></table>
