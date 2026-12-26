<?php
declare(strict_types=1);

namespace ManasFresh\Install;

use ManasFresh\Core\Config;
use ManasFresh\Core\Crypto;
use ManasFresh\Core\Database;
use ManasFresh\Core\IndianStates;
use ManasFresh\Core\Phone;
use ManasFresh\Core\Request;
use ManasFresh\Core\Settings;
use ManasFresh\Core\Validator;
use ManasFresh\Services\AdminAuth;
use ManasFresh\Services\DocumentNumber;
use ManasFresh\Services\Shipping;
use PDO;

/**
 * Installer logic shared by the web installer (install/index.php) and bin/install-cli.php.
 */
final class Installer
{
    public const REQUIRED_EXTENSIONS = ['pdo_mysql', 'json', 'mbstring', 'openssl', 'fileinfo', 'curl', 'gd'];
    public const MODE_FILE = 'installer-mode.json';

    // ---- setup token & installer mode -------------------------------------------------------------

    public static function setupToken(): ?string
    {
        $env = getenv('MANASFRESH_SETUP_TOKEN');
        if (is_string($env) && strlen(trim($env)) >= 16) {
            return trim($env);
        }
        $file = Config::privateDir() . '/setup-token.txt';
        if (is_file($file)) {
            $t = trim((string) file_get_contents($file));
            return strlen($t) >= 16 ? $t : null;
        }
        return null;
    }

    public static function checkToken(string $given): bool
    {
        $t = self::setupToken();
        return $t !== null && $given !== '' && hash_equals($t, trim($given));
    }

    /** Upgrade/reset mode enabled from Admin → Maintenance for 30 minutes. */
    public static function mode(): ?array
    {
        $f = Config::privateDir() . '/' . self::MODE_FILE;
        if (!is_file($f)) {
            return null;
        }
        $m = json_decode((string) file_get_contents($f), true);
        if (!is_array($m) || ($m['expires'] ?? 0) < time() || !in_array($m['mode'] ?? '', ['upgrade', 'reset'], true)) {
            return null;
        }
        return $m;
    }

    public static function enableMode(string $mode, int $adminId): ?string
    {
        $token = null;
        $data = ['mode' => $mode, 'expires' => time() + 1800, 'admin_id' => $adminId];
        if ($mode === 'reset') {
            $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
            self::writePrivate('setup-token.txt', $token . "\n");
        }
        self::writePrivate(self::MODE_FILE, (string) json_encode($data));
        return $token;
    }

    public static function disableMode(): void
    {
        @unlink(Config::privateDir() . '/' . self::MODE_FILE);
    }

    public static function writePrivate(string $name, string $body): void
    {
        $dir = Config::privateDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $old = umask(0077);
        file_put_contents($dir . '/' . $name, $body, LOCK_EX);
        umask($old);
        @chmod($dir . '/' . $name, 0600);
    }

    // ---- step 1: requirements ---------------------------------------------------------------------

    private static function iniBytes(string $v): int
    {
        $v = trim($v);
        $n = (int) $v;
        return match (strtolower(substr($v, -1))) {
            'g' => $n * 1024 ** 3,
            'm' => $n * 1024 ** 2,
            'k' => $n * 1024,
            default => $n,
        };
    }

