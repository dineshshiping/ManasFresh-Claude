<?php
/** @var array $order @var array $items @var array $address @var array $payments */
use ManasFresh\Core\Time;
$codDue = 0;
foreach ($payments as $p) {
    if ($p['method'] === 'cod_cash' && $p['status'] !== 'verified') {
        $codDue += \ManasFresh\Core\Money::toPaise($p['amount']);
    }
}
?>
<header class="doc-head">
  <div class="seller">
    <h1 class="doc-title">Order Summary / Packing Slip</h1>
    <p class="strong"><?= e($order['seller_legal_name']) ?></p>
    <p class="muted">Not a tax invoice.</p>
  </div>
  <table class="doc-meta">
    <tr><th>Order</th><td><?= e($order['order_number']) ?></td></tr>
    <tr><th>Date</th><td><?= e(Time::displayDate($order['created_at'])) ?></td></tr>
    <tr><th>Weight</th><td><?= e($order['chargeable_weight_kg']) ?> kg (chargeable)</td></tr>
    <tr><th>Zone</th><td><?= e($order['shipping_zone_name']) ?></td></tr>
  </table>
</header>
<section class="doc-parties"><div>
  <h2>Ship to</h2>
  <p class="strong"><?= e($address['name'] ?? '') ?></p>
  <p><?= e($address['address_line1'] ?? '') ?><?= !empty($address['address_line2']) ? ', ' . e($address['address_line2']) : '' ?></p>
  <?php if (!empty($address['landmark'])): ?><p><?= e($address['landmark']) ?></p><?php endif; ?>
  <p><?= e($address['city'] ?? '') ?>, <?= e($address['state'] ?? '') ?> – <?= e($address['pincode'] ?? '') ?></p>
  <p>Phone: <?= e($address['phone'] ?? '') ?></p>
</div><div>
  <h2>Collect on delivery</h2>
  <p class="big"><?= $codDue > 0 ? e(money($codDue)) : 'Nothing (prepaid)' ?></p>
  <?php if ($order['notes']): ?><p>Customer note: <?= e($order['notes']) ?></p><?php endif; ?>
</div></section>
<table class="doc-items">
  <thead><tr><th>#</th><th>Item</th><th>SKU</th><th class="num">Qty</th><th>Packed</th></tr></thead>
  <tbody>
  <?php foreach ($items as $i => $it): ?>
    <tr><td><?= $i + 1 ?></td><td><?= e($it['product_name']) ?> <?= $it['product_unit'] ? '(' . e($it['product_unit']) . ')' : '' ?></td><td><?= e($it['product_sku']) ?></td><td class="num"><?= (int) $it['quantity'] ?></td><td>☐</td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
