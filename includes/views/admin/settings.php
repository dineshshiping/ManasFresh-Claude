<?php
/** @var string $tab */
use ManasFresh\Core\IndianStates;
use ManasFresh\Core\Settings;
use ManasFresh\Http\AdminPage;
use ManasFresh\Services\Settings as SS;

$labels = [
    'site_name' => 'Store name', 'site_tagline' => 'Tagline', 'site_email' => 'Contact email', 'site_phone' => 'Contact phone', 'site_address' => 'Contact address (contact page, footer)',
    'timezone' => 'Store time zone', 'customer_panel_enabled' => 'Customer account area enabled', 'maintenance_message' => 'Maintenance message', 'low_stock_threshold' => 'Low stock threshold',
    'seller_legal_name' => 'Seller legal name', 'seller_state_code' => 'Seller state', 'seller_gstin' => 'Seller GSTIN (empty = not registered)', 'seller_address' => 'Seller legal address (invoices)',
    'gst_enabled' => 'Charge GST (needs a valid GSTIN)', 'invoice_prefix' => 'Document prefix (1–3 letters)', 'shipping_gst_mode' => 'GST on shipping', 'allow_interstate_without_gstin' => 'Allow other-state delivery without GSTIN (check with your CA)',
    'eway_bill_threshold' => 'E-way bill warning above (₹, 0 = off)',
    'wallet_enabled' => 'Wallet payments', 'upi_enabled' => 'UPI (manual, with proof)', 'upi_id' => 'UPI ID', 'upi_payee_name' => 'UPI payee name', 'upi_number' => 'UPI number (optional)',
    'bank_enabled' => 'Bank transfer (manual, with proof)', 'bank_name' => 'Bank name', 'bank_account_name' => 'Account name', 'bank_account_number' => 'Account number', 'bank_ifsc' => 'IFSC', 'bank_branch' => 'Branch',
    'cod_enabled' => 'Cash on delivery', 'cod_max_order_amount' => 'Max COD amount (₹, 0 = no limit)', 'unpaid_order_expiry_hours' => 'Cancel unpaid UPI/bank orders after (hours)',
    'partial_advance_enabled' => 'Partial Advance enabled', 'partial_advance_type' => 'Advance type', 'partial_advance_value' => 'Advance value (percent 1–90, or ₹ for fixed)',
    'partial_advance_min_amount' => 'Minimum advance (₹)', 'partial_advance_min_order_value' => 'Minimum order value for partial advance (₹)', 'partial_advance_balance_modes' => 'Balance can be paid',
    'partial_advance_required_for_cod' => 'COD only with an advance (turns off full COD)', 'partial_advance_rto_deduction' => 'Deduction on RTO', 'partial_balance_due_days' => 'Online balance due within (days of confirmation)',
    'partial_advance_policy_text' => 'Terms shown at checkout (HTML)',
    'wallet_min_addition' => 'Minimum top-up (₹)', 'wallet_max_addition' => 'Maximum top-up (₹)', 'wallet_withdrawal_enabled' => 'Allow withdrawals', 'wallet_min_withdrawal' => 'Minimum withdrawal (₹)',
    'otp_mode' => 'OTP provider', 'dummy_otp' => 'Dummy OTP (development only, 6 digits)', 'otp_expiry_minutes' => 'OTP expiry (minutes)', 'otp_resend_cooldown_seconds' => 'Resend cooldown (seconds)',
    'otp_max_per_phone_per_hour' => 'Max OTPs per phone per hour', 'otp_max_per_ip_per_hour' => 'Max OTPs per IP per hour', 'otp_max_verify_attempts' => 'Max verify attempts per OTP',
    'sms_webhook_url' => 'SMS webhook URL', 'sms_webhook_token' => 'SMS webhook bearer token', 'sms_sender_id' => 'SMS sender ID',
    'firebase_web_api_key' => 'Firebase web API key (public)', 'firebase_auth_domain' => 'Firebase auth domain', 'firebase_project_id' => 'Firebase project ID', 'firebase_app_id' => 'Firebase app ID',
    'smtp_enabled' => 'Send emails (SMTP)', 'smtp_host' => 'SMTP host', 'smtp_port' => 'SMTP port', 'smtp_username' => 'SMTP username', 'smtp_password' => 'SMTP password', 'smtp_encryption' => 'Encryption',
    'smtp_from_email' => 'From email', 'smtp_from_name' => 'From name', 'admin_notification_email' => 'Admin notification email',
    'retention_otp_days' => 'OTP records (days)', 'retention_temp_upload_hours' => 'Temp uploads (hours)', 'retention_proof_days' => 'Payment proofs after order closes (days, min 2190 = 6 years)',
    'retention_payout_details_days' => 'Approved payout details (days)', 'retention_email_days' => 'Sent emails (days)', 'retention_audit_days' => 'Audit logs (days)',
    'grievance_officer_name' => 'Grievance officer name', 'grievance_officer_email' => 'Grievance officer email', 'grievance_officer_phone' => 'Grievance officer phone',
];
$enumLabels = [
    'principal_rate' => 'Same rate as the main item (composite supply)', 'none' => 'No GST on shipping', 'percent' => 'Percent of order', 'fixed' => 'Fixed amount',
    'cod' => 'On delivery (cash)', 'online' => 'Online before dispatch', 'both' => 'Customer chooses', 'shipping_cost' => 'Up to the shipping charge',
    'disabled' => 'Disabled', 'dummy' => 'Dummy (development only)', 'sms_webhook' => 'SMS webhook', 'firebase' => 'Firebase phone auth', 'tls' => 'STARTTLS', 'ssl' => 'SSL',
];
$val = static fn(string $k) => (string) AdminPage::old($k, Settings::get($k, ''));
?>
<h1 class="h3 mb-3">Settings</h1>
<ul class="nav nav-tabs mb-3">
  <?php foreach (SS::TAB_LABELS as $k => $l): ?><li class="nav-item"><a class="nav-link <?= $tab === $k ? 'active' : '' ?>" href="<?= e(url('admin/settings.php', ['tab' => $k])) ?>" <?= $tab === $k ? 'aria-current="page"' : '' ?>><?= e($l) ?></a></li><?php endforeach; ?>
