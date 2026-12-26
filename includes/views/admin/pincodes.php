<?php /** @var array $rows @var array $zones @var string $q @var int $page @var int $pages @var int $total @var ?array $report @var ?array $edit */
use ManasFresh\Core\IndianStates;
$policies = ['none' => 'Prepaid only', 'full' => 'COD or advance + COD', 'advance_only' => 'COD only with advance'];
?>
<h1 class="h3 mb-3">Pincodes <span class="text-muted fs-6"><?= (int) $total ?></span></h1>
<?php if ($report && $report['errors']): ?>
  <div class="alert alert-warning"><strong>CSV errors</strong><ul class="mb-0 small"><?php foreach (array_slice($report['errors'], 0, 200) as $er): ?><li>Line <?= (int) $er['line'] ?> (<?= e($er['pincode']) ?>): <?= e($er['error']) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<div class="row g-3 mb-3">
  <div class="col-lg-7"><form method="post" class="card card-body" novalidate><?= csrf_field() ?>
    <h2 class="h6"><?= $edit ? 'Edit ' . e($edit['pincode']) : 'Add / update a pincode' ?></h2>
    <div class="row g-2">
      <div class="col-md-3"><label class="form-label small" for="p-pin">Pincode</label><input class="form-control" id="p-pin" name="pincode" maxlength="6" inputmode="numeric" required value="<?= e($edit['pincode'] ?? '') ?>"></div>
      <div class="col-md-4"><label class="form-label small" for="p-zone">Zone</label><select class="form-select" id="p-zone" name="zone_id"><option value="">No zone (fallback rules)</option><?php foreach ($zones as $z): ?><option value="<?= (int) $z['id'] ?>" <?= (int) ($edit['zone_id'] ?? 0) === (int) $z['id'] ? 'selected' : '' ?>><?= e($z['zone_name']) ?><?= $z['status'] !== 'active' ? ' (inactive)' : '' ?></option><?php endforeach; ?></select></div>
      <div class="col-md-5"><label class="form-label small" for="p-city">City</label><input class="form-control" id="p-city" name="city" maxlength="120" value="<?= e($edit['city'] ?? '') ?>"></div>
      <div class="col-md-4"><label class="form-label small" for="p-state">State</label><select class="form-select" id="p-state" name="state_code"><option value="">—</option><?php foreach (IndianStates::STATES as $c => $n): ?><option value="<?= e((string) $c) ?>" <?= ($edit['state_code'] ?? '') === (string) $c ? 'selected' : '' ?>><?= e($n) ?> (<?= e((string) $c) ?>)</option><?php endforeach; ?></select></div>
      <div class="col-md-5"><label class="form-label small" for="p-cod">COD policy</label><select class="form-select" id="p-cod" name="cod_policy"><?php foreach ($policies as $k => $l): ?><option value="<?= e($k) ?>" <?= ($edit['cod_policy'] ?? 'none') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-3"><label class="form-label small" for="p-st">Status</label><select class="form-select" id="p-st" name="status"><?php foreach (['active', 'inactive'] as $s): ?><option <?= ($edit['status'] ?? 'active') === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="mt-2"><button class="btn btn-success btn-sm" type="submit">Save</button></div>
  </form></div>
  <div class="col-lg-5"><form method="post" enctype="multipart/form-data" class="card card-body"><?= csrf_field() ?><input type="hidden" name="action" value="import">
    <h2 class="h6">Bulk CSV import (upsert)</h2>
    <p class="small text-muted">Columns: <code>pincode,zone_id,city,state_code,cod_policy</code>. Header row optional. zone_id may be empty. cod_policy: none, full or advance_only. The state name is filled from state_code.</p>
    <label class="visually-hidden" for="csv">CSV file</label><input class="form-control mb-2" type="file" id="csv" name="csv" accept=".csv,text/csv" required>
    <button class="btn btn-outline-success btn-sm" type="submit">Import</button>
  </form></div>
</div>
<form class="row g-2 mb-2" method="get"><div class="col-md-4"><label class="visually-hidden" for="q">Search</label><input class="form-control form-control-sm" id="q" name="q" value="<?= e($q) ?>" placeholder="Pincode prefix or city"></div><div class="col-auto"><button class="btn btn-sm btn-outline-success">Search</button></div></form>
<table class="table table-sm bg-white"><thead><tr><th>Pincode</th><th>Zone</th><th>City</th><th>State</th><th>COD policy</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td class="mono"><?= e($r['pincode']) ?></td><td><?= e($r['zone_name'] ?? '— (fallback)') ?><?= $r['zone_name'] && $r['zone_status'] !== 'active' ? ' <span class="badge text-bg-secondary">inactive → fallback</span>' : '' ?></td><td><?= e($r['city']) ?></td><td><?= e($r['state']) ?></td><td><?= e($policies[$r['cod_policy']]) ?></td><td><?= e($r['status']) ?></td><td><a class="btn btn-sm btn-outline-success" href="<?= e(url('admin/pincodes.php', ['edit' => $r['pincode']])) ?>">Edit</a></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="7" class="text-muted">No pincodes. Unlisted pincodes use the fallback zone and the rules on the Shipping page.</td></tr><?php endif; ?>
</tbody></table>
<?php $path = 'admin/pincodes.php'; $query = array_filter(['q' => $q]); require __DIR__ . '/_pager.php'; ?>
