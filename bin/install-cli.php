<?php
declare(strict_types=1);

/**
 * CLI installer. Secrets come only from environment variables, never from arguments.
 *
 *   MF_DB_HOST MF_DB_PORT MF_DB_NAME MF_DB_USER MF_DB_PASSWORD
 *   MF_BASE_URL MF_ENVIRONMENT (production|staging|development|testing) MF_TRUSTED_PROXIES
 *   MF_ADMIN_NAME MF_ADMIN_EMAIL MF_ADMIN_PHONE MF_ADMIN_PASSWORD
 *   MF_SELLER_LEGAL_NAME MF_SELLER_STATE_CODE MF_SELLER_GSTIN MF_SELLER_ADDRESS MF_INVOICE_PREFIX
 *   MF_OTP_MODE (sms_webhook|firebase|dummy) MF_DUMMY_OTP MF_SMS_WEBHOOK_URL MF_SMS_WEBHOOK_TOKEN
 *   MF_FIREBASE_API_KEY MF_FIREBASE_AUTH_DOMAIN MF_FIREBASE_PROJECT_ID MF_FIREBASE_APP_ID
 *   MF_WALLET_ENABLED MF_UPI_ENABLED MF_UPI_ID MF_UPI_PAYEE MF_COD_ENABLED MF_STARTER_PINCODES ("400001,1,full;110001,2,none")
 *   MF_UNMAPPED_PREPAID (1|0) MF_UNMAPPED_COD_POLICY (none|full|advance_only) MF_PARTIAL_ADVANCE (1|0)
 *
 * Usage: php bin/install-cli.php [--skip-http-probe]
 */

use ManasFresh\Core\Config;
use ManasFresh\Core\Database;
use ManasFresh\Install\InstallException;
use ManasFresh\Install\Installer;
use ManasFresh\Install\Migrator;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/includes/bootstrap.php';

$env = static fn(string $k, string $d = ''): string => is_string(getenv($k)) ? (string) getenv($k) : $d;
$out = static function (string $m): void {
    fwrite(STDOUT, $m . PHP_EOL);
};
$fail = static function (string $m) {
    fwrite(STDERR, 'ERROR: ' . $m . PHP_EOL);
    exit(1);
};
$skipProbe = in_array('--skip-http-probe', $argv, true);

if (Config::isInstalled()) {
    $fail('Already installed (install.lock exists). Use bin/migrate.php to upgrade.');
}

$out('Step 1/6: requirements');
$req = Installer::requirements();
foreach ($req as $r) {
    if (!$r['ok']) {
        $out(($r['blocking'] ? '  [FAIL] ' : '  [warn] ') . $r['label'] . ' ' . $r['detail']);
    }
}
if (!Installer::requirementsOk($req)) {
    $fail('Fix the failed requirements first.');
}