    /** @return list<array{label:string,ok:bool,blocking:bool,detail:string}> */
    public static function requirements(): array
    {
        $r = [];
        $r[] = ['label' => 'PHP 8.1 – 8.4', 'ok' => PHP_VERSION_ID >= 80100 && PHP_VERSION_ID < 80500, 'blocking' => true, 'detail' => PHP_VERSION];
        foreach (self::REQUIRED_EXTENSIONS as $ext) {
            $r[] = ['label' => 'PHP extension ' . $ext, 'ok' => extension_loaded($ext), 'blocking' => true, 'detail' => extension_loaded($ext) ? 'loaded' : 'missing'];
        }
        if (extension_loaded('gd')) {
            $gd = gd_info();
            foreach (['JPEG Support' => 'JPEG', 'PNG Support' => 'PNG', 'WebP Support' => 'WebP'] as $k => $l) {
                $r[] = ['label' => 'GD ' . $l . ' support', 'ok' => !empty($gd[$k]), 'blocking' => $l === 'PNG', 'detail' => !empty($gd[$k]) ? 'yes' : 'no (uploads of this type will be refused)'];
            }
        }
        $up = self::iniBytes((string) ini_get('upload_max_filesize'));
        $post = self::iniBytes((string) ini_get('post_max_size'));
        $r[] = ['label' => 'upload_max_filesize ≥ 6M', 'ok' => $up >= 6 * 1024 * 1024, 'blocking' => true, 'detail' => (string) ini_get('upload_max_filesize')];
        $r[] = ['label' => 'post_max_size ≥ 8M', 'ok' => $post >= 8 * 1024 * 1024, 'blocking' => true, 'detail' => (string) ini_get('post_max_size')];
        if (function_exists('apache_get_modules')) {
            $mods = apache_get_modules();
            $r[] = ['label' => 'Apache mod_rewrite', 'ok' => in_array('mod_rewrite', $mods, true), 'blocking' => true, 'detail' => ''];
            $r[] = ['label' => 'Apache mod_headers', 'ok' => in_array('mod_headers', $mods, true), 'blocking' => false, 'detail' => ''];
        } else {
            $r[] = ['label' => 'Apache modules (mod_rewrite, mod_headers)', 'ok' => true, 'blocking' => false, 'detail' => 'Cannot detect under PHP-FPM; step 6 checks protected paths over HTTP.'];
        }
        $priv = Config::privateDir();
        if (!is_dir($priv)) {
            @mkdir($priv, 0700, true);
        }
        $r[] = ['label' => 'Private directory writable', 'ok' => is_dir($priv) && is_writable($priv), 'blocking' => true, 'detail' => $priv . (Config::privateDirIsInsideDocroot() ? ' (inside web root, protected by .htaccess; prefer ../manasfresh-private/)' : '')];
        foreach (['storage/logs', 'storage/cache', 'storage/cache/ratelimit', 'uploads/images/products', 'uploads/images/categories', 'uploads/images/blog', 'uploads/images/slides'] as $d) {
            $p = MF_ROOT . '/' . $d;
            if (!is_dir($p)) {
                @mkdir($p, 0750, true);
            }
            $r[] = ['label' => $d . ' writable', 'ok' => is_dir($p) && is_writable($p), 'blocking' => true, 'detail' => ''];
        }
        $r[] = ['label' => 'Composer dependencies (vendor/)', 'ok' => is_file(MF_ROOT . '/vendor/autoload.php'), 'blocking' => true, 'detail' => is_file(MF_ROOT . '/vendor/autoload.php') ? 'installed' : 'run "composer install --no-dev" and upload vendor/'];
        $r[] = ['label' => 'HTTPS', 'ok' => Request::isHttps(), 'blocking' => false, 'detail' => Request::isHttps() ? 'yes' : 'required in production'];
        return $r;
    }

    public static function requirementsOk(array $r): bool
    {
        foreach ($r as $x) {
            if ($x['blocking'] && !$x['ok']) {
                return false;
            }
        }
        return true;
    }

    // ---- step 2: database + base URL ---------------------------------------------------------------

    /** @return array{0:?PDO,1:?string} */
    public static function connect(array $db): array
    {
        try {
            return [Database::connect($db), null];
        } catch (\PDOException $e) {
            $code = (int) ($e->errorInfo[1] ?? $e->getCode());
            $msg = match (true) {
                $code === 1045 => 'Access denied: check the database user name and password.',
                $code === 1049 => 'The database does not exist. Create it first (utf8mb4).',
                $code === 2002 || $code === 2005 => 'Cannot reach the database server. Check host and port.',
                default => 'Database connection failed (error ' . $code . ').',
            };
            return [null, $msg];
        }
    }

    public static function validateBaseUrl(string $url, string $env): ?string
    {
        $p = parse_url(trim($url));
        if ($p === false || !isset($p['scheme'], $p['host'])) {
            return 'Enter the full URL, e.g. https://www.example.com/ or https://www.example.com/shop/';
        }
        if (isset($p['user']) || isset($p['pass']) || isset($p['query']) || isset($p['fragment'])) {
            return 'The base URL must not contain credentials, a query string or a fragment.';
        }
        if (!in_array(strtolower($p['scheme']), ['http', 'https'], true)) {
            return 'Use http or https.';
        }
        if ($env === 'production' && strtolower($p['scheme']) !== 'https') {
            return 'Production requires https.';
        }
        return null;
    }

