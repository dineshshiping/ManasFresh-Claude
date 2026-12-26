<?php /** @var array $u @var array $orders @var array $tx @var array $addresses @var ?string $blocker */ use ManasFresh\Core\Phone; use ManasFresh\Core\Time; ?>
<h1 class="h3 mb-3"><?= e($u['name'] ?: 'Customer #' . $u['id']) ?> <span class="badge text-bg-secondary fs-6"><?= e($u['anonymized_at'] ? 'deleted' : $u['status']) ?></span></h1>
<div class="row g-3">
  <div class="col-lg-4">
    <div class="card mb-3"><div class="card-body small">
      <p class="mb-1">Phone: <?= e(Phone::display($u['phone'])) ?></p><p class="mb-1">Email: <?= e($u['email'] ?: '—') ?></p>
      <p class="mb-1">Wallet: <strong><?= e(money($u['wallet_balance'])) ?></strong></p>
      <p class="mb-1">Joined <?= e(Time::display($u['created_at'])) ?> · last login <?= e(Time::display($u['last_login_at'])) ?></p>
    </div></div>
    <?php if (!$u['anonymized_at']): ?>
    <form method="post" class="card card-body mb-3"><?= csrf_field() ?><input type="hidden" name="action" value="status">
      <label class="form-label small" for="st">Account status (changing it signs the customer out)</label>
      <div class="d-flex gap-2"><select class="form-select form-select-sm" id="st" name="status"><?php foreach (['active', 'inactive', 'blocked'] as $s): ?><option <?= $u['status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select><button class="btn btn-sm btn-outline-success">Save</button></div>
    </form>
    <form method="post" class="card card-body mb-3"><?= csrf_field() ?><input type="hidden" name="action" value="phone">
      <h2 class="h6">Change phone (lost number)</h2>
      <label class="form-label small" for="ph">New mobile</label><input class="form-control form-control-sm mb-2" id="ph" name="phone" maxlength="14" required>
      <label class="form-label small" for="phr">Reason / identity check done</label><input class="form-control form-control-sm mb-2" id="phr" name="reason" minlength="5" maxlength="1000" required>
      <button class="btn btn-sm btn-outline-warning" data-confirm="Change this customer's mobile number?">Change phone</button>
    </form>
    <form method="post" class="card card-body mb-3"><?= csrf_field() ?><input type="hidden" name="action" value="wallet">
      <h2 class="h6">Manual wallet adjustment</h2>
      <div class="d-flex gap-2 mb-2"><select class="form-select form-select-sm" name="type" aria-label="Type"><option value="credit">Credit</option><option value="debit">Debit</option></select><input class="form-control form-control-sm" name="amount" inputmode="decimal" placeholder="Amount ₹" required aria-label="Amount"></div>
      <label class="form-label small" for="wr">Reason (audited)</label><input class="form-control form-control-sm mb-2" id="wr" name="reason" minlength="5" maxlength="1000" required>
      <button class="btn btn-sm btn-outline-success" data-confirm="Apply this wallet adjustment?">Apply</button>
    </form>
    <form method="post" class="card card-body"><?= csrf_field() ?><input type="hidden" name="action" value="anonymize">
      <h2 class="h6">Anonymise (delete personal data)</h2>
      <?php if ($blocker): ?><p class="small text-muted mb-0"><?= e($blocker) ?></p><?php else: ?><button class="btn btn-sm btn-outline-danger" data-confirm="Anonymise this customer? This cannot be undone.">Anonymise customer</button><?php endif; ?>
    </form>
    <?php endif; ?>
  </div>
  <div class="col-lg-8">
    <div class="card mb-3"><div class="card-body"><h2 class="h6">Orders</h2><table class="table table-sm"><tbody>
      <?php foreach ($orders as $o): ?><tr><td><a href="<?= e(url('admin/order.php', ['id' => $o['id']])) ?>"><?= e($o['order_number']) ?></a></td><td class="small"><?= e(Time::display($o['created_at'])) ?></td><td><?= e(label_status($o['order_status'])) ?></td><td><?= e(label_status($o['payment_status'])) ?></td><td class="num"><?= e(money($o['final_amount'])) ?></td></tr><?php endforeach; ?>
      <?php if (!$orders): ?><tr><td class="text-muted">No orders.</td></tr><?php endif; ?></tbody></table></div></div>
    <div class="card mb-3"><div class="card-body"><h2 class="h6">Wallet ledger</h2><table class="table table-sm"><tbody>
      <?php foreach ($tx as $t): ?><tr><td class="small"><?= e(Time::display($t['created_at'])) ?></td><td><?= e($t['description']) ?></td><td class="num <?= $t['type'] === 'credit' ? 'text-success' : 'text-danger' ?>"><?= $t['type'] === 'credit' ? '+' : '−' ?><?= e(money($t['amount'])) ?></td><td class="num"><?= e(money($t['balance_after'])) ?></td></tr><?php endforeach; ?>
      <?php if (!$tx): ?><tr><td class="text-muted">No transactions.</td></tr><?php endif; ?></tbody></table></div></div>
    <div class="card"><div class="card-body"><h2 class="h6">Addresses</h2><?php foreach ($addresses as $a): ?><p class="small mb-2"><?= e($a['name']) ?>, <?= e($a['address_line1']) ?>, <?= e($a['city']) ?>, <?= e($a['state']) ?> – <?= e($a['pincode']) ?> <?= $a['gstin'] ? '· GSTIN ' . e($a['gstin']) : '' ?></p><?php endforeach; ?><?php if (!$addresses): ?><p class="small text-muted mb-0">None.</p><?php endif; ?></div></div>
  </div>
</div>
