<?php /** @var string $active @var ?string $blocker */ ?>
<div class="container py-4">
  <div class="row g-4">
    <div class="col-lg-3"><?php require __DIR__ . '/_nav.php'; ?></div>
    <div class="col-lg-9">
      <h1 class="h3 mb-3">Delete account</h1>
      <div class="card"><div class="card-body">
        <p>Deleting your account removes your name, mobile number, email and saved addresses, and signs you out everywhere.</p>
        <p class="small text-muted">Orders (including the delivery address on them), invoices, payment proofs and the wallet ledger are kept for the period required by tax law. <a href="<?= e(url('page.php', ['slug' => 'account-deletion'])) ?>">Read more</a>.</p>
        <?php if ($blocker): ?>
          <div class="alert alert-warning mb-0" role="alert"><?= e($blocker) ?></div>
        <?php else: ?>
          <div id="delete-account-root"><button type="button" class="btn btn-danger" data-action="start-delete">Verify my number and delete</button></div>
        <?php endif; ?>
      </div></div>
    </div>
  </div>
</div>
