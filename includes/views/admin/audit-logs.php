<?php /** @var array $rows @var string $action @var string $resource @var int $page @var int $pages */ use ManasFresh\Core\Time; ?>
<h1 class="h3 mb-3">Audit logs</h1>
<form class="row g-2 mb-3" method="get">
  <div class="col-md-3"><label class="visually-hidden" for="aq">Action</label><input class="form-control form-control-sm" id="aq" name="action_q" value="<?= e($action) ?>" placeholder="Action starts with (e.g. order.)"></div>
  <div class="col-md-3"><label class="visually-hidden" for="rs">Resource</label><input class="form-control form-control-sm" id="rs" name="resource" value="<?= e($resource) ?>" placeholder="Resource type (order, settings…)"></div>
  <div class="col-auto"><button class="btn btn-sm btn-outline-success">Filter</button></div>
</form>
<div class="table-responsive"><table class="table table-sm bg-white"><thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Resource</th><th>Before</th><th>After</th><th>IP</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td class="small text-nowrap"><?= e(Time::display($r['created_at'])) ?></td><td><?= e($r['admin_name'] ?: '—') ?></td><td class="mono"><?= e($r['action']) ?></td><td class="small"><?= e($r['resource_type']) ?> <?= e($r['resource_id'] !== null && strlen((string) $r['resource_id']) > 20 ? substr((string) $r['resource_id'], 0, 12) . '…' : $r['resource_id']) ?></td>
<td><?php if ($r['before_data']): ?><pre class="json-pre mb-0"><?= e($r['before_data']) ?></pre><?php endif; ?></td><td><?php if ($r['after_data']): ?><pre class="json-pre mb-0"><?= e($r['after_data']) ?></pre><?php endif; ?></td><td class="small"><?= e($r['ip_address']) ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="7" class="text-muted">Nothing logged.</td></tr><?php endif; ?>
</tbody></table></div>
<?php $path = 'admin/audit-logs.php'; $query = array_filter(['action_q' => $action, 'resource' => $resource]); require __DIR__ . '/_pager.php'; ?>
