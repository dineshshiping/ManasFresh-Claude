<?php
/** @var array $order @var array $address @var array $customer @var string $title @var array $meta rows [label => value] */
use ManasFresh\Core\Time;
?>
<header class="doc-head">
  <div class="seller">
    <h1 class="doc-title"><?= e($title) ?></h1>
    <p class="strong"><?= e($order['seller_legal_name']) ?></p>
    <p><?= nl2br(e($order['seller_address'])) ?></p>
    <?php if ($order['seller_gstin']): ?><p>GSTIN: <strong><?= e($order['seller_gstin']) ?></strong></p><?php endif; ?>
    <?php if ($order['seller_state']): ?><p>State: <?= e($order['seller_state']) ?> (<?= e($order['seller_state_code']) ?>)</p><?php endif; ?>
  </div>
  <table class="doc-meta">
    <?php foreach ($meta as $label => $value): ?>
      <tr><th><?= e($label) ?></th><td><?= e($value) ?></td></tr>
    <?php endforeach; ?>
  </table>
</header>
<section class="doc-parties">
  <div>
    <h2>Bill to / Ship to</h2>
    <?php if (!empty($address['company_name'])): ?><p class="strong"><?= e($address['company_name']) ?></p><?php endif; ?>
    <p class="<?= empty($address['company_name']) ? 'strong' : '' ?>"><?= e($address['name'] ?? ($customer['name'] ?? '')) ?></p>
    <p><?= e($address['address_line1'] ?? '') ?><?= !empty($address['address_line2']) ? ', ' . e($address['address_line2']) : '' ?></p>
    <?php if (!empty($address['landmark'])): ?><p><?= e($address['landmark']) ?></p><?php endif; ?>
    <p><?= e($address['city'] ?? '') ?>, <?= e($address['state'] ?? '') ?> (<?= e($address['state_code'] ?? '') ?>) – <?= e($address['pincode'] ?? '') ?></p>
    <?php if (!empty($address['phone'])): ?><p>Phone: <?= e($address['phone']) ?></p><?php endif; ?>
    <?php if (!empty($order['buyer_gstin'])): ?><p>GSTIN: <strong><?= e($order['buyer_gstin']) ?></strong></p><?php endif; ?>
  </div>
  <div>
    <h2>Supply</h2>
    <p>Place of supply: <?= e($order['place_of_supply']) ?></p>
    <p>Order: <?= e($order['order_number']) ?> (<?= e(Time::displayDate($order['created_at'])) ?>)</p>
    <p>Tax type: <?= ($order['seller_state_code'] && $order['seller_state_code'] === $order['shipping_state_code']) ? 'Intra-state (CGST + SGST)' : 'Inter-state (IGST)' ?></p>
  </div>
</section>
