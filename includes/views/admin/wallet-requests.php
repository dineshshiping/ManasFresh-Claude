<?php /** @var array $rows @var string $status @var ?string $type @var ?array $revealed @var int $adminId */
use ManasFresh\Core\Phone;
use ManasFresh\Core\Time;
?>
<div class="d-flex justify-content-between align-items-center mb-3"><h1 class="h3 mb-0">Wallet requests</h1><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('admin/wallet-reconciliation.php')) ?>">Reconciliation report</a></div>
<ul class="nav nav-pills mb-3">
  <?php foreach (['pending', 'approved', 'rejected', 'cancelled', 'all'] as $s): ?><li class="nav-item"><a class="nav-link <?= $status === $s ? 'active' : '' ?>" href="<?= e(url('admin/wallet-requests.php', ['status' => $s, 'type' => $type])) ?>"><?= e(ucfirst($s)) ?></a></li><?php endforeach; ?>
  <li class="nav-item ms-3"><a class="nav-link <?= $type === 'topup' ? 'active' : '' ?>" href="<?= e(url('admin/wallet-requests.php', ['status' => $status, 'type' => 'topup'])) ?>">Top-ups</a></li>
  <li class="nav-item"><a class="nav-link <?= $type === 'withdrawal' ? 'active' : '' ?>" href="<?= e(url('admin/wallet-requests.php', ['status' => $status, 'type' => 'withdrawal'])) ?>">Withdrawals</a></li>
</ul>
<?php foreach ($rows as $w): ?>
  <div class="card mb-2"><div class="card-body">
    <div class="d-flex flex-wrap justify-content-between gap-2">
      <div><strong>WR-<?= (int) $w['id'] ?></strong> · <?= $w['request_type'] === 'topup' ? 'Top-up' : 'Withdrawal' ?> · <strong><?= e(money($w['amount'])) ?></strong> · <?= e(label_status($w['status'])) ?>
        <div class="small text-muted"><a href="<?= e(url('admin/user.php', ['id' => $w['user_id']])) ?>"><?= e($w['name'] ?: 'Customer #' . $w['user_id']) ?></a> <?= e(Phone::display($w['phone'])) ?> · wallet <?= e(money($w['wallet_balance'])) ?> · <?= e(Time::display($w['created_at'])) ?></div>
        <?php if ($w['reference_note']): ?><div class="small">Note: <?= e($w['reference_note']) ?></div><?php endif; ?>
        <?php if ($w['payout_reference']): ?><div class="small">UTR: <?= e($w['payout_reference']) ?></div><?php endif; ?>
        <?php if ($w['admin_notes']): ?><div class="small text-muted">Admin: <?= e($w['admin_notes']) ?></div><?php endif; ?>
        <?php if ($w['receipt_number']): ?><div class="small">Receipt <a href="<?= e(url('admin/document.php', ['type' => 'receipt', 'wallet_request_id' => $w['id']])) ?>" target="_blank" rel="noopener"><?= e($w['receipt_number']) ?></a></div><?php endif; ?>
      </div>
      <div class="text-end">
        <?php if ($w['payment_proof']): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('admin/proof.php', ['wallet_request_id' => $w['id']])) ?>">Download screenshot</a><?php endif; ?>
        <?php if ($w['request_type'] === 'withdrawal' && $w['payout_details']): ?>
          <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="reveal"><input type="hidden" name="id" value="<?= (int) $w['id'] ?>"><button class="btn btn-sm btn-outline-secondary">Show payout details (<?= e(label_status($w['payout_method'])) ?>)</button></form>
        <?php endif; ?>
      </div>
    </div>
    <?php if ($revealed && (int) $revealed['id'] === (int) $w['id'] && $revealed['details']): ?>
      <div class="alert alert-info small mt-2 mb-0"><?php foreach ($revealed['details'] as $k => $val): ?><div><?= e(label_status($k)) ?>: <strong class="user-select-all"><?= e($val) ?></strong></div><?php endforeach; ?></div>
    <?php endif; ?>
    <?php if ($w['status'] === 'pending'): ?>
      <?php if ((int) $w['user_id'] === $adminId): ?><p class="small text-danger mt-2 mb-0">You cannot process your own request.</p><?php else: ?>
      <div class="row g-2 mt-2">
        <div class="col-md-6"><form method="post" class="d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?= (int) $w['id'] ?>">
          <?php if ($w['request_type'] === 'withdrawal'): ?><label class="visually-hidden" for="utr<?= (int) $w['id'] ?>">UTR</label><input class="form-control form-control-sm" id="utr<?= (int) $w['id'] ?>" name="payout_reference" maxlength="150" required placeholder="Payout UTR / reference"><?php else: ?><label class="visually-hidden" for="an<?= (int) $w['id'] ?>">Note</label><input class="form-control form-control-sm" id="an<?= (int) $w['id'] ?>" name="admin_notes" maxlength="500" placeholder="Note (optional)"><?php endif; ?>
          <button class="btn btn-sm btn-success text-nowrap" data-confirm="<?= $w['request_type'] === 'topup' ? 'Credit ' . e(money($w['amount'])) . ' to the wallet?' : 'Confirm the payout was sent?' ?>"><?= $w['request_type'] === 'topup' ? 'Approve & credit' : 'Mark paid out' ?></button></form></div>
        <div class="col-md-6"><form method="post" class="d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="reject"><input type="hidden" name="id" value="<?= (int) $w['id'] ?>">
          <label class="visually-hidden" for="rj<?= (int) $w['id'] ?>">Reason</label><input class="form-control form-control-sm" id="rj<?= (int) $w['id'] ?>" name="reason" minlength="5" maxlength="1000" required placeholder="Reject reason (shown to customer)">
          <button class="btn btn-sm btn-outline-danger text-nowrap">Reject</button></form></div>
      </div>
      <?php endif; ?>
    <?php endif; ?>
  </div></div>
<?php endforeach; ?>
<?php if (!$rows): ?><p class="text-muted">No requests.</p><?php endif; ?>