</ul>
<form method="post" class="card card-body" novalidate autocomplete="off">
  <?= csrf_field() ?>
  <div class="row g-3">
  <?php foreach (SS::TABS[$tab] as $key => $rule): $type = $rule[0]; $id = 's-' . $key; ?>
    <?php if ($type === 'bool'): ?>
      <div class="col-md-6"><div class="form-check form-switch mt-2"><input type="hidden" name="<?= e($key) ?>" value="0"><input class="form-check-input" type="checkbox" role="switch" id="<?= e($id) ?>" name="<?= e($key) ?>" value="1" <?= in_array($val($key), ['1', 'true'], true) ? 'checked' : '' ?>><label class="form-check-label" for="<?= e($id) ?>"><?= e($labels[$key] ?? $key) ?></label></div></div>
    <?php elseif ($type === 'html'): ?>
      <div class="col-12"><label class="form-label" for="<?= e($id) ?>"><?= e($labels[$key] ?? $key) ?></label><textarea class="form-control mono" id="<?= e($id) ?>" name="<?= e($key) ?>" rows="5"><?= e($val($key)) ?></textarea></div>
    <?php elseif ($type === 'enum'): ?>
      <div class="col-md-6"><label class="form-label" for="<?= e($id) ?>"><?= e($labels[$key] ?? $key) ?></label><select class="form-select" id="<?= e($id) ?>" name="<?= e($key) ?>"><?php foreach ($rule[1] as $o): ?><option value="<?= e($o) ?>" <?= $val($key) === $o ? 'selected' : '' ?>><?= e($enumLabels[$o] ?? $o) ?></option><?php endforeach; ?></select></div>
    <?php elseif ($type === 'state'): ?>
      <div class="col-md-6"><label class="form-label" for="<?= e($id) ?>"><?= e($labels[$key] ?? $key) ?></label><select class="form-select" id="<?= e($id) ?>" name="<?= e($key) ?>"><option value="">Choose</option><?php foreach (IndianStates::STATES as $c => $n): ?><option value="<?= e((string) $c) ?>" <?= $val($key) === (string) $c ? 'selected' : '' ?>><?= e($n) ?> (<?= e((string) $c) ?>)</option><?php endforeach; ?></select></div>
    <?php elseif ($type === 'timezone'): ?>
      <div class="col-md-6"><label class="form-label" for="<?= e($id) ?>"><?= e($labels[$key] ?? $key) ?></label><select class="form-select" id="<?= e($id) ?>" name="<?= e($key) ?>"><?php foreach (DateTimeZone::listIdentifiers() as $tz): ?><option <?= $val($key) === $tz ? 'selected' : '' ?>><?= e($tz) ?></option><?php endforeach; ?></select></div>
    <?php elseif ($type === 'password'): ?>
      <div class="col-md-6"><label class="form-label" for="<?= e($id) ?>"><?= e($labels[$key] ?? $key) ?></label><input class="form-control" type="password" id="<?= e($id) ?>" name="<?= e($key) ?>" autocomplete="new-password" placeholder="<?= Settings::str($key) !== '' ? '•••••••• (leave empty to keep)' : 'not set' ?>"></div>
    <?php else: ?>
      <div class="col-md-6"><label class="form-label" for="<?= e($id) ?>"><?= e($labels[$key] ?? $key) ?></label><input class="form-control" id="<?= e($id) ?>" name="<?= e($key) ?>" value="<?= e($val($key)) ?>" <?= in_array($type, ['int', 'money'], true) ? 'inputmode="decimal"' : '' ?>></div>
    <?php endif; ?>
  <?php endforeach; ?>
  </div>
  <?php if ($tab === 'partial'): ?>
    <div class="border rounded p-3 mt-3 bg-light">
      <label class="form-label" for="pa-calc">Live calculator: order amount (₹, incl. shipping)</label>
      <input class="form-control w-auto" id="pa-calc" inputmode="decimal" value="1120">
      <p class="calc-output mt-2 mb-0 fw-semibold" id="pa-calc-out" aria-live="polite"></p>
    </div>
  <?php endif; ?>
  <?php if ($tab === 'otp'): ?><p class="small text-muted mt-3 mb-0">Dummy OTP is refused in production. In Firebase mode only the public web keys are stored; see FIREBASE.md.</p><?php endif; ?>
  <?php if ($tab === 'seller'): ?><p class="small text-muted mt-3 mb-0">Seller details are copied onto each order when it is placed; changing them does not change old orders or invoices.</p><?php endif; ?>
  <div class="mt-3"><button class="btn btn-success" type="submit">Save <?= e(SS::TAB_LABELS[$tab]) ?></button></div>
</form>
