<?php /** @var array $rows @var string $q @var int $page @var int $pages */ use ManasFresh\Core\Phone; use ManasFresh\Core\Time; ?>
<h1 class="h3 mb-3">Customers</h1>
<form class="row g-2 mb-3" method="get"><div class="col-md-4"><label class="visually-hidden" for="q">Search</label><input class="form-control form-control-sm" id="q" name="q" value="<?= e($q) ?>" placeholder="Name, email or phone"></div><div class="col-auto"><button class="btn btn-sm btn-outline-success">Search</button></div></form>
<table class="table table-sm bg-white"><thead><tr><th>#</th><th>Name</th><th>Phone</th><th>Email</th><th>Status</th><th class="num">Wallet</th><th class="num">Orders</th><th>Joined</th></tr></thead><tbody>
<?php foreach ($rows as $u): ?><tr><td><?= (int) $u['id'] ?></td><td><a href="<?= e(url('admin/user.php', ['id' => $u['id']])) ?>"><?= e($u['name'] ?: '—') ?></a></td><td><?= e(Phone::display($u['phone'])) ?></td><td><?= e($u['email']) ?></td><td><?= e($u['anonymized_at'] ? 'deleted' : $u['status']) ?></td><td class="num"><?= e(money($u['wallet_balance'])) ?></td><td class="num"><?= (int) $u['order_count'] ?></td><td class="small"><?= e(Time::displayDate($u['created_at'])) ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="8" class="text-muted">No customers.</td></tr><?php endif; ?>
</tbody></table>
<?php $path = 'admin/users.php'; $query = array_filter(['q' => $q]); require __DIR__ . '/_pager.php'; ?>
