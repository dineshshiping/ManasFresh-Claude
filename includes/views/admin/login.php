<?php /** @var string $next */ ?>
<div class="row justify-content-center">
  <div class="col-md-5 col-lg-4">
    <div class="card shadow-sm"><div class="card-body p-4">
      <h1 class="h4 mb-3"><i class="bi bi-shield-lock text-success" aria-hidden="true"></i> Admin sign in</h1>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <div class="mb-3"><label class="form-label" for="email">Email</label><input class="form-control" type="email" id="email" name="email" required autocomplete="username" value="<?= e(\ManasFresh\Http\AdminPage::old('email')) ?>"></div>
        <div class="mb-3"><label class="form-label" for="password">Password</label><input class="form-control" type="password" id="password" name="password" required autocomplete="current-password"></div>
        <button class="btn btn-success w-100" type="submit">Sign in</button>
      </form>
      <p class="small text-muted mt-3 mb-0">Forgot the password? Run <code>php bin/admin-password.php</code> on the server.</p>
    </div></div>
  </div>
</div>
