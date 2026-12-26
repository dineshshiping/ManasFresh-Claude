<?php
/** @var array $sales @var array $m @var array $low @var array $recent */
use ManasFresh\Core\Time;
?>
<h1 class="h3 mb-4">Dashboard</h1>
<div class="row g-3 mb-4">
  <?php foreach ($sales as $s): ?>
    <div class="col-md-4"><a class="card metric-card h-100 text-decoration-none" href="<?= e(url('admin/orders.php', ['from' => $s['from'], 'to' => $s['to']])) ?>"><div class="card-body">
      <p class="text-muted small mb-1">Sales – <?= e($s['label']) ?></p>
      <p class="value mb-0 text-dark"><?= e(money($s['total'])) ?></p>
      <p class="small text-muted mb-0"><?= (int) $s['count'] ?> order(s) · advance collected <?= e(money($s['advance'])) ?></p>
    </div></a></div>
  <?php endforeach; ?>
</div>
<div class="row g-3 mb-4">
  <?php foreach ([
      ['Proofs to verify', $m['proofs'], url('admin/orders.php', ['pay_row' => 'proof_uploaded']), 'info'],
      ['Proofs rejected', $m['rejected'], url('admin/orders.php', ['pay_row' => 'rejected']), 'danger'],
      ['COD to collect', money($m['cod_due']) . ' (' . $m['cod_due_count'] . ')', url('admin/orders.php', ['pay_row' => 'cod_due']), 'warning'],
      ['Balance overdue', $m['overdue'], url('admin/orders.php', ['overdue' => '1']), 'danger'],
      ['To pack / ship', $m['to_ship'], url('admin/orders.php', ['status' => 'confirmed']), 'primary'],
      ['Awaiting payment', $m['pending_orders'], url('admin/orders.php', ['status' => 'pending']), 'secondary'],
      ['Wallet requests', $m['wallet_requests'], url('admin/wallet-requests.php', ['status' => 'pending']), 'success'],
      ['Failed emails', $m['failed_emails'], url('admin/email-outbox.php', ['status' => 'failed']), 'secondary'],
  ] as [$l, $v, $h, $c]): ?>
    <div class="col-6 col-md-3"><a class="card metric-card h-100 text-decoration-none border-<?= e($c) ?>" href="<?= e($h) ?>"><div class="card-body">
      <p class="text-muted small mb-1"><?= e($l) ?></p><p class="value mb-0 text-<?= e($c) ?>"><?= e((string) $v) ?></p>
    </div></a></div>
  <?php endforeach; ?>
</div>
<div class="row g-3">
  <div class="col-lg-7"><div class="card"><div class="card-body">
    <h2 class="h6">Recent orders</h2>
    <table class="table table-sm"><thead><tr><th>Order</th><th>Date</th><th>Status</th><th>Payment</th><th class="num">Total</th></tr></thead><tbody>
      <?php foreach ($recent as $o): ?>
        <tr><td><a href="<?= e(url('admin/order.php', ['id' => $o['id']])) ?>"><?= e($o['order_number']) ?></a><?= $o['payment_plan'] === 'partial_advance' ? ' <span class="badge text-bg-light">PA</span>' : '' ?></td><td class="small"><?= e(Time::display($o['created_at'])) ?></td><td><?= e(label_status($o['order_status'])) ?></td><td><?= e(label_status($o['payment_status'])) ?></td><td class="num"><?= e(money($o['final_amount'])) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$recent): ?><tr><td colspan="5" class="text-muted">No orders yet.</td></tr><?php endif; ?>
    </tbody></table>
  </div></div></div>
  <div class="col-lg-5"><div class="card"><div class="card-body">
    <h2 class="h6">Low stock</h2>
    <table class="table table-sm"><tbody>
      <?php foreach ($low as $p): ?><tr><td><a href="<?= e(url('admin/product.php', ['id' => $p['id']])) ?>"><?= e($p['name']) ?></a> <span class="small text-muted"><?= e($p['sku']) ?></span></td><td class="num <?= (int) $p['stock'] === 0 ? 'text-danger fw-bold' : '' ?>"><?= (int) $p['stock'] ?></td></tr><?php endforeach; ?>
      <?php if (!$low): ?><tr><td class="text-muted">All good.</td></tr><?php endif; ?>
    </tbody></table>
  </div></div></div>
</div>
