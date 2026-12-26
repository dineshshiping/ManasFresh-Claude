<?php
/** @var array $order @var array $items */
$intra = $order['seller_state_code'] && $order['seller_state_code'] === $order['shipping_state_code'];
$pct = static fn($v) => rtrim(rtrim((string) $v, '0'), '.') . '%';
?>
<table class="doc-items">
  <thead>
    <tr>
      <th>#</th><th>Item</th><th>HSN</th><th class="num">Qty</th><th class="num">Rate (incl.)</th><th class="num">Taxable</th><th class="num">GST</th>
      <?php if ($intra): ?><th class="num">CGST</th><th class="num">SGST</th><?php else: ?><th class="num">IGST</th><?php endif; ?>
      <th class="num">Amount</th>
    </tr>
  </thead>
  <tbody>
    <?php foreach ($items as $i => $it): ?>
      <tr>
        <td><?= $i + 1 ?></td>
        <td><?= e($it['product_name']) ?><?= $it['product_unit'] ? ' <span class="muted">(' . e($it['product_unit']) . ')</span>' : '' ?><br><span class="muted">SKU <?= e($it['product_sku']) ?></span></td>
        <td><?= e($it['product_hsn_code'] ?? '-') ?></td>
        <td class="num"><?= (int) $it['quantity'] ?></td>
        <td class="num"><?= e(money($it['unit_price'])) ?></td>
        <td class="num"><?= e(money($it['taxable_amount'])) ?></td>
        <td class="num"><?= e($pct($it['gst_percent'])) ?></td>
        <?php if ($intra): ?><td class="num"><?= e(money($it['cgst_amount'])) ?></td><td class="num"><?= e(money($it['sgst_amount'])) ?></td><?php else: ?><td class="num"><?= e(money($it['igst_amount'])) ?></td><?php endif; ?>
        <td class="num"><?= e(money($it['total'])) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if ($order['shipping_cost'] !== '0.00'): ?>
      <tr>
        <td><?= count($items) + 1 ?></td>
        <td>Shipping &amp; handling<?= $order['shipping_rate_type'] === 'cod' ? ' (incl. COD fee)' : '' ?></td>
        <td><?= e($order['shipping_hsn_code'] ?? '-') ?></td>
        <td class="num">1</td>
        <td class="num"><?= e(money($order['shipping_cost'])) ?></td>
        <td class="num"><?= e(money($order['shipping_taxable_amount'])) ?></td>
        <td class="num"><?= e($pct($order['shipping_gst_percent'])) ?></td>
        <?php if ($intra): ?><td class="num"><?= e(money($order['shipping_cgst_amount'])) ?></td><td class="num"><?= e(money($order['shipping_sgst_amount'])) ?></td><?php else: ?><td class="num"><?= e(money($order['shipping_igst_amount'])) ?></td><?php endif; ?>
        <td class="num"><?= e(money($order['shipping_cost'])) ?></td>
      </tr>
    <?php endif; ?>
  </tbody>
  <tfoot>
    <tr><th colspan="5" class="num">Total</th><th class="num"><?= e(money($order['taxable_amount'])) ?></th><th></th>
      <?php if ($intra): ?><th class="num"><?= e(money($order['cgst_amount'])) ?></th><th class="num"><?= e(money($order['sgst_amount'])) ?></th><?php else: ?><th class="num"><?= e(money($order['igst_amount'])) ?></th><?php endif; ?>
      <th class="num"><?= e(money($order['final_amount'])) ?></th></tr>
  </tfoot>
</table>
