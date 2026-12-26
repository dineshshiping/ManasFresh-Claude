<?php
/** @var array $hsn_summary @var array $order */
$intra = $order['seller_state_code'] && $order['seller_state_code'] === $order['shipping_state_code'];
?>
<h2 class="doc-sub">HSN summary</h2>
<table class="doc-items doc-hsn">
  <thead><tr><th>HSN</th><th class="num">Rate</th><th class="num">Taxable</th><?php if ($intra): ?><th class="num">CGST</th><th class="num">SGST</th><?php else: ?><th class="num">IGST</th><?php endif; ?></tr></thead>
  <tbody>
    <?php foreach ($hsn_summary as $h): ?>
      <tr><td><?= e($h['hsn']) ?></td><td class="num"><?= e(rtrim(rtrim((string) $h['rate'], '0'), '.')) ?>%</td><td class="num"><?= e(money($h['taxable'])) ?></td>
      <?php if ($intra): ?><td class="num"><?= e(money($h['cgst'])) ?></td><td class="num"><?= e(money($h['sgst'])) ?></td><?php else: ?><td class="num"><?= e(money($h['igst'])) ?></td><?php endif; ?></tr>
    <?php endforeach; ?>
  </tbody>
</table>
