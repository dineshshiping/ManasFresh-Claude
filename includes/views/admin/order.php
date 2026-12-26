<?php
/**
 * @var array $o @var array $items @var array $payments @var array $logs @var ?array $customer
 * @var array $reconcile @var int $maxDeduction @var bool $eway
 */

use ManasFresh\Core\Money;
use ManasFresh\Core\Phone;
use ManasFresh\Core\Settings;
use ManasFresh\Core\Time;

$addr = json_decode((string) $o['shipping_address'], true) ?: [];
$ship = json_decode((string) $o['shipping_breakdown'], true) ?: [];
$rv = (int) $o['row_version'];
$status = $o['order_status'];
$anyVerified = (bool) array_filter($payments, static fn($p) => $p['status'] === 'verified');
$methods = ['wallet' => 'Wallet', 'upi' => 'UPI', 'bank_transfer' => 'Bank transfer', 'cod_cash' => 'Cash on delivery'];
$hidden = static fn(string $action) => csrf_field() . '<input type="hidden" name="row_version" value="' . $rv . '"><input type="hidden" name="action" value="' . e($action) . '">';
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <h1 class="h3 mb-1">Order <?= e($o['order_number']) ?></h1>
    <p class="text-muted small mb-0">Placed <?= e(Time::display($o['created_at'])) ?> · row version <?= $rv ?></p>
  </div>
  <div class="text-end">
    <span class="badge text-bg-primary fs-6"><?= e(label_status($status)) ?></span>
    <span class="badge text-bg-secondary fs-6"><?= e(label_status($o['payment_status'])) ?></span>
    <div class="mt-2 d-flex gap-2 justify-content-end">
      <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('admin/document.php', ['type' => 'packing-slip', 'order_id' => $o['id']])) ?>" target="_blank" rel="noopener">Packing slip</a>
      <?php if ($o['invoice_number']): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('admin/document.php', ['type' => 'invoice', 'order_id' => $o['id']])) ?>" target="_blank" rel="noopener"><?= e($o['invoice_number']) ?></a><?php endif; ?>
      <?php if ($o['credit_note_number']): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('admin/document.php', ['type' => 'credit-note', 'order_id' => $o['id']])) ?>" target="_blank" rel="noopener"><?= e($o['credit_note_number']) ?></a><?php endif; ?>
    </div>
  </div>
</div>

<?php if ($reconcile): ?><div class="alert alert-danger"><strong>Reconciliation problem:</strong> <?= e(implode('; ', $reconcile)) ?></div><?php endif; ?>
<?php if ((int) $o['manual_override_used'] === 1): ?><div class="alert alert-warning py-2">A manual payment override was used on this order (see history).</div><?php endif; ?>