$out('Step 2/6: database and base URL');
$environment = $env('MF_ENVIRONMENT', 'production');
if (!in_array($environment, ['production', 'staging', 'development', 'testing'], true)) {
    $fail('MF_ENVIRONMENT must be production, staging, development or testing.');
}
$db = ['host' => $env('MF_DB_HOST', '127.0.0.1'), 'port' => (int) $env('MF_DB_PORT', '3306'), 'name' => $env('MF_DB_NAME'), 'user' => $env('MF_DB_USER'), 'password' => $env('MF_DB_PASSWORD')];
[$pdo, $err] = Installer::connect($db);
if ($pdo === null) {
    $fail((string) $err);
}
$base = $env('MF_BASE_URL');
if (($e = Installer::validateBaseUrl($base, $environment)) !== null) {
    $fail($e);
}
try {
    Installer::writeConfig($db, $base, $environment, Installer::parseProxies($env('MF_TRUSTED_PROXIES')));
    Database::setPdo($pdo);

    $out('Step 3/6: schema');
    $res = (new Migrator($pdo))->installBaseline();
    $out('  schema: ' . $res['schema'] . ', seed: ' . $res['seed'] . ', statements run: ' . $res['statements'] . ', skipped: ' . $res['skipped']);

    $out('Step 4/6: administrator');
    Installer::createAdmin($env('MF_ADMIN_NAME', 'Store Admin'), $env('MF_ADMIN_EMAIL'), $env('MF_ADMIN_PHONE'), $env('MF_ADMIN_PASSWORD'));

    $out('Step 5/6: store settings');
    $pins = implode("\n", array_filter(array_map('trim', explode(';', $env('MF_STARTER_PINCODES')))));
    Installer::saveStoreSettings([
        'site_name' => $env('MF_SITE_NAME', 'ManasFresh'),
        'timezone' => $env('MF_TIMEZONE', 'Asia/Kolkata'),
        'seller_legal_name' => $env('MF_SELLER_LEGAL_NAME'),
        'seller_state_code' => $env('MF_SELLER_STATE_CODE'),
        'seller_gstin' => $env('MF_SELLER_GSTIN'),
        'seller_address' => $env('MF_SELLER_ADDRESS'),
        'invoice_prefix' => $env('MF_INVOICE_PREFIX', 'MF'),
        'otp_mode' => $env('MF_OTP_MODE', 'sms_webhook'),
        'dummy_otp' => $env('MF_DUMMY_OTP'),
        'sms_webhook_url' => $env('MF_SMS_WEBHOOK_URL'),
        'sms_webhook_token' => $env('MF_SMS_WEBHOOK_TOKEN'),
        'sms_sender_id' => $env('MF_SMS_SENDER_ID'),
        'firebase_web_api_key' => $env('MF_FIREBASE_API_KEY'),
        'firebase_auth_domain' => $env('MF_FIREBASE_AUTH_DOMAIN'),
        'firebase_project_id' => $env('MF_FIREBASE_PROJECT_ID'),
        'firebase_app_id' => $env('MF_FIREBASE_APP_ID'),
        'wallet_enabled' => $env('MF_WALLET_ENABLED', '1'),
        'upi_enabled' => $env('MF_UPI_ENABLED', '0'),
        'upi_id' => $env('MF_UPI_ID'),
        'upi_payee_name' => $env('MF_UPI_PAYEE'),
        'bank_enabled' => $env('MF_BANK_ENABLED', '0'),
        'bank_name' => $env('MF_BANK_NAME'),
        'bank_account_name' => $env('MF_BANK_ACCOUNT_NAME'),
        'bank_account_number' => $env('MF_BANK_ACCOUNT_NUMBER'),
        'bank_ifsc' => $env('MF_BANK_IFSC'),
        'cod_enabled' => $env('MF_COD_ENABLED', '0'),
        'partial_advance_enabled' => $env('MF_PARTIAL_ADVANCE', '0'),
        'partial_advance_balance_modes' => $env('MF_PARTIAL_BALANCE_MODES', 'cod'),
        'unmapped_pincode_prepaid' => $env('MF_UNMAPPED_PREPAID', '1'),
        'unmapped_pincode_cod_policy' => $env('MF_UNMAPPED_COD_POLICY', 'none'),
        'starter_pincodes' => $pins,
    ], $environment);

    $out('Step 6/6: verify and finish');
    $checks = Installer::verify(!$skipProbe);
    foreach ($checks as $c) {
        $out('  [' . ($c['ok'] ? ' ok ' : 'FAIL') . '] ' . $c['label'] . ($c['detail'] !== '' ? ' - ' . $c['detail'] : ''));
    }
    if (!Installer::allOk($checks)) {
        $fail('Verification failed. Fix the items above and run again (completed steps are skipped).');
    }
    if (!Installer::finish()) {
        $fail('Another installer finished first.');
    }
    $out('Installed. install.lock written to ' . Config::lockPath());
} catch (InstallException $e) {
    $fail($e->getMessage() . ($e->step ? ' (statement ' . $e->step . ')' : ''));
}
