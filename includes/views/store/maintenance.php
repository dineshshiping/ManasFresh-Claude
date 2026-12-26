<div class="container py-5 text-center">
  <i class="bi bi-tools display-3 text-success" aria-hidden="true"></i>
  <h1 class="h3 mt-3">We will be back soon</h1>
  <p class="lead"><?= e(\ManasFresh\Core\Settings::str('maintenance_message', 'We are updating the store. Please check back soon.')) ?></p>
  <p class="small"><a href="<?= e(url('page.php', ['slug' => 'privacy'])) ?>">Privacy policy</a> · <a href="<?= e(url('page.php', ['slug' => 'account-deletion'])) ?>">Account deletion</a></p>
</div>
