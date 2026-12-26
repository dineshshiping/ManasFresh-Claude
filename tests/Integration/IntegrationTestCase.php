<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Integration;

use ManasFresh\Core\Auth;
use ManasFresh\Core\Config;
use ManasFresh\Core\Crypto;
use ManasFresh\Core\Database;
use ManasFresh\Core\Settings;
use ManasFresh\Core\Time;
use ManasFresh\Core\Url;
use ManasFresh\Install\Migrator;
use ManasFresh\Services\Address;
use ManasFresh\Services\Cart;
use ManasFresh\Services\Idempotency;
use ManasFresh\Services\Order;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Real MySQL/MariaDB. Each test class starts from a freshly reset + installed database.
 * Connection from MF_TEST_DB_* env variables.
 */
abstract class IntegrationTestCase extends TestCase
{
    protected static PDO $pdo;
    protected static string $privateDir;
    protected static int $seq = 0;

    public static function dbConfig(): array
    {
        $e = static fn(string $k, string $d) => (string) (getenv($k) !== false ? getenv($k) : $d);
        return [
            'host' => $e('MF_TEST_DB_HOST', '127.0.0.1'),
            'port' => (int) $e('MF_TEST_DB_PORT', '3306'),
            'name' => $e('MF_TEST_DB_NAME', 'manasfresh_test'),
            'user' => $e('MF_TEST_DB_USER', 'root'),
            'password' => $e('MF_TEST_DB_PASSWORD', ''),
        ];
    }

