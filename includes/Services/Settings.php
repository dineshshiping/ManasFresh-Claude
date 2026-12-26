<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Config;
use ManasFresh\Core\Database;
use ManasFresh\Core\IndianStates;
use ManasFresh\Core\Money;
use ManasFresh\Core\Settings as S;
use ManasFresh\Core\Validator;

/**
 * Admin settings editor (tabs). Password fields are masked; an empty value keeps the old one.
 * Invalid payment / OTP configuration is never saved.
 */
final class Settings
{
    /** tab => [key => rule] ; rule = [type, ...args] */
    public const TABS = [
        'general' => [
            'site_name' => ['text', 150, true], 'site_tagline' => ['text', 190], 'site_email' => ['email'], 'site_phone' => ['text', 30],
            'site_address' => ['text', 500], 'timezone' => ['timezone'], 'customer_panel_enabled' => ['bool'],
            'maintenance_message' => ['text', 500], 'low_stock_threshold' => ['int', 0, 100000],
        ],
        'seller' => [
            'seller_legal_name' => ['text', 190, true], 'seller_state_code' => ['state'], 'seller_gstin' => ['gstin'],
            'seller_address' => ['text', 500, true], 'gst_enabled' => ['bool'], 'invoice_prefix' => ['prefix'],
            'shipping_gst_mode' => ['enum', ['principal_rate', 'none']], 'allow_interstate_without_gstin' => ['bool'],
            'eway_bill_threshold' => ['money', true],
        ],
        'payments' => [
            'wallet_enabled' => ['bool'], 'upi_enabled' => ['bool'], 'upi_id' => ['upi'], 'upi_payee_name' => ['text', 100], 'upi_number' => ['text', 20],
            'bank_enabled' => ['bool'], 'bank_name' => ['text', 150], 'bank_account_name' => ['text', 150], 'bank_account_number' => ['account'],
            'bank_ifsc' => ['ifsc'], 'bank_branch' => ['text', 150], 'cod_enabled' => ['bool'], 'cod_max_order_amount' => ['money', true],
            'unpaid_order_expiry_hours' => ['int', 1, 720],
        ],
        'partial' => [
            'partial_advance_enabled' => ['bool'], 'partial_advance_type' => ['enum', ['percent', 'fixed']], 'partial_advance_value' => ['int', 1, 10000000],
            'partial_advance_min_amount' => ['money', true], 'partial_advance_min_order_value' => ['money', true],
            'partial_advance_balance_modes' => ['enum', ['cod', 'online', 'both']], 'partial_advance_required_for_cod' => ['bool'],
            'partial_advance_rto_deduction' => ['enum', ['none', 'shipping_cost']], 'partial_balance_due_days' => ['int', 1, 90],
            'partial_advance_policy_text' => ['html'],
        ],
        'wallet' => [
            'wallet_min_addition' => ['money', false], 'wallet_max_addition' => ['money', false],
            'wallet_withdrawal_enabled' => ['bool'], 'wallet_min_withdrawal' => ['money', false],
        ],
        'otp' => [
            'otp_mode' => ['enum', ['disabled', 'dummy', 'sms_webhook', 'firebase']], 'dummy_otp' => ['password'],
            'otp_expiry_minutes' => ['int', 1, 30], 'otp_resend_cooldown_seconds' => ['int', 10, 3600],
            'otp_max_per_phone_per_hour' => ['int', 1, 100], 'otp_max_per_ip_per_hour' => ['int', 1, 1000], 'otp_max_verify_attempts' => ['int', 1, 20],
            'sms_webhook_url' => ['url'], 'sms_webhook_token' => ['password'], 'sms_sender_id' => ['text', 20],
            'firebase_web_api_key' => ['text', 100], 'firebase_auth_domain' => ['text', 190], 'firebase_project_id' => ['text', 100], 'firebase_app_id' => ['text', 190],
        ],
        'email' => [
            'smtp_enabled' => ['bool'], 'smtp_host' => ['text', 190], 'smtp_port' => ['int', 1, 65535], 'smtp_username' => ['text', 190],
            'smtp_password' => ['password'], 'smtp_encryption' => ['enum', ['tls', 'ssl', 'none']], 'smtp_from_email' => ['email'],
            'smtp_from_name' => ['text', 150], 'admin_notification_email' => ['email'],
        ],
        'retention' => [
            'retention_otp_days' => ['int', 1, 3650], 'retention_temp_upload_hours' => ['int', 1, 720], 'retention_proof_days' => ['int', 2190, 7300],
            'retention_payout_details_days' => ['int', 1, 3650], 'retention_email_days' => ['int', 1, 3650], 'retention_audit_days' => ['int', 30, 3650],
        ],
        'legal' => [
            'grievance_officer_name' => ['text', 150], 'grievance_officer_email' => ['email'], 'grievance_officer_phone' => ['text', 30],
        ],
        'shipping' => [
            'volumetric_divisor' => ['int', 1000, 10000], 'weight_rounding_mode' => ['enum', ['next_0_5kg', 'next_1kg', 'next_0_1kg']],
            'unmapped_pincode_prepaid' => ['bool'], 'unmapped_pincode_cod_policy' => ['enum', ['none', 'full', 'advance_only']],
        ],
    ];

