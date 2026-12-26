<?php /** @var string $active */ ?>
<div class="container py-4">
  <div class="row g-4">
    <div class="col-lg-3"><?php require __DIR__ . '/_nav.php'; ?></div>
    <div class="col-lg-9">
      <h1 class="h3 mb-3">Profile &amp; security</h1>
      <section class="card mb-4" aria-labelledby="pf-h">
        <div class="card-body">
          <h2 id="pf-h" class="h5">Your details</h2>
          <form id="profile-form" novalidate>
            <div class="row g-3">
              <div class="col-md-6">
                <label for="pf-name" class="form-label">Full name</label>
                <input id="pf-name" name="name" class="form-control" maxlength="150" required aria-describedby="pf-name-err">
                <div id="pf-name-err" class="invalid-feedback"></div>
              </div>
              <div class="col-md-6">
                <label for="pf-email" class="form-label">Email (optional)</label>
                <input id="pf-email" name="email" type="email" class="form-control" maxlength="190" aria-describedby="pf-email-err">
                <div id="pf-email-err" class="invalid-feedback"></div>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="pf-phone">Mobile number</label>
                <input id="pf-phone" class="form-control" disabled>
              </div>
            </div>
            <button class="btn btn-success mt-3" type="submit">Save</button>
          </form>
        </div>
      </section>
      <section class="card mb-4" aria-labelledby="sec-h">
        <div class="card-body">
          <h2 id="sec-h" class="h5">Security</h2>
          <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-success" href="<?= e(url('user/change-phone.php')) ?>"><i class="bi bi-phone" aria-hidden="true"></i> Change mobile number</a>
            <button type="button" class="btn btn-outline-secondary" data-action="logout-all"><i class="bi bi-box-arrow-right" aria-hidden="true"></i> Sign out of all devices</button>
            <a class="btn btn-outline-danger" href="<?= e(url('user/delete-account.php')) ?>"><i class="bi bi-trash" aria-hidden="true"></i> Delete account</a>
          </div>
          <div id="reauth-slot" class="mt-3"></div>
        </div>
      </section>
    </div>
  </div>
</div>
