<?php /** @var array $zones @var array $rates */
use ManasFresh\Core\Settings;
$policies = ['none' => 'None (prepaid only)', 'full' => 'COD or advance + COD', 'advance_only' => 'COD only with advance'];
?>
<h1 class="h3 mb-3">Shipping</h1>
<section class="card mb-4"><div class="card-body">
  <h2 class="h5">Zones</h2>
  <p class="small text-muted">Exactly one active fallback zone is required at all times. Pincodes not in the list, or listed without an active zone, use the fallback zone's rates. Zones cannot be deleted, only made inactive.</p>
  <?php foreach (array_merge($zones, [null]) as $z): $zid = $z ? (int) $z['id'] : 0; $fid = 'zf' . $zid; ?>
    <form method="post" id="<?= $fid ?>"><?= csrf_field() ?><input type="hidden" name="action" value="zone"><input type="hidden" name="id" value="<?= $zid ?>"></form>
  <?php endforeach; ?>
  <table class="table table-sm align-middle"><thead><tr><th>Zone</th><th>Courier</th><th>Delivery</th><th>Fallback</th><th>Status</th><th class="num">Pincodes</th><th></th></tr></thead><tbody>
  <?php foreach (array_merge($zones, [null]) as $z): $zid = $z ? (int) $z['id'] : 0; $fid = 'zf' . $zid; ?>
    <tr>
      <td><label class="visually-hidden" for="zn<?= $zid ?>">Zone name</label><input form="<?= $fid ?>" class="form-control form-control-sm" id="zn<?= $zid ?>" name="zone_name" value="<?= e($z['zone_name'] ?? '') ?>" maxlength="150" placeholder="<?= $z ? '' : 'New zone' ?>"></td>
      <td><label class="visually-hidden" for="zc<?= $zid ?>">Courier</label><input form="<?= $fid ?>" class="form-control form-control-sm" id="zc<?= $zid ?>" name="courier_name" value="<?= e($z['courier_name'] ?? '') ?>" maxlength="150"></td>
      <td><label class="visually-hidden" for="zd<?= $zid ?>">Delivery days</label><input form="<?= $fid ?>" class="form-control form-control-sm" id="zd<?= $zid ?>" name="estimated_delivery_days" value="<?= e($z['estimated_delivery_days'] ?? '') ?>" maxlength="50" placeholder="2-4 days"></td>
      <td><input form="<?= $fid ?>" class="form-check-input" type="checkbox" name="is_fallback" value="1" aria-label="Fallback zone" <?= $z && (int) $z['is_fallback'] ? 'checked' : '' ?>></td>
      <td><?php if ($z): ?><label class="visually-hidden" for="zs<?= $zid ?>">Status</label><select form="<?= $fid ?>" class="form-select form-select-sm" id="zs<?= $zid ?>" name="status"><?php foreach (['active', 'inactive'] as $st): ?><option <?= $z['status'] === $st ? 'selected' : '' ?>><?= $st ?></option><?php endforeach; ?></select><?php else: ?><input form="<?= $fid ?>" type="hidden" name="status" value="inactive"><span class="small text-muted">inactive until it has a slab</span><?php endif; ?></td>
      <td class="num"><?= $z ? (int) $z['pincode_count'] : '' ?></td>
      <td><button form="<?= $fid ?>" class="btn btn-sm btn-<?= $z ? 'outline-success' : 'success' ?>" type="submit"><?= $z ? 'Save' : 'Add' ?></button></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table>
</div></section>

