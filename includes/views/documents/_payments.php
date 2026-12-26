<?php
/** @var array $order @var array $payments */
use ManasFresh\Core\Time;
$label = ['wallet' => 'Wallet', 'upi' => 'UPI', 'bank_transfer' => 'Bank transfer', 'cod_cash' => 'Cash on delivery', null => 'Not chosen'];
?>
<h2 class="doc-sub">Payment</h2>
<p>Plan: <strong><?= $order['payment_plan'] === 'partial_advance' ? 'Partial advance' . ($order['balance_mode'] === 'cod' ? ' (balance on delivery)' : ' (balance online before dispatch)') : 'Full payment' ?></strong></p>
<table class="doc-items">
  <thead><tr><th>Part</th><th>Method</th><th class="num">Amount</th><th>Status</th><th>Date</th><th>Receipt</th></tr></thead>
  <tbody>
  <?php foreach ($payments as $p): ?>
    <tr>
      <td><?= e(ucfirst($p['purpose'])) ?></td>
      <td><?= e($label[$p['method']] ?? $p['method']) ?></td>
      <td class="num"><?= e(money($p['amount'])) ?></td>
      <td><?= $p['status'] === 'verified' ? 'Received' : ($p['method'] === 'cod_cash' && $p['status'] === 'awaiting_payment' ? 'Due on delivery' : e(label_status($p['status']))) ?></td>
      <td><?= e(Time::displayDate($p['verified_at'])) ?></td>
      <td><?= e($p['receipt_number'] ?? '') ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