    public static function normaliseBaseUrl(string $url): string
    {
        $p = parse_url(trim($url));
        $path = rtrim((string) ($p['path'] ?? '/'), '/') . '/';
        return strtolower($p['scheme']) . '://' . strtolower($p['host']) . (isset($p['port']) ? ':' . $p['port'] : '') . $path;
    }

    public static function parseProxies(string $raw): array
    {
        $out = [];
        foreach (preg_split('/[\s,]+/', trim($raw)) ?: [] as $c) {
            if ($c === '') {
                continue;
            }
            [$ip, $bits] = array_pad(explode('/', $c, 2), 2, null);
            if (filter_var($ip, FILTER_VALIDATE_IP) === false || ($bits !== null && (!ctype_digit($bits) || (int) $bits > 128))) {
                throw new InstallException('INVALID_PROXY', 'Invalid trusted proxy: ' . $c);
            }
            $out[] = $c;
        }
        return $out;
    }

    public static function writeConfig(array $db, string $baseUrl, string $env, array $proxies): void
    {
        Config::write([
            'db' => ['host' => $db['host'], 'port' => (int) $db['port'], 'name' => $db['name'], 'user' => $db['user'], 'password' => $db['password']],
            'base_url' => self::normaliseBaseUrl($baseUrl),
            'environment' => $env,
            'trusted_proxies' => $proxies,
            'schema_version' => 3,
        ]);
    }

    // ---- step 4: administrator --------------------------------------------------------------------