<section class="card mb-4"><div class="card-body">
  <h2 class="h5">Rate slabs</h2>
  <p class="small text-muted">The smallest active slab ≥ chargeable weight is used; above the largest slab, each extra kg (rounded up) costs the extra-per-kg rate. COD rate applies whenever the courier collects money on delivery, plus the COD handling fee once. Shipping is never below the minimum charge. An active zone must keep at least one active slab.</p>
  <?php foreach (array_merge($rates, [null]) as $r): $rid = $r ? (int) $r['id'] : 0; ?>
    <form method="post" id="rf<?= $rid ?>"><?= csrf_field() ?><input type="hidden" name="action" value="rate"><input type="hidden" name="id" value="<?= $rid ?>"></form>
    <?php if ($r): ?><form method="post" id="rd<?= $rid ?>"><?= csrf_field() ?><input type="hidden" name="action" value="rate_delete"><input type="hidden" name="id" value="<?= $rid ?>"></form><?php endif; ?>
  <?php endforeach; ?>
  <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Zone</th><th>Slab kg</th><th>Prepaid</th><th>COD</th><th>Prepaid +kg</th><th>COD +kg</th><th>COD fee</th><th>Minimum</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach (array_merge($rates, [null]) as $r): $rid = $r ? (int) $r['id'] : 0; $fid = 'rf' . $rid; ?>
    <tr>
      <td><select form="<?= $fid ?>" class="form-select form-select-sm" name="zone_id" aria-label="Zone"><?php foreach ($zones as $z): ?><option value="<?= (int) $z['id'] ?>" <?= $r && (int) $r['zone_id'] === (int) $z['id'] ? 'selected' : '' ?>><?= e($z['zone_name']) ?></option><?php endforeach; ?></select></td>
      <?php foreach (['slab_kg', 'prepaid_rate', 'cod_rate', 'prepaid_extra_per_kg', 'cod_extra_per_kg', 'cod_handling_fee', 'minimum_shipping_charge'] as $k): ?>
        <td><input form="<?= $fid ?>" class="form-control form-control-sm" name="<?= $k ?>" value="<?= e($r[$k] ?? '') ?>" inputmode="decimal" aria-label="<?= e(label_status($k)) ?>" size="6"></td>
      <?php endforeach; ?>
      <td><select form="<?= $fid ?>" class="form-select form-select-sm" name="status" aria-label="Status"><?php foreach (['active', 'inactive'] as $st): ?><option <?= ($r['status'] ?? 'active') === $st ? 'selected' : '' ?>><?= $st ?></option><?php endforeach; ?></select></td>
      <td class="text-nowrap"><button form="<?= $fid ?>" class="btn btn-sm btn-<?= $r ? 'outline-success' : 'success' ?>" type="submit"><?= $r ? 'Save' : 'Add' ?></button>
      <?php if ($r): ?><button form="rd<?= $rid ?>" class="btn btn-sm btn-outline-danger" type="submit" data-confirm="Delete this slab?" aria-label="Delete slab"><i class="bi bi-trash" aria-hidden="true"></i></button><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
</div></section>

<section class="card"><div class="card-body">
  <h2 class="h5">Weight rules and pincodes not in the list</h2>
  <form method="post" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="settings">
    <div class="row g-3">
      <div class="col-md-3"><label class="form-label small" for="vd">Volumetric divisor</label><input class="form-control" id="vd" name="volumetric_divisor" inputmode="numeric" value="<?= e(Settings::str('volumetric_divisor', '5000')) ?>"></div>
      <div class="col-md-3"><label class="form-label small" for="wr">Weight rounding</label><select class="form-select" id="wr" name="weight_rounding_mode"><?php foreach (['next_0_5kg' => 'Next 0.5 kg', 'next_1kg' => 'Next 1 kg', 'next_0_1kg' => 'Next 0.1 kg'] as $k => $l): ?><option value="<?= $k ?>" <?= Settings::str('weight_rounding_mode') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
      <div class="col-md-3"><div class="form-check mt-4"><input type="hidden" name="unmapped_pincode_prepaid" value="0"><input class="form-check-input" type="checkbox" id="up" name="unmapped_pincode_prepaid" value="1" <?= Settings::bool('unmapped_pincode_prepaid', true) ? 'checked' : '' ?>><label class="form-check-label" for="up">Allow full prepaid (wallet / UPI / bank)</label></div></div>
      <div class="col-md-3"><label class="form-label small" for="uc">COD policy</label><select class="form-select" id="uc" name="unmapped_pincode_cod_policy"><?php foreach ($policies as $k => $l): ?><option value="<?= $k ?>" <?= Settings::str('unmapped_pincode_cod_policy', 'none') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
    </div>
    <p class="small text-muted mt-2 mb-2">A listed pincode whose zone is missing/inactive never gets a looser COD policy than its own. With prepaid off and COD "none", those pincodes are not serviceable.</p>
    <?php if (in_array(Settings::str('unmapped_pincode_cod_policy'), ['full', 'advance_only'], true) && !Settings::bool('cod_enabled')): ?><div class="alert alert-warning small py-1">Cash on delivery is disabled in Settings → Payments, so this COD option is not shown to customers yet.</div><?php endif; ?>
    <?php if (Settings::str('unmapped_pincode_cod_policy') === 'advance_only' && !Settings::bool('partial_advance_enabled')): ?><div class="alert alert-warning small py-1">Partial Advance is disabled, so "COD only with advance" is not shown to customers yet.</div><?php endif; ?>
    <button class="btn btn-success btn-sm" type="submit">Save</button>
  </form>
</div></section>