    public const TAB_LABELS = [
        'general' => 'General', 'seller' => 'Seller & GST', 'payments' => 'Payments', 'partial' => 'Partial Advance', 'wallet' => 'Wallet',
        'otp' => 'OTP', 'email' => 'Email', 'retention' => 'Retention', 'legal' => 'Legal',
    ];

    /**
     * Validate and save one tab. Returns a list of warnings (not errors).
     *
     * @param array<string,mixed> $post raw form values
     */
    public static function save(array $admin, string $tab, array $post): array
    {
        if (!isset(self::TABS[$tab])) {
            throw ApiException::notFound('Unknown settings tab.');
        }
        $rules = self::TABS[$tab];
        $v = new Validator($post);
        $vals = [];
        foreach ($rules as $key => $rule) {
            $raw = $post[$key] ?? null;
            $type = $rule[0];
            switch ($type) {
                case 'bool':
                    $vals[$key] = in_array($raw, ['1', 'on', 'true', 1, true], true) ? '1' : '0';
                    break;
                case 'text':
                    $t = $v->text($key, $rule[1], $rule[2] ?? false, $rule[1] > 200);
                    $vals[$key] = $t ?? '';
                    break;
                case 'email':
                    $vals[$key] = $v->email($key) ?? '';
                    break;
                case 'int':
                    $vals[$key] = (string) ($v->int($key, $rule[1], $rule[2]) ?? S::str($key));
                    break;
                case 'money':
                    $p = $v->money($key, true, $rule[1]);
                    $vals[$key] = $p !== null ? self::rupees($p) : S::str($key);
                    break;
                case 'enum':
                    $vals[$key] = $v->enum($key, $rule[1]) ?? S::str($key);
                    break;
                case 'html':
                    $vals[$key] = HtmlSanitizer::clean((string) $raw);
                    break;
                case 'password':
                    $s = is_string($raw) ? trim($raw) : '';
                    $vals[$key] = $s === '' ? S::str($key) : $s; // empty keeps the old value
                    break;
                case 'timezone':
                    $tz = is_string($raw) ? trim($raw) : '';
                    if (!in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
                        $v->error($key, 'Choose a valid time zone.');
                    }
                    $vals[$key] = $tz;
                    break;
                case 'state':
                    $c = IndianStates::normaliseCode($raw);
                    if ($c === null) {
                        $v->error($key, 'Choose a state.');
                    }
                    $vals[$key] = (string) $c;
                    break;
                case 'gstin':
                    $vals[$key] = strtoupper(trim((string) $raw));
                    break;
                case 'prefix':
                    $px = strtoupper(trim((string) $raw));
                    if (!DocumentNumber::isValidPrefix($px)) {
                        $v->error($key, '1 to 3 letters (A-Z).');
                    }
                    $vals[$key] = $px;
                    break;
                case 'upi':
                    $vals[$key] = trim((string) $raw);
                    if ($vals[$key] !== '' && !Validator::isUpiId($vals[$key])) {
                        $v->error($key, 'Enter a valid UPI ID (name@bank).');
                    }
                    break;
                case 'ifsc':
                    $vals[$key] = strtoupper(trim((string) $raw));
                    if ($vals[$key] !== '' && !Validator::isIfsc($vals[$key])) {
                        $v->error($key, 'Enter a valid IFSC.');
                    }
                    break;
                case 'account':
                    $vals[$key] = preg_replace('/\s+/', '', (string) $raw);
                    if ($vals[$key] !== '' && !Validator::isBankAccount($vals[$key])) {
                        $v->error($key, '9 to 18 digits.');
                    }
                    break;
                case 'url':
                    $u = trim((string) $raw);
                    if ($u !== '' && (!filter_var($u, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $u))) {
                        $v->error($key, 'Enter a valid URL.');
                    }
                    $vals[$key] = $u;
                    break;
            }
        }
        $warnings = self::crossValidate($tab, $vals, $v);
        $v->throwIfErrors('Settings were not saved. Please fix the highlighted fields.');

        Database::transaction(static function () use ($admin, $tab, $vals): void {
            $before = [];
            foreach ($vals as $k => $val) {
                $before[$k] = S::get($k);
                $type = S::type($k) ?? (self::TABS[$tab][$k][0] === 'password' ? 'password' : 'text');
                S::set($k, $val, $type);
            }
            $mask = static function (array $a) use ($tab): array {
                foreach ($a as $k => $val) {
                    if ((self::TABS[$tab][$k][0] ?? '') === 'password' || $k === 'bank_account_number') {
                        $a[$k] = $val === '' || $val === null ? '' : '[set]';
                    }
                }
                return $a;
            };
            Audit::log($admin, 'settings.updated', 'settings', $tab, $mask($before), $mask($vals));
        });
        S::flush();
        return $warnings;
    }

