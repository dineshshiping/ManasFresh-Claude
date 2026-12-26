<?php
/** @var array $rows @var array $f @var int $page @var int $pages @var int $total */
use ManasFresh\Core\Phone;
use ManasFresh\Core\Time;
$sel = static function (string $name, array $opts, ?string $cur): string {
    $h = '<select class="form-select form-select-sm" name="' . e($name) . '" id="f-' . e($name) . '"><option value="">Any</option>';
    foreach ($opts as $v => $l) {
        $h .= '<option value="' . e($v) . '"' . ($cur === (string) $v ? ' selected' : '') . '>' . e($l) . '</option>';
    }
    return $h . '</select>';
};
$opt = static fn(array $a) => array_combine($a, array_map('label_status', $a));
?>
<h1 class="h3 mb-3">Orders <span class="text-muted fs-6"><?= (int) $total ?></span></h1>
<form class="card card-body mb-3" method="get">
  <div class="row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small" for="f-q">Search</label><input class="form-control form-control-sm" id="f-q" name="q" value="<?= e($f['q']) ?>" placeholder="Order no., phone, name, invoice no."></div>
    <div class="col-md-2"><label class="form-label small" for="f-status">Order status</label><?= $sel('status', $opt(['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'returned', 'cancelled']), $f['status']) ?></div>
    <div class="col-md-2"><label class="form-label small" for="f-payment_status">Payment status</label><?= $sel('payment_status', $opt(['pending', 'proof_uploaded', 'partially_paid', 'paid', 'failed', 'refunded', 'partially_refunded', 'retained', 'void']), $f['payment_status']) ?></div>
    <div class="col-md-2"><label class="form-label small" for="f-pay_row">Payment rows</label><?= $sel('pay_row', ['proof_uploaded' => 'Proof to verify', 'rejected' => 'Proof rejected', 'cod_due' => 'COD to collect'], $f['pay_row']) ?></div>
    <div class="col-md-1"><label class="form-label small" for="f-plan">Plan</label><?= $sel('plan', ['full' => 'Full', 'partial_advance' => 'Partial'], $f['plan']) ?></div>
    <div class="col-md-2"><label class="form-label small" for="f-method">Method</label><?= $sel('method', ['wallet' => 'Wallet', 'upi' => 'UPI', 'bank_transfer' => 'Bank', 'cod' => 'COD'], $f['method']) ?></div>
    <div class="col-md-2"><label class="form-label small" for="f-from">From</label><input type="date" class="form-control form-control-sm" id="f-from" name="from" value="<?= e($f['from']) ?>"></div>
    <div class="col-md-2"><label class="form-label small" for="f-to">To</label><input type="date" class="form-control form-control-sm" id="f-to" name="to" value="<?= e($f['to']) ?>"></div>
    <div class="col-md-2 form-check ms-2"><input class="form-check-input" type="checkbox" id="f-overdue" name="overdue" value="1" <?= $f['overdue'] === '1' ? 'checked' : '' ?>><label class="form-check-label small" for="f-overdue">Balance overdue</label></div>
    <div class="col-md-2"><button class="btn btn-success btn-sm" type="submit">Filter</button> <a class="btn btn-link btn-sm" href="<?= e(url('admin/orders.php')) ?>">Reset</a></div>
  </div>
</form>
<div class="table-responsive"><table class="table table-sm table-hover bg-white">
  <thead><tr><th>Order</th><th>Date</th><th>Customer</th><th>Plan / method</th><th>Status</th><th>Payment</th><th class="num">Total</th><th class="num">Paid</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $o): ?>
    <tr>
      <td><a href="<?= e(url('admin/order.php', ['id' => $o['id']])) ?>"><?= e($o['order_number']) ?></a><?= $o['invoice_number'] ? '<div class="small text-muted">' . e($o['invoice_number']) . '</div>' : '' ?></td>
      <td class="small"><?= e(Time::display($o['created_at'])) ?></td>
      <td><?= e($o['customer_name'] ?: '—') ?><div class="small text-muted"><?= e(Phone::display($o['customer_phone'])) ?></div></td>
      <td class="small"><?= $o['payment_plan'] === 'partial_advance' ? 'Partial (' . e($o['balance_mode']) . ')' : 'Full' ?> · <?= e(label_status($o['payment_method'])) ?></td>
      <td><?= e(label_status($o['order_status'])) ?></td>
      <td><?= e(label_status($o['payment_status'])) ?></td>
      <td class="num"><?= e(money($o['final_amount'])) ?></td>
      <td class="num"><?= e(money($o['amount_paid'])) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="8" class="text-muted">No orders match.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?php $path = 'admin/orders.php'; $query = array_filter($f, static fn($v) => $v !== ''); require __DIR__ . '/_pager.php'; ?>
