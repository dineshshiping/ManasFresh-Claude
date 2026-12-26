<?php
/** @var array $order @var array $items @var array $address @var ?array $customer @var array $hsn_summary @var string $title */
use ManasFresh\Core\Money;
use ManasFresh\Core\Time;
$meta = ['Number' => $order['credit_note_number'], 'Date' => Time::displayDate($order['credit_note_date']), 'Against invoice' => $order['invoice_number'], 'Invoice date' => Time::displayDate($order['invoice_date'])];
require __DIR__ . '/_parties.php';
?>
<p>Reason: Goods returned to origin (RTO)<?= $order['cancel_reason'] ? ' – ' . e($order['cancel_reason']) : '' ?>.</p>
<?php require __DIR__ . '/_items.php'; ?>
<?php if ($order['invoice_type'] === 'tax_invoice') { require __DIR__ . '/_hsn.php'; } ?>
<table class="doc-totals">
  <tr><th>Credit note value (full invoice value)</th><td class="num"><?= e(money($order['final_amount'])) ?></td></tr>
  <tr><th>Amount paid by customer</th><td class="num"><?= e(money($order['amount_paid'])) ?></td></tr>
  <tr><th>RTO charge retained</th><td class="num"><?= e(money($order['rto_deduction_amount'])) ?></td></tr>
  <tr class="strong"><th>Refunded to wallet</th><td class="num"><?= e(money($order['amount_refunded'])) ?></td></tr>
</table>
<p class="doc-words">Credit value in words: <?= e(Money::inWords(Money::toPaise($order['final_amount']))) ?></p>
<footer class="doc-foot"><p>This is a computer-generated document and needs no signature.</p></footer>