<div class="row g-3">
  <div class="col-xl-8">
    <!-- Payments panel -->
    <section class="card mb-3" aria-labelledby="pay-h"><div class="card-body">
      <h2 id="pay-h" class="h5">Payments <small class="text-muted"><?= $o['payment_plan'] === 'partial_advance' ? 'Partial advance – balance ' . ($o['balance_mode'] === 'cod' ? 'on delivery' : 'online before dispatch') : 'Full payment' ?></small></h2>
      <p class="small mb-2">Final <?= e(money($o['final_amount'])) ?> · paid <?= e(money($o['amount_paid'])) ?> · refunded <?= e(money($o['amount_refunded'])) ?><?= $o['rto_deduction_amount'] !== '0.00' ? ' · RTO retained ' . e(money($o['rto_deduction_amount'])) : '' ?><?= $o['payment_expires_at'] ? ' · expires ' . e(Time::display($o['payment_expires_at'])) : '' ?><?= $o['balance_due_by'] ? ' · balance due ' . e(Time::display($o['balance_due_by'])) : '' ?></p>
      <div class="table-responsive"><table class="table table-sm align-middle">
        <thead><tr><th>Part</th><th>Method</th><th class="num">Amount</th><th>Status</th><th>Proof</th><th>Receipt</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($payments as $p): ?>
          <tr>
            <td><?= e(ucfirst($p['purpose'])) ?></td>
            <td><?= e($methods[$p['method']] ?? 'Not chosen') ?></td>
            <td class="num"><?= e(money($p['amount'])) ?></td>
            <td><?= e(label_status($p['status'])) ?><?= (int) $p['is_manual_override'] ? ' <span class="badge text-bg-warning">override</span>' : '' ?>
              <?php if ($p['reject_reason'] && $p['status'] === 'rejected'): ?><div class="small text-danger"><?= e($p['reject_reason']) ?></div><?php endif; ?>
              <?php if ($p['verified_at']): ?><div class="small text-muted"><?= e(Time::display($p['verified_at'])) ?></div><?php endif; ?></td>
            <td><?php if ($p['proof_file']): ?><a class="small" href="<?= e(url('admin/proof.php', ['payment_id' => $p['id']])) ?>">Download</a><div class="small text-muted"><?= e($p['bank_reference']) ?></div><?php endif; ?></td>
            <td class="small"><?php if ($p['receipt_number']): ?><a href="<?= e(url('admin/document.php', ['type' => 'receipt', 'payment_id' => $p['id']])) ?>" target="_blank" rel="noopener"><?= e($p['receipt_number']) ?></a><?php endif; ?></td>
            <td>
              <?php $open = !in_array($status, ['cancelled', 'returned', 'delivered'], true) && !in_array($p['status'], ['verified', 'cancelled'], true) && !in_array($p['method'], ['wallet', 'cod_cash'], true); ?>
              <?php if ($open && $p['status'] === 'proof_uploaded'): ?>
                <form method="post" class="d-inline"><?= $hidden('verify') ?><input type="hidden" name="payment_id" value="<?= (int) $p['id'] ?>"><button class="btn btn-sm btn-success" type="submit">Verify</button></form>
                <button class="btn btn-sm btn-outline-danger" type="button" data-bs-toggle="collapse" data-bs-target="#rej<?= (int) $p['id'] ?>" aria-expanded="false">Reject</button>
              <?php endif; ?>
              <?php if ($open): ?>
                <button class="btn btn-sm btn-outline-warning" type="button" data-bs-toggle="collapse" data-bs-target="#ovr<?= (int) $p['id'] ?>" aria-expanded="false">Manual override</button>
              <?php endif; ?>
            </td>
          </tr>
          <?php if ($open): ?>
          <tr class="collapse" id="rej<?= (int) $p['id'] ?>"><td colspan="7">
            <form method="post" class="row g-2"><?= $hidden('reject') ?><input type="hidden" name="payment_id" value="<?= (int) $p['id'] ?>">
              <div class="col-md-9"><label class="visually-hidden" for="rr<?= (int) $p['id'] ?>">Reason</label><input class="form-control form-control-sm" id="rr<?= (int) $p['id'] ?>" name="reason" minlength="5" maxlength="500" required placeholder="Reason shown to the customer (min 5 characters)"></div>
              <div class="col-md-3"><button class="btn btn-sm btn-danger w-100" type="submit">Reject proof</button></div>
            </form>
          </td></tr>
          <tr class="collapse" id="ovr<?= (int) $p['id'] ?>"><td colspan="7">
            <form method="post" class="row g-2"><?= $hidden('override') ?><input type="hidden" name="payment_id" value="<?= (int) $p['id'] ?>">
              <?php if ($p['method'] === null): ?><div class="col-md-3"><label class="visually-hidden" for="om<?= (int) $p['id'] ?>">Method</label><select class="form-select form-select-sm" id="om<?= (int) $p['id'] ?>" name="method" required><option value="upi">UPI</option><option value="bank_transfer">Bank transfer</option></select></div><?php endif; ?>
              <div class="col"><label class="visually-hidden" for="or<?= (int) $p['id'] ?>">Reason</label><input class="form-control form-control-sm" id="or<?= (int) $p['id'] ?>" name="reason" minlength="5" maxlength="1000" required placeholder="Why mark as received without a verified proof? (audited)"></div>
              <div class="col-md-3"><button class="btn btn-sm btn-warning w-100" type="submit" data-confirm="Mark this payment as received?">Mark received</button></div>
            </form>
          </td></tr>
          <?php endif; ?>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </div></section>

    <!-- Items -->
    <section class="card mb-3"><div class="card-body">
      <h2 class="h5">Items</h2>
      <div class="table-responsive"><table class="table table-sm">
        <thead><tr><th>Item</th><th>HSN</th><th class="num">Qty</th><th class="num">Rate</th><th class="num">GST %</th><th class="num">Taxable</th><th class="num">CGST</th><th class="num">SGST</th><th class="num">IGST</th><th class="num">Total</th></tr></thead>
        <tbody>
          <?php foreach ($items as $it): ?>
            <tr><td><?= e($it['product_name']) ?> <span class="small text-muted"><?= e($it['product_sku']) ?></span></td><td><?= e($it['product_hsn_code']) ?></td><td class="num"><?= (int) $it['quantity'] ?></td><td class="num"><?= e(money($it['unit_price'])) ?></td><td class="num"><?= e($it['gst_percent']) ?></td><td class="num"><?= e(money($it['taxable_amount'])) ?></td><td class="num"><?= e(money($it['cgst_amount'])) ?></td><td class="num"><?= e(money($it['sgst_amount'])) ?></td><td class="num"><?= e(money($it['igst_amount'])) ?></td><td class="num"><?= e(money($it['total'])) ?></td></tr>
          <?php endforeach; ?>
          <tr><td>Shipping (<?= e($o['shipping_rate_type']) ?>)<?= (int) $o['is_shipping_overridden'] ? ' <span class="badge text-bg-warning">overridden</span>' : '' ?></td><td><?= e($o['shipping_hsn_code']) ?></td><td></td><td></td><td class="num"><?= e($o['shipping_gst_percent']) ?></td><td class="num"><?= e(money($o['shipping_taxable_amount'])) ?></td><td class="num"><?= e(money($o['shipping_cgst_amount'])) ?></td><td class="num"><?= e(money($o['shipping_sgst_amount'])) ?></td><td class="num"><?= e(money($o['shipping_igst_amount'])) ?></td><td class="num"><?= e(money($o['shipping_cost'])) ?></td></tr>
        </tbody>
        <tfoot><tr class="fw-bold"><td colspan="5">Total</td><td class="num"><?= e(money($o['taxable_amount'])) ?></td><td class="num"><?= e(money($o['cgst_amount'])) ?></td><td class="num"><?= e(money($o['sgst_amount'])) ?></td><td class="num"><?= e(money($o['igst_amount'])) ?></td><td class="num"><?= e(money($o['final_amount'])) ?></td></tr></tfoot>
      </table></div>
      <p class="small text-muted mb-0">Weight: actual <?= e($o['total_weight_kg']) ?> kg, volumetric <?= e($o['volumetric_weight_kg']) ?> kg, chargeable <?= e($o['chargeable_weight_kg']) ?> kg · zone <?= e($o['shipping_zone_name']) ?> · slab <?= e($ship['slab_kg'] ?? '') ?> kg<?= !empty($ship['fallback_zone']) ? ' (fallback)' : '' ?>.
        Seller GSTIN snapshot: <?= e($o['seller_gstin'] ?: 'none (no GST)') ?> · place of supply <?= e($o['place_of_supply']) ?><?= $o['buyer_gstin'] ? ' · buyer GSTIN ' . e($o['buyer_gstin']) : '' ?></p>
    </div></section>

    <!-- History -->
    <section class="card mb-3"><div class="card-body">
      <h2 class="h5">History</h2>
      <ul class="list-unstyled small mb-0">
        <?php foreach ($logs as $l): ?>
          <li class="border-bottom py-1"><span class="text-muted"><?= e(Time::display($l['created_at'])) ?></span> · <strong><?= e($l['status_type']) ?></strong> <?= e((string) $l['old_status']) ?> → <?= e($l['new_status']) ?> · <?= e($l['actor']) ?><?= $l['admin_name'] ? ' (' . e($l['admin_name']) . ')' : '' ?><?= (int) $l['is_manual_override'] ? ' <span class="badge text-bg-warning">override</span>' : '' ?><?= $l['reason'] ? '<br>' . e($l['reason']) : '' ?></li>
        <?php endforeach; ?>
      </ul>
    </div></section>
  </div>

  <div class="col-xl-4">
    <section class="card mb-3"><div class="card-body">
      <h2 class="h6">Customer</h2>
      <p class="mb-1"><a href="<?= e(url('admin/user.php', ['id' => $customer['id']])) ?>"><?= e($customer['name'] ?: 'Customer #' . $customer['id']) ?></a></p>
      <p class="small mb-1"><?= e(Phone::display($customer['phone'])) ?> <?= e((string) $customer['email']) ?></p>
      <p class="small mb-0">Wallet <?= e(money($customer['wallet_balance'])) ?> · <?= e($customer['status']) ?></p>
      <hr>
      <h2 class="h6">Ship to</h2>
      <p class="small mb-0"><?= e($addr['name'] ?? '') ?><?= !empty($addr['company_name']) ? ' (' . e($addr['company_name']) . ')' : '' ?><br><?= e(trim(($addr['address_line1'] ?? '') . ', ' . ($addr['address_line2'] ?? ''), ', ')) ?><br><?= e($addr['landmark'] ?? '') ?> <?= e($addr['city'] ?? '') ?>, <?= e($addr['state'] ?? '') ?> – <?= e($addr['pincode'] ?? '') ?><br><?= e($addr['phone'] ?? '') ?></p>
      <?php if ($o['notes']): ?><hr><p class="small mb-0"><strong>Customer note:</strong> <?= e($o['notes']) ?></p><?php endif; ?>
      <?php if ($o['courier_name'] || $o['tracking_number']): ?><hr><p class="small mb-0">Courier <?= e($o['courier_name']) ?> · tracking <?= e($o['tracking_number']) ?></p><?php endif; ?>
    </div></section>

    <section class="card mb-3"><div class="card-body">
      <h2 class="h6">Actions</h2>
      <?php if ($status === 'pending'): ?>
        <form method="post" class="mb-2"><?= $hidden('confirm') ?><button class="btn btn-outline-primary btn-sm w-100" type="submit">Confirm (first payment verified)</button></form>
      <?php endif; ?>
      <?php if ($status === 'confirmed'): ?>
        <form method="post" class="mb-2"><?= $hidden('processing') ?><button class="btn btn-primary btn-sm w-100" type="submit">Mark processing (packing)</button></form>
      <?php endif; ?>
      <?php if ($status === 'processing'): ?>
        <form method="post" class="border rounded p-2 mb-2"><?= $hidden('ship') ?>
          <label class="form-label small" for="courier">Courier</label><input class="form-control form-control-sm mb-2" id="courier" name="courier_name" maxlength="150" required value="<?= e($o['courier_name']) ?>">
          <label class="form-label small" for="tracking">Tracking number</label><input class="form-control form-control-sm mb-2" id="tracking" name="tracking_number" maxlength="150" required>
          <?php if ($eway): ?>
            <div class="alert alert-warning small py-1 mb-2">Order value is above the e-way bill threshold (<?= e(money(Settings::paise('eway_bill_threshold'))) ?>). Generate the e-way bill before dispatch.</div>
            <div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="eway" name="eway_ack" value="1" required><label class="form-check-label small" for="eway">E-way bill is ready</label></div>
          <?php endif; ?>
          <button class="btn btn-primary btn-sm w-100" type="submit">Ship (issues the invoice)</button>
        </form>
      <?php endif; ?>
      <?php if ($status === 'shipped'): ?>
        <form method="post" class="mb-2"><?= $hidden('deliver') ?><button class="btn btn-success btn-sm w-100" type="submit" data-confirm="Mark as delivered? Any cash-on-delivery amount is recorded as collected.">Mark delivered</button></form>
        <form method="post" class="border rounded p-2 mb-2"><?= $hidden('return') ?>
          <h3 class="h6">Return to origin (RTO)</h3>
          <div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="restock" name="restock" value="1" checked><label class="form-check-label small" for="restock">Add items back to stock</label></div>
          <label class="form-label small" for="ded">Deduction (max <?= e(money($maxDeduction)) ?>)</label><input class="form-control form-control-sm mb-2" id="ded" name="deduction" inputmode="decimal" value="<?= e(Money::toDecimal($maxDeduction)) ?>">
          <label class="form-label small" for="rto-reason">Reason</label><input class="form-control form-control-sm mb-2" id="rto-reason" name="reason" minlength="5" maxlength="1000" required>
          <button class="btn btn-outline-danger btn-sm w-100" type="submit" data-confirm="Mark as returned and refund the customer's wallet?">Mark returned</button>
        </form>
      <?php endif; ?>
      <?php if (in_array($status, ['pending', 'confirmed', 'processing'], true)): ?>
        <form method="post" class="border rounded p-2 mb-2"><?= $hidden('cancel') ?>
          <label class="form-label small" for="cancel-reason">Cancel reason</label><input class="form-control form-control-sm mb-2" id="cancel-reason" name="reason" minlength="5" maxlength="1000" required>
          <button class="btn btn-outline-danger btn-sm w-100" type="submit" data-confirm="Cancel this order? Paid amount goes to the customer's wallet.">Cancel order</button>
        </form>
        <?php if (!$anyVerified): ?>
        <form method="post" class="border rounded p-2 mb-2"><?= $hidden('shipping') ?>
          <h3 class="h6">Shipping override</h3>
          <label class="form-label small" for="ship-cost">New shipping (₹, incl. GST)</label><input class="form-control form-control-sm mb-2" id="ship-cost" name="shipping_cost" inputmode="decimal" value="<?= e($o['shipping_cost']) ?>">
          <label class="form-label small" for="ship-reason">Reason</label><input class="form-control form-control-sm mb-2" id="ship-reason" name="reason" minlength="5" maxlength="1000" required>
          <button class="btn btn-outline-secondary btn-sm w-100" type="submit">Change shipping</button>
        </form>
        <?php endif; ?>
      <?php endif; ?>
      <?php if (in_array($status, ['delivered', 'returned', 'cancelled'], true)): ?><p class="small text-muted mb-0">This order is closed.</p><?php endif; ?>
    </div></section>

    <section class="card"><div class="card-body">
      <h2 class="h6">Admin notes</h2>
      <form method="post"><?= $hidden('notes') ?>
        <label class="visually-hidden" for="admin-notes">Notes</label>
        <textarea class="form-control form-control-sm mb-2" id="admin-notes" name="admin_notes" rows="3" maxlength="5000"><?= e($o['admin_notes']) ?></textarea>
        <button class="btn btn-sm btn-outline-success" type="submit">Save notes</button>
      </form>
    </div></section>
  </div>
</div>
