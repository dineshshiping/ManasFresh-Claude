<?php
/** @var array $receipt @var ?array $order @var ?array $customer @var array $site @var ?array $seller */
use ManasFresh\Core\Money;
use ManasFresh\Core\Phone;
use ManasFresh\Core\Time;
$s = $order ? ['legal_name' => $order['seller_legal_name'], 'gstin' => $order['seller_gstin'], 'address' => $order['seller_address'], 'state' => $order['seller_state'], 'state_code' => $order['seller_state_code']] : $seller;
$methods = ['upi' => 'UPI', 'bank_transfer' => 'Bank transfer', 'wallet top-up' => 'UPI / bank transfer (wallet top-up)'];
?>
<header class="doc-head">
  <div class="seller">
    <h1 class="doc-title">Payment Receipt</h1>
    <p class="strong"><?= e($s['legal_name']) ?></p>
    <p><?= nl2br(e($s['address'])) ?></p>
    <?php if ($s['gstin']): ?><p>GSTIN: <strong><?= e($s['gstin']) ?></strong></p><?php endif; ?>
    <?php if ($s['state']): ?><p>State: <?= e($s['state']) ?> (<?= e($s['state_code']) ?>)</p><?php endif; ?>
  </div>
  <table class="doc-meta">
    <tr><th>Receipt no.</th><td><?= e($receipt['number']) ?></td></tr>
    <tr><th>Date</th><td><?= e(Time::displayDate($receipt['date'])) ?></td></tr>
  </table>
</header>
<table class="doc-totals">
  <tr><th>Received from</th><td><?= e($customer['name'] ?? 'Customer') ?><?= !empty($customer['phone']) ? ' (' . e(Phone::mask($customer['phone'])) . ')' : '' ?></td></tr>
  <tr><th>Against</th><td><?= e($receipt['against']) ?><?= $receipt['purpose'] === 'advance' ? ' – advance payment' : ($receipt['purpose'] === 'balance' ? ' – balance payment' : '') ?></td></tr>
  <tr><th>Mode</th><td><?= e($methods[$receipt['method']] ?? $receipt['method']) ?></td></tr>
  <?php if ($receipt['reference']): ?><tr><th>Reference</th><td><?= e($receipt['reference']) ?></td></tr><?php endif; ?>
  <tr class="strong"><th>Amount received</th><td class="num"><?= e(money($receipt['amount'])) ?></td></tr>
</table>
<p class="doc-words">Amount in words: <?= e(Money::inWords(Money::toPaise($receipt['amount']))) ?></p>
<?php if ($order && $receipt['purpose'] === 'advance'): ?><p class="muted">Advance received for the supply of goods under order <?= e($order['order_number']) ?> (order value <?= e(money($order['final_amount'])) ?>, prices inclusive of GST).</p><?php endif; ?>
<footer class="doc-foot"><p>This is a computer-generated receipt and needs no signature.</p></footer>