    public static function createAdmin(string $name, string $email, string $phoneInput, string $password): int
    {
        $errors = [];
        $name = Validator::cleanText($name);
        $email = strtolower(trim($email));
        $phone = Phone::normalize($phoneInput);
        if ($name === '' || mb_strlen($name) > 150) {
            $errors['name'] = 'Name is required.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email.';
        }
        if ($phone === null) {
            $errors['phone'] = 'Enter a valid +91 mobile number.';
        }
        if (($e = AdminAuth::validatePassword($password)) !== null) {
            $errors['password'] = $e;
        }
        if ($errors) {
            throw new InstallException('ADMIN_INVALID', implode(' ', $errors));
        }
        $existing = Database::fetch('SELECT id, is_admin FROM users WHERE email = ? OR phone = ?', [$email, $phone]);
        if ($existing && (int) $existing['is_admin'] !== 1) {
            throw new InstallException('ADMIN_CONFLICT', 'A customer account already uses this email or phone.');
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($existing) {
            Database::execute("UPDATE users SET name = ?, email = ?, phone = ?, password = ?, status = 'active', session_version = session_version + 1 WHERE id = ?", [$name, $email, $phone, $hash, (int) $existing['id']]);
            return (int) $existing['id'];
        }
        return Database::insert("INSERT INTO users (name, email, phone, password, is_admin, status, created_at) VALUES (?, ?, ?, ?, 1, 'active', UTC_TIMESTAMP())", [$name, $email, $phone, $hash]);
    }

    // ---- step 5: store settings -------------------------------------------------------------------

    /**
     * @param array<string,string> $in
     * @return list<string> warnings
     */
    public static function saveStoreSettings(array $in, string $env): array
    {
        $e = [];
        $set = [];
        $tz = trim($in['timezone'] ?? 'Asia/Kolkata');
        if (!in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
            $e[] = 'Invalid time zone.';
        }
        $set['timezone'] = $tz;
        $set['site_name'] = Validator::cleanText($in['site_name'] ?? 'ManasFresh') ?: 'ManasFresh';
        $set['seller_legal_name'] = Validator::cleanText($in['seller_legal_name'] ?? '');
        if ($set['seller_legal_name'] === '') {
            $e[] = 'Seller legal name is required.';
        }
        $code = IndianStates::normaliseCode($in['seller_state_code'] ?? '');
        if ($code === null) {
            $e[] = 'Choose the seller state.';
        }
        $set['seller_state_code'] = (string) $code;
        $set['seller_state'] = (string) IndianStates::name($code);
        $gstin = strtoupper(trim($in['seller_gstin'] ?? ''));
        if ($gstin !== '' && !Validator::isGstin($gstin, $code)) {
            $e[] = 'Seller GSTIN is invalid or does not match the seller state.';
        }
        $set['seller_gstin'] = $gstin;
        $set['seller_address'] = mb_substr(Validator::cleanText($in['seller_address'] ?? '', true), 0, 500);
        if ($set['seller_address'] === '') {
            $e[] = 'Seller address is required.';
        }
        $set['site_address'] = $set['seller_address'];
        $prefix = strtoupper(trim($in['invoice_prefix'] ?? 'MF'));
        if (!DocumentNumber::isValidPrefix($prefix)) {
            $e[] = 'Invoice prefix must be 1 to 3 letters.';
        }
        $set['invoice_prefix'] = $prefix;

        $otp = $in['otp_mode'] ?? 'disabled';
        if (!in_array($otp, ['disabled', 'dummy', 'sms_webhook', 'firebase'], true)) {
            $e[] = 'Choose an OTP provider.';
        }
        if ($otp === 'dummy') {
            if ($env === 'production') {
                $e[] = 'Dummy OTP is not allowed in production.';
            }
            if (!Validator::isDummyOtp($in['dummy_otp'] ?? '')) {
                $e[] = 'Dummy OTP must be exactly 6 digits.';
            }
            $set['dummy_otp'] = (string) ($in['dummy_otp'] ?? '');
        }
        if ($otp === 'sms_webhook') {
            $url = trim($in['sms_webhook_url'] ?? '');
            if (!filter_var($url, FILTER_VALIDATE_URL) || ($env === 'production' && !str_starts_with(strtolower($url), 'https://'))) {
                $e[] = 'SMS webhook needs a valid https:// URL.';
            }
            if (trim($in['sms_webhook_token'] ?? '') === '') {
                $e[] = 'SMS webhook token is required.';
            }
            $set['sms_webhook_url'] = $url;
            $set['sms_webhook_token'] = trim($in['sms_webhook_token'] ?? '');
            $set['sms_sender_id'] = mb_substr(trim($in['sms_sender_id'] ?? ''), 0, 20);
        }
        if ($otp === 'firebase') {
            foreach (['firebase_web_api_key', 'firebase_auth_domain', 'firebase_project_id', 'firebase_app_id'] as $k) {
                $set[$k] = trim($in[$k] ?? '');
                if ($set[$k] === '') {
                    $e[] = str_replace('_', ' ', $k) . ' is required for Firebase.';
                }
            }
        }
        $set['otp_mode'] = $otp;
        if ($otp === 'disabled') {
            $e[] = 'Choose an OTP provider so customers can sign in.';
        }

        $bool = static fn(string $k) => !empty($in[$k]) && $in[$k] !== '0' ? '1' : '0';
        $set['wallet_enabled'] = $bool('wallet_enabled');
        $set['upi_enabled'] = $bool('upi_enabled');
        $set['bank_enabled'] = $bool('bank_enabled');
        $set['cod_enabled'] = $bool('cod_enabled');
        if ($set['upi_enabled'] === '1') {
            $set['upi_id'] = trim($in['upi_id'] ?? '');
            $set['upi_payee_name'] = Validator::cleanText($in['upi_payee_name'] ?? '');
            if (!Validator::isUpiId($set['upi_id']) || $set['upi_payee_name'] === '') {
                $e[] = 'UPI needs a valid UPI ID and payee name.';
            }
        }
        if ($set['bank_enabled'] === '1') {
            $set['bank_name'] = Validator::cleanText($in['bank_name'] ?? '');
            $set['bank_account_name'] = Validator::cleanText($in['bank_account_name'] ?? '');
            $set['bank_account_number'] = preg_replace('/\s+/', '', (string) ($in['bank_account_number'] ?? ''));
            $set['bank_ifsc'] = strtoupper(trim($in['bank_ifsc'] ?? ''));
            if ($set['bank_name'] === '' || $set['bank_account_name'] === '' || !Validator::isBankAccount($set['bank_account_number']) || !Validator::isIfsc($set['bank_ifsc'])) {
                $e[] = 'Bank transfer needs bank name, account name, a 9–18 digit account number and a valid IFSC.';
            }
        }
        if (!in_array('1', [$set['wallet_enabled'], $set['upi_enabled'], $set['bank_enabled'], $set['cod_enabled']], true)) {
            $e[] = 'Enable at least one payment method.';
        }
        if ($set['upi_enabled'] !== '1' && $set['bank_enabled'] !== '1' && $set['cod_enabled'] !== '1') {
            $e[] = 'Wallet alone cannot be topped up: enable UPI, bank transfer or COD as well.';
        }

        $set['partial_advance_enabled'] = $bool('partial_advance_enabled');
        if ($set['partial_advance_enabled'] === '1') {
            $type = ($in['partial_advance_type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
            $val = trim($in['partial_advance_value'] ?? '20');
            if (!ctype_digit($val) || (int) $val < 1 || ($type === 'percent' && (int) $val > 90)) {
                $e[] = 'Partial advance value must be 1–90 (percent) or a whole rupee amount (fixed).';
            }
            $modes = $in['partial_advance_balance_modes'] ?? 'cod';
            $set['partial_advance_type'] = $type;
            $set['partial_advance_value'] = $val;
            $set['partial_advance_balance_modes'] = in_array($modes, ['cod', 'online', 'both'], true) ? $modes : 'cod';
        }

        $set['unmapped_pincode_prepaid'] = $bool('unmapped_pincode_prepaid');
        $unCod = $in['unmapped_pincode_cod_policy'] ?? 'none';
        $set['unmapped_pincode_cod_policy'] = in_array($unCod, Shipping::COD_POLICIES, true) ? $unCod : 'none';

        // starter pincodes: "pincode,zone_id,cod_policy" per line
        $pins = [];
        foreach (preg_split('/\R/', trim($in['starter_pincodes'] ?? '')) ?: [] as $i => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = array_map('trim', explode(',', $line));
            $pin = $parts[0] ?? '';
            $zone = $parts[1] ?? '';
            $pol = ($parts[2] ?? '') !== '' ? $parts[2] : 'none';
            if (!Validator::isPincode($pin) || ($zone !== '' && !ctype_digit($zone)) || !in_array($pol, Shipping::COD_POLICIES, true)) {
                $e[] = 'Starter pincode line ' . ($i + 1) . ' must be "pincode,zone_id,cod_policy" (e.g. 400001,1,full).';
                continue;
            }
            $pins[] = [$pin, $zone === '' ? null : (int) $zone, $pol];
        }
        if ($set['cod_enabled'] === '1') {
            $hasCod = $set['unmapped_pincode_cod_policy'] !== 'none';
            foreach ($pins as $p) {
                $hasCod = $hasCod || $p[2] !== 'none';
            }
            if (!$hasCod) {
                $e[] = 'COD is enabled: add at least one starter pincode with cod_policy full or advance_only, or set a COD policy for pincodes not in the list.';
            }
        }
        if ($set['unmapped_pincode_prepaid'] !== '1' && $set['unmapped_pincode_cod_policy'] === 'none' && $pins === []) {
            $e[] = 'With prepaid off and COD "none" for unlisted pincodes, add at least one starter pincode or no address will be serviceable.';
        }
        if ($e) {
            throw new InstallException('SETTINGS_INVALID', implode(' ', $e));
        }

        Database::transaction(static function () use ($set, $pins): void {
            foreach ($set as $k => $v) {
                Settings::set($k, $v);
            }
            Settings::set('app_env', Config::environment());
            if (strlen(Settings::str('app_secret_key')) < 32) {
                Settings::set('app_secret_key', Crypto::newSecret());
            }
            Settings::set('base_url', (string) Config::get('base_url'));
            foreach ($pins as [$pin, $zone, $pol]) {
                Database::execute(
                    "INSERT INTO pincodes (pincode, zone_id, cod_policy, status) VALUES (?, ?, ?, 'active') ON DUPLICATE KEY UPDATE zone_id = VALUES(zone_id), cod_policy = VALUES(cod_policy)",
                    [$pin, $zone !== null && Database::fetchValue('SELECT id FROM shipping_zones WHERE id = ?', [$zone]) ? $zone : null, $pol]
                );
            }
        });
        Settings::flush();
        return [];
    }

    // ---- step 6: verify + finish -------------------------------------------------------------------

    /** @return list<array{label:string,ok:bool,detail:string}> */
    public static function verify(bool $httpProbe = true): array
    {
        $c = [];
        $cfg = Config::load(true);
        $c[] = ['label' => 'Configuration file', 'ok' => isset($cfg['db'], $cfg['base_url']), 'detail' => Config::path()];
        $pdo = Database::pdo();
        $m = new Migrator($pdo);
        $tables = array_map('strtolower', $m->existingTables());
        $missing = array_diff(Migrator::TABLES, $tables);
        $c[] = ['label' => '23 tables', 'ok' => $missing === [], 'detail' => $missing ? 'missing: ' . implode(', ', $missing) : count(Migrator::TABLES) . ' found'];
        $trg = $m->existingTriggers();
        $c[] = ['label' => '2 wallet ledger triggers', 'ok' => !array_diff(Migrator::TRIGGERS, $trg), 'detail' => implode(', ', $trg)];
        $c[] = ['label' => 'Baseline migrations', 'ok' => $m->isApplied('0001_schema') && $m->isApplied('0002_seed'), 'detail' => '0001_schema, 0002_seed'];
        $c[] = ['label' => 'Pending migrations', 'ok' => true, 'detail' => count($m->pending()) . ' pending (applied automatically on finish)'];
        $admins = (int) Database::fetchValue("SELECT COUNT(*) FROM users WHERE is_admin = 1 AND status = 'active' AND password IS NOT NULL");
        $c[] = ['label' => 'Administrator', 'ok' => $admins > 0, 'detail' => $admins . ' admin(s)'];
        Settings::flush();
        $c[] = ['label' => 'App secret key', 'ok' => strlen(Settings::str('app_secret_key')) >= 32, 'detail' => 'never change it; keep it in your backup'];
        $otp = Settings::str('otp_mode');
        $otpOk = in_array($otp, ['sms_webhook', 'firebase'], true) || ($otp === 'dummy' && !Config::isProduction());
        $c[] = ['label' => 'OTP provider', 'ok' => $otpOk, 'detail' => $otp];
        $pay = array_filter(['wallet_enabled', 'upi_enabled', 'bank_enabled', 'cod_enabled'], static fn($k) => Settings::bool($k));
        $c[] = ['label' => 'Payment methods', 'ok' => $pay !== [], 'detail' => implode(', ', array_map(static fn($k) => str_replace('_enabled', '', $k), $pay))];
        $fb = (int) Database::fetchValue("SELECT COUNT(*) FROM shipping_zones WHERE is_fallback = 1 AND status = 'active'");
        $c[] = ['label' => 'Exactly one active fallback zone', 'ok' => $fb === 1, 'detail' => $fb . ' found'];
        $c[] = ['label' => 'Invoice prefix', 'ok' => DocumentNumber::isValidPrefix(Settings::str('invoice_prefix')), 'detail' => Settings::str('invoice_prefix')];
        if ($httpProbe) {
            foreach (self::probePaths() as $path) {
                [$ok, $code] = self::probe($path);
                $c[] = ['label' => 'Protected: /' . $path, 'ok' => $ok, 'detail' => 'HTTP ' . $code . ($ok ? '' : ' (must be 403 or 404 - check .htaccess / AllowOverride All)')];
            }
        }
        return $c;
    }

    public static function probePaths(): array
    {
        $paths = ['includes/bootstrap.php', 'database/schema.sql', 'composer.json', 'vendor/autoload.php', 'storage/logs/', 'bin/cron.php', 'config/config.example.json'];
        if (Config::privateDirIsInsideDocroot()) {
            $paths[] = 'storage/private/config.php';
            $paths[] = 'storage/private/install.lock';
        }
        return $paths;
    }

    /** @return array{0:bool,1:int} */
    public static function probe(string $path): array
    {
        $url = rtrim((string) Config::get('base_url'), '/') . '/' . $path;
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_NOBODY => false, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false, CURLOPT_SSL_VERIFYPEER => Config::isProduction()]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $leak = is_string($body) && (str_contains($body, '"password"') || str_contains($body, 'CREATE TABLE') || str_contains($body, '<?php'));
        return [in_array($code, [401, 403, 404], true) && !$leak, $code];
    }

    public static function allOk(array $checks): bool
    {
        foreach ($checks as $c) {
            if (!$c['ok']) {
                return false;
            }
        }
        return true;
    }

    /**
     * Create install.lock exclusively. Two browsers finishing together: exactly one gets true.
     */
    public static function finish(): bool
    {
        $m = new Migrator(Database::pdo());
        $m->applyPending();
        $lock = Config::lockPath();
        $old = umask(0077);
        $fh = @fopen($lock, 'x');
        umask($old);
        if ($fh === false) {
            return false;
        }
        fwrite($fh, json_encode(['installed_at' => gmdate('Y-m-d\TH:i:s\Z'), 'version' => 3]) . "\n");
        fclose($fh);
        @chmod($lock, 0600);
        $cfg = Config::load(true);
        $cfg['installed_at'] = gmdate('Y-m-d\TH:i:s\Z');
        Config::write($cfg);
        @unlink(Config::privateDir() . '/setup-token.txt');
        return true;
    }
}
