<?php /** @var array $rows @var array $totals @var string $balances @var string $held */ ?>
<h1 class="h3 mb-3">Wallet reconciliation</h1>
<div class="row g-3 mb-3">
  <div class="col-md-3"><div class="card card-body"><span class="small text-muted">Total credits</span><strong><?= e(money($totals['credits'])) ?></strong></div></div>
  <div class="col-md-3"><div class="card card-body"><span class="small text-muted">Total debits</span><strong><?= e(money($totals['debits'])) ?></strong></div></div>
  <div class="col-md-3"><div class="card card-body"><span class="small text-muted">Sum of wallet balances</span><strong><?= e(money($balances)) ?></strong></div></div>
  <div class="col-md-3"><div class="card card-body"><span class="small text-muted">Withdrawals on hold</span><strong><?= e(money($held)) ?></strong></div></div>
</div>
<?php if (!$rows): ?>
  <div class="alert alert-success">Every user's wallet balance equals credits − debits in the ledger.</div>
<?php else: ?>
  <div class="alert alert-danger">Mismatches found:</div>
  <table class="table table-sm bg-white"><thead><tr><th>User</th><th class="num">Balance</th><th class="num">Credits</th><th class="num">Debits</th><th class="num">Ledger balance</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td><a href="<?= e(url('admin/user.php', ['id' => $r['id']])) ?>">#<?= (int) $r['id'] ?> <?= e($r['name']) ?></a></td><td class="num"><?= e(money($r['wallet_balance'])) ?></td><td class="num"><?= e(money($r['credits'])) ?></td><td class="num"><?= e(money($r['debits'])) ?></td><td class="num"><?= e(money(\ManasFresh\Core\Money::toDecimal(\ManasFresh\Core\Money::toPaise($r['credits']) - \ManasFresh\Core\Money::toPaise($r['debits'])))) ?></td></tr><?php endforeach; ?>
  </tbody></table>
<?php endif; ?>