    public static function setUpBeforeClass(): void
    {
        $db = self::dbConfig();
        try {
            $server = Database::connect(['name' => ''] + $db);
            $server->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $db['name']) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        } catch (\PDOException $e) {
            // restricted users may not create databases; the CI job creates it up front
        }
        try {
            self::$pdo = Database::connect($db);
        } catch (\PDOException $e) {
            self::markTestSkipped('Integration DB not reachable: ' . $e->getMessage());
        }
        Database::setPdo(self::$pdo);
        self::$privateDir = sys_get_temp_dir() . '/mf-private-' . getmypid();
        @mkdir(self::$privateDir, 0700, true);
        Config::setPrivateDir(self::$privateDir);
        Config::override(['db' => $db, 'base_url' => 'https://shop.example.in/', 'environment' => 'testing', 'trusted_proxies' => []]);
        Url::setBase('https://shop.example.in/');
        Settings::override(null);
        $m = new Migrator(self::$pdo);
        $m->reset();
        // Leftover non-ManasFresh tables would make the installer refuse; tests use a dedicated DB.
        $m->installBaseline();
        Settings::flush();
        Crypto::setSecret(null);
        \ManasFresh\Core\RateLimiter::purge(-10);
        static::seedSettings();
    }

    protected static function seedSettings(): void
    {
        $set = [
            'app_secret_key' => 'integration-secret-integration-secret-0123',
            'seller_legal_name' => 'Manas Organics Pvt Ltd', 'seller_state_code' => '27', 'seller_state' => 'Maharashtra',
            'seller_gstin' => '27AAPFU0939F1ZV', 'seller_address' => 'Pune', 'gst_enabled' => '1',
            'wallet_enabled' => '1', 'upi_enabled' => '1', 'upi_id' => 'shop@okaxis', 'upi_payee_name' => 'Manas', 'bank_enabled' => '1',
            'bank_name' => 'SBI', 'bank_account_name' => 'Manas', 'bank_account_number' => '123456789012', 'bank_ifsc' => 'SBIN0001234',
            'cod_enabled' => '1', 'partial_advance_enabled' => '1', 'partial_advance_balance_modes' => 'both',
            'otp_mode' => 'dummy', 'dummy_otp' => '123456', 'admin_notification_email' => 'ops@example.in',
        ];
        foreach ($set as $k => $v) {
            Settings::set($k, $v);
        }
        Settings::flush();
        Database::execute("INSERT INTO pincodes (pincode, zone_id, cod_policy, status, state_code) VALUES ('411001', 1, 'full', 'active', '27'), ('400001', 2, 'advance_only', 'active', '27'), ('411002', 1, 'none', 'active', '27')");
    }

    protected function setUp(): void
    {
        Settings::flush();
        Auth::reset();
        Time::freeze(null);
        $_SESSION = [];
        $_SERVER['REMOTE_ADDR'] = '127.0.0.' . random_int(2, 250);
    }

    protected function tearDown(): void
    {
        Time::freeze(null);
    }

    protected static function setting(string $k, string $v): void
    {
        Settings::set($k, $v);
        Settings::flush();
    }

    protected static function makeUser(?string $phone = null, int $walletPaise = 0): array
    {
        self::$seq++;
        $phone ??= '+9198' . str_pad((string) (getmypid() % 1000), 3, '0', STR_PAD_LEFT) . str_pad((string) self::$seq, 5, '0', STR_PAD_LEFT);
        $id = Database::insert("INSERT INTO users (name, phone, status) VALUES (?, ?, 'active')", ['Customer ' . self::$seq, $phone]);
        if ($walletPaise > 0) {
            Database::transaction(static fn() => \ManasFresh\Services\Wallet::post($id, 'credit', $walletPaise, 'seed:' . $id, 'system', 'Seed'));
        }
        return Database::fetch('SELECT * FROM users WHERE id = ?', [$id]);
    }

    protected static function makeAdmin(): array
    {
        self::$seq++;
        $id = Database::insert("INSERT INTO users (name, email, phone, password, is_admin, status) VALUES (?, ?, ?, ?, 1, 'active')", [
            'Admin ' . self::$seq, 'admin' . self::$seq . '@example.in', '+9197' . str_pad((string) self::$seq, 8, '0', STR_PAD_LEFT), password_hash('AdminPassword123', PASSWORD_DEFAULT),
        ]);
        return Database::fetch('SELECT * FROM users WHERE id = ?', [$id]);
    }

    protected static function makeProduct(string $price = '1000.00', string $gst = '5.00', int $stock = 100, string $weight = '1.200', string $hsn = '0409'): int
    {
        self::$seq++;
        return Database::insert(
            "INSERT INTO products (category_id, sku, name, slug, price, stock, weight, length, width, height, hsn_code, gst_percent, status) VALUES (1, ?, ?, ?, ?, ?, ?, 30, 20, 15, ?, ?, 'active')",
            ['SKU' . self::$seq, 'Product ' . self::$seq, 'product-' . self::$seq, $price, $stock, $weight, $hsn, $gst]
        );
    }

    protected static function address(array $user, string $pincode = '411001', string $state = '27', ?string $gstin = null): array
    {
        return Address::create((int) $user['id'], ['name' => 'Buyer', 'phone' => $user['phone'], 'address_line1' => '1 Road', 'city' => 'Pune', 'state_code' => $state, 'pincode' => $pincode, 'gstin' => $gstin]);
    }

    protected static function fresh(array $user): array
    {
        return Database::fetch('SELECT * FROM users WHERE id = ?', [(int) $user['id']]);
    }

    /** Put one product in the cart and place an order; returns the order row. */
    protected static function order(array $user, array $in, ?int $productId = null, int $qty = 1, ?array $address = null): array
    {
        $productId ??= self::makeProduct();
        Cart::add((int) $user['id'], $productId, $qty);
        $address ??= self::address($user);
        $key = 'k-' . bin2hex(random_bytes(6));
        $res = Idempotency::run((int) $user['id'], 'checkout.place_order', $key, 'h', static function () use ($user, $in, $address, $key): array {
            $id = Order::place(self::fresh($user), $in + ['address_id' => $address['id']], Idempotency::hashKey($key));
            return ['status' => 201, 'body' => ['data' => ['id' => $id]]];
        });
        return Order::row((int) $res['body']['data']['id']);
    }

    protected static function png(int $w = 10, int $h = 10): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'mfpng');
        $im = imagecreatetruecolor($w, $h);
        imagepng($im, $tmp);
        imagedestroy($im);
        return ['name' => 'proof.png', 'tmp_name' => $tmp, 'size' => filesize($tmp), 'field' => 'file'];
    }

    protected static function assertReconciled(int $orderId): void
    {
        self::assertSame([], Order::reconcile($orderId), 'order ' . $orderId . ' reconciles');
    }

    protected static function payment(int $orderId, string $purpose): array
    {
        return Order::paymentByPurpose(Order::payments($orderId), $purpose);
    }

    protected static function rv(int $orderId): int
    {
        return (int) Order::row($orderId)['row_version'];
    }

    /** Run tests/tools/worker.php in parallel processes; returns decoded JSON outputs. */
    protected static function parallel(array $jobs): array
    {
        $procs = [];
        foreach ($jobs as $i => $job) {
            $env = getenv() + ['MF_WORKER_JOB' => json_encode($job), 'MF_WORKER_DB' => json_encode(self::dbConfig()), 'MF_WORKER_PRIVATE' => self::$privateDir];
            $env['MF_WORKER_JOB'] = json_encode($job);
            $env['MF_WORKER_DB'] = json_encode(self::dbConfig());
            $env['MF_WORKER_PRIVATE'] = self::$privateDir;
            $procs[$i] = proc_open([PHP_BINARY, MF_ROOT . '/tests/tools/worker.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, MF_ROOT, $env);
            $procs[$i] = [$procs[$i], $pipes];
        }
        $out = [];
        foreach ($procs as $i => [$p, $pipes]) {
            $o = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            proc_close($p);
            $out[$i] = json_decode((string) $o, true) ?? ['raw' => $o, 'stderr' => $err];
        }
        return $out;
    }
}
