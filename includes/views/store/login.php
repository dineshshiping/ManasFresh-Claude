<?php /** @var string $next @var string $mode */ ?>
<div class="container py-5">
  <div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
      <div class="card shadow-sm">
        <div class="card-body p-4">
          <h1 class="h4 mb-1">Sign in</h1>
          <p class="text-muted small mb-4">We will send a one-time password (OTP) to your mobile number.</p>
          <?php if ($mode === 'disabled'): ?>
            <div class="alert alert-warning">Sign-in is not available right now. Please try again later.</div>
          <?php else: ?>
          <div id="login-root" data-next="<?= e($next) ?>">
            <form id="phone-form" novalidate>
              <label for="login-phone" class="form-label">Mobile number</label>
              <div class="input-group">
                <span class="input-group-text">+91</span>
                <input type="tel" id="login-phone" class="form-control" inputmode="numeric" autocomplete="tel-national" maxlength="14" required aria-describedby="phone-err">
              </div>
              <div id="phone-err" class="invalid-feedback d-block"></div>
              <div id="recaptcha-container" class="mt-2"></div>
              <button class="btn btn-success w-100 mt-3" type="submit" id="send-otp">Send OTP</button>
            </form>
            <form id="otp-form" class="d-none mt-2" novalidate>
              <p class="small" id="otp-sent-msg"></p>
              <label for="login-otp" class="form-label">Enter the 6-digit OTP</label>
              <input type="text" id="login-otp" class="form-control form-control-lg text-center otp-input" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required aria-describedby="otp-err">
              <div id="otp-err" class="invalid-feedback d-block"></div>
              <button class="btn btn-success w-100 mt-3" type="submit">Verify &amp; sign in</button>
              <div class="d-flex justify-content-between mt-2 small">
                <button type="button" class="btn btn-link btn-sm p-0" id="change-number">Change number</button>
                <button type="button" class="btn btn-link btn-sm p-0" id="resend-otp" disabled>Resend OTP</button>
              </div>
            </form>
          </div>
          <?php endif; ?>
        </div>
      </div>
      <p class="small text-muted text-center mt-3">By signing in you agree to our <a href="<?= e(url('page.php', ['slug' => 'terms'])) ?>">terms</a> and <a href="<?= e(url('page.php', ['slug' => 'privacy'])) ?>">privacy policy</a>.</p>
    </div>
  </div>
</div>
