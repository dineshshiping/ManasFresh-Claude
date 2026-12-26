<div class="container py-4">
  <h1 class="h3 mb-4">Checkout</h1>
  <div class="row g-4">
    <div class="col-lg-7">
      <section class="card mb-4" aria-labelledby="addr-h">
        <div class="card-body">
          <h2 id="addr-h" class="h5">1. Delivery address</h2>
          <div id="checkout-addresses"><p class="text-muted small">Loading addresses…</p></div>
          <button type="button" class="btn btn-outline-success btn-sm mt-2" data-action="new-address"><i class="bi bi-plus" aria-hidden="true"></i> Add a new address</button>
          <div id="address-form-slot" class="mt-3"></div>
        </div>
      </section>
      <section class="card mb-4" aria-labelledby="pay-h">
        <div class="card-body">
          <h2 id="pay-h" class="h5">2. Payment</h2>
          <div id="checkout-payment"><p class="text-muted small">Choose an address to see payment options.</p></div>
        </div>
      </section>
      <section class="card" aria-labelledby="notes-h">
        <div class="card-body">
          <h2 id="notes-h" class="h5">3. Notes (optional)</h2>
          <label for="order-notes" class="visually-hidden">Order notes</label>
          <textarea id="order-notes" class="form-control" rows="2" maxlength="500" placeholder="Delivery instructions"></textarea>
        </div>
      </section>
    </div>
    <div class="col-lg-5">
      <section class="card position-sticky checkout-summary" aria-labelledby="sum-h">
        <div class="card-body">
          <h2 id="sum-h" class="h5">Order summary</h2>
          <div id="checkout-summary" aria-live="polite"><p class="text-muted small">Loading…</p></div>
          <div id="checkout-errors" class="mt-2" role="alert"></div>
          <button type="button" class="btn btn-success btn-lg w-100 mt-3" id="place-order" disabled>Place order</button>
          <p class="small text-muted mt-2 mb-0">By placing the order you agree to our <a href="<?= e(url('page.php', ['slug' => 'terms'])) ?>">terms</a> and <a href="<?= e(url('page.php', ['slug' => 'refund'])) ?>">refund policy</a>.</p>
        </div>
      </section>
    </div>
  </div>
</div>
