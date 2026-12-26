<?php
/** @var array $order @var array $items @var array $payments @var array $address @var ?array $customer @var array $hsn_summary @var string $title */
use ManasFresh\Core\Money;
use ManasFresh\Core\Time;
$meta = ['Number' => $order['invoice_number'], 'Date' => Time::displayDate($order['invoice_date']), 'Courier' => (string) $order['courier_name'], 'Tracking' => (string) $order['tracking_number']];
require __DIR__ . '/_parties.php';
require __DIR__ . '/_items.php';
?>
<p class="doc-words">Amount in words: <?= e(Money::inWords(Money::toPaise($order['final_amount']))) ?></p>
<?php if ($order['invoice_type'] === 'tax_invoice') { require __DIR__ . '/_hsn.php'; } ?>
<?php require __DIR__ . '/_payments.php'; ?>
<footer class="doc-foot">
  <?php if ($order['invoice_type'] === 'bill_of_supply'): ?><p>Bill of Supply: supply of goods on which no GST is payable.</p><?php endif; ?>
  <?php if ($order['invoice_type'] === 'sales_bill'): ?><p>Sales bill: the seller does not charge GST on this supply.</p><?php endif; ?>
  <?php if ($order['invoice_type'] === 'tax_invoice'): ?><p>Prices are inclusive of GST. Tax is payable on reverse charge: No.</p><?php endif; ?>
  <p>This is a computer-generated document and needs no signature.</p>
</footer>