    private static function rupees(int $paise): string
    {
        return $paise % 100 === 0 ? (string) intdiv($paise, 100) : Money::toDecimal($paise);
    }

    private static function crossValidate(string $tab, array &$vals, Validator $v): array
    {
        $w = [];
        $get = static fn(string $k) => array_key_exists($k, $vals) ? $vals[$k] : S::str($k);
        if ($tab === 'seller') {
            $vals['seller_state'] = (string) IndianStates::name($vals['seller_state_code'] ?: null);
            if ($vals['seller_gstin'] !== '' && !Validator::isGstin($vals['seller_gstin'], $vals['seller_state_code'] ?: null)) {
                $v->error('seller_gstin', 'Invalid GSTIN, or it does not match the seller state.');
            }
            if ($vals['seller_gstin'] === '' && $vals['gst_enabled'] === '1') {
                $w[] = 'GST is enabled but no GSTIN is set: no tax will be charged and dispatch documents will be Sales Bills.';
            }
        }
        if ($tab === 'payments') {
            if ($vals['upi_enabled'] === '1' && ($vals['upi_id'] === '' || $vals['upi_payee_name'] === '')) {
                $v->error('upi_id', 'UPI ID and payee name are required to enable UPI.');
            }
            if ($vals['bank_enabled'] === '1') {
                foreach (['bank_name', 'bank_account_name', 'bank_account_number', 'bank_ifsc'] as $k) {
                    if ($vals[$k] === '') {
                        $v->error($k, 'Required to enable bank transfer.');
                    }
                }
            }
            if ($vals['wallet_enabled'] !== '1' && $vals['upi_enabled'] !== '1' && $vals['bank_enabled'] !== '1' && $vals['cod_enabled'] !== '1') {
                $v->error('wallet_enabled', 'Enable at least one payment method.');
            }
            if ($vals['cod_enabled'] === '1' && S::str('unmapped_pincode_cod_policy') === 'none'
                && !Database::fetchValue("SELECT 1 FROM pincodes WHERE status = 'active' AND cod_policy <> 'none' LIMIT 1")) {
                $w[] = 'Cash on delivery is enabled, but no pincode allows COD yet. Set a COD policy on pincodes or for pincodes not in the list (Shipping page).';
            }
        }
        if ($tab === 'partial') {
            if ($vals['partial_advance_type'] === 'percent' && ((int) $vals['partial_advance_value'] < 1 || (int) $vals['partial_advance_value'] > 90)) {
                $v->error('partial_advance_value', 'Percent must be between 1 and 90.');
            }
            if ($vals['partial_advance_enabled'] === '1' && in_array($vals['partial_advance_balance_modes'], ['cod', 'both'], true) && !S::bool('cod_enabled')) {
                $w[] = 'Balance on delivery needs cash on delivery to be enabled (Payments tab).';
            }
            if ($vals['partial_advance_required_for_cod'] === '1' && $vals['partial_advance_enabled'] !== '1') {
                $w[] = '"Required for COD" is on while Partial Advance is off: customers will not see COD at all.';
            }
        }
        if ($tab === 'wallet') {
            if (Money::toPaise($vals['wallet_min_addition']) > Money::toPaise($vals['wallet_max_addition'])) {
                $v->error('wallet_max_addition', 'Must be at least the minimum top-up.');
            }
        }
        if ($tab === 'otp') {
            $mode = $vals['otp_mode'];
            if ($mode === 'dummy') {
                if (Config::isProduction()) {
                    $v->error('otp_mode', 'Dummy OTP cannot be used in production.');
                }
                if (!Validator::isDummyOtp($vals['dummy_otp'])) {
                    $v->error('dummy_otp', 'Dummy OTP must be exactly 6 digits.');
                }
            } elseif ($vals['dummy_otp'] !== '' && !Validator::isDummyOtp($vals['dummy_otp'])) {
                $v->error('dummy_otp', 'Dummy OTP must be exactly 6 digits.');
            }
            if ($mode === 'sms_webhook') {
                if ($vals['sms_webhook_url'] === '' || (Config::isProduction() && !str_starts_with(strtolower($vals['sms_webhook_url']), 'https://'))) {
                    $v->error('sms_webhook_url', 'An https:// webhook URL is required.');
                }
                if ($vals['sms_webhook_token'] === '') {
                    $v->error('sms_webhook_token', 'A webhook token is required.');
                }
            }
            if ($mode === 'firebase') {
                foreach (['firebase_web_api_key', 'firebase_auth_domain', 'firebase_project_id', 'firebase_app_id'] as $k) {
                    if ($vals[$k] === '') {
                        $v->error($k, 'Required for Firebase sign-in.');
                    }
                }
                if ($vals['firebase_auth_domain'] !== '' && !preg_match('/^[a-z0-9.-]+$/i', $vals['firebase_auth_domain'])) {
                    $v->error('firebase_auth_domain', 'Enter only the domain, e.g. myshop.firebaseapp.com');
                }
            }
        }
        if ($tab === 'email' && $vals['smtp_enabled'] === '1') {
            if ($vals['smtp_host'] === '') {
                $v->error('smtp_host', 'Required when SMTP is enabled.');
            }
            if ($vals['smtp_from_email'] === '') {
                $v->error('smtp_from_email', 'Required when SMTP is enabled.');
            }
        }
        if ($tab === 'shipping') {
            $p = $vals['unmapped_pincode_cod_policy'];
            if ($vals['unmapped_pincode_prepaid'] !== '1' && $p === 'none') {
                $w[] = 'Pincodes not in the list now have no payment option, so they are not serviceable.';
            }
            if (in_array($p, ['full', 'advance_only'], true) && !S::bool('cod_enabled')) {
                $w[] = 'Cash on delivery is disabled (Payments tab), so this COD option is not shown to any customer yet.';
            }
            if ($p === 'advance_only' && !S::bool('partial_advance_enabled')) {
                $w[] = 'Partial Advance is disabled, so "COD only with advance" is not shown to any customer yet.';
            }
        }
        return $w;
    }
}
