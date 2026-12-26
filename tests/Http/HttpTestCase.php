<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Http;

use ManasFresh\Core\Database;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Black-box tests against a running, installed site (Apache + PHP-FPM in CI).
 *   MF_HTTP_BASE_URL   e.g. http://127.0.0.1:8080/ or http://127.0.0.1:8080/shop/
 *   MF_HTTP_DB_*       the site's database (to toggle settings), same keys as MF_TEST_DB_*
 *   MF_HTTP_ADMIN_EMAIL / MF_HTTP_ADMIN_PASSWORD, MF_HTTP_DUMMY_OTP (site installed with dummy OTP)
 */
abstract class HttpTestCase extends TestCase
{
    protected static string $base;
    protected static ?PDO $db = null;
    protected string $jar;
    protected string $csrf = '';

    public static function setUpBeforeClass(): void
    {
        $b = getenv('MF_HTTP_BASE_URL');
        if (!is_string($b) || $b === '') {
            self::markTestSkipped('MF_HTTP_BASE_URL not set');
        }
        self::$base = rtrim($b, '/') . '/';
        $e = static fn(string $k, string $d) => (string) (getenv($k) !== false ? getenv($k) : $d);
        try {
            self::$db = Database::connect([
                'host' => $e('MF_HTTP_DB_HOST', '127.0.0.1'), 'port' => (int) $e('MF_HTTP_DB_PORT', '3306'),
                'name' => $e('MF_HTTP_DB_NAME', 'manasfresh_http'), 'user' => $e('MF_HTTP_DB_USER', 'root'), 'password' => $e('MF_HTTP_DB_PASSWORD', ''),
            ]);
        } catch (\PDOException) {
            self::$db = null;
        }
    }

    protected function setUp(): void
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'mfjar');
        $this->csrf = '';
    }

    protected function tearDown(): void
    {
        @unlink($this->jar);
    }

    /** @return array{status:int,headers:array<string,string>,body:string,json:?array} */
    protected function http(string $method, string $path, mixed $body = null, array $headers = [], bool $json = true): array
    {
        $ch = curl_init(self::$base . ltrim($path, '/'));
        $h = [];
        foreach ($headers as $k => $v) {
            $h[] = $k . ': ' . $v;
        }
        $opts = [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_TIMEOUT => 30,
        ];
        if (is_array($body) && !$json) {
            $opts[CURLOPT_POSTFIELDS] = $body; // multipart
        } elseif ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = is_string($body) ? $body : json_encode($body);
            if (!isset($headers['Content-Type'])) {
                $h[] = 'Content-Type: application/json';
            }
        }
        $opts[CURLOPT_HTTPHEADER] = $h;
        curl_setopt_array($ch, $opts);
        $raw = (string) curl_exec($ch);
        $hs = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $hdrs = [];
        foreach (explode("\r\n", substr($raw, 0, $hs)) as $line) {
            if (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $hdrs[strtolower(trim($k))] = trim($v);
            }
        }
        $b = substr($raw, $hs);
        $j = json_decode($b, true);
        return ['status' => $status, 'headers' => $hdrs, 'body' => $b, 'json' => is_array($j) ? $j : null];
    }

    protected function api(string $method, string $path, mixed $body = null, array $headers = []): array
    {
        if ($method !== 'GET' && !isset($headers['X-CSRF-Token'])) {
            $headers['X-CSRF-Token'] = $this->csrf;
        }
        $r = $this->http($method, 'api/' . $path, $body, $headers, !(is_array($body) && ($headers['__multipart'] ?? false)));
        if (isset($r['json']['data']['csrf_token'])) {
            $this->csrf = $r['json']['data']['csrf_token'];
        }
        return $r;
    }

    protected function upload(string $path, array $fields, array $headers = []): array
    {
        $headers['X-CSRF-Token'] = $this->csrf;
        return $this->http('POST', 'api/' . $path, $fields, $headers, false);
    }

    protected function session(): void
    {
        $r = $this->api('GET', 'auth/session.php');
        self::assertSame(200, $r['status'], $r['body']);
        $this->csrf = $r['json']['data']['csrf_token'];
    }

    protected function login(?string $phone = null): string
    {
        $phone ??= '+9196' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        $this->session();
        $r = $this->api('POST', 'auth/request-otp.php', ['phone' => $phone, 'purpose' => 'login']);
        self::assertSame(200, $r['status'], $r['body']);
        $r = $this->api('POST', 'auth/verify-otp.php', ['challenge_id' => $r['json']['data']['challenge_id'], 'phone' => $phone, 'otp' => (string) (getenv('MF_HTTP_DUMMY_OTP') ?: '123456')]);
        self::assertSame(200, $r['status'], $r['body']);
        return $phone;
    }

    protected static function setting(string $k, string $v): void
    {
        if (!self::$db) {
            self::markTestSkipped('MF_HTTP_DB_* not reachable');
        }
        $st = self::$db->prepare('UPDATE settings SET setting_value = ? WHERE setting_key = ?');
        $st->execute([$v, $k]);
    }

    protected static function anyProductId(): int
    {
        if (!self::$db) {
            self::markTestSkipped('MF_HTTP_DB_* not reachable');
        }
        $id = self::$db->query("SELECT id FROM products WHERE status = 'active' AND stock > 5 ORDER BY id LIMIT 1")->fetchColumn();
        if (!$id) {
            self::$db->exec("INSERT INTO products (category_id, sku, name, slug, price, stock, weight, length, width, height, hsn_code, gst_percent, status) VALUES (1, 'HTTP-1', 'HTTP test product', 'http-test-product', 500.00, 1000, 0.500, 10, 10, 10, '0409', 5, 'active')");
            $id = self::$db->lastInsertId();
        }
        return (int) $id;
    }

    protected static function pngFile(int $w = 8, int $h = 8): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'mfpng') . '.png';
        $im = imagecreatetruecolor($w, $h);
        imagepng($im, $tmp);
        imagedestroy($im);
        return $tmp;
    }

    /** Signed-in customer with a pending full-UPI order; returns [orderId, paymentRowPurpose]. */
    protected function pendingUpiOrder(): int
    {
        $this->login();
        $pid = self::anyProductId();
        $r = $this->api('POST', 'cart/add.php', ['product_id' => $pid, 'quantity' => 1]);
        self::assertSame(200, $r['status'], $r['body']);
        $r = $this->api('POST', 'user/addresses.php', ['name' => 'T', 'phone' => '9876543210', 'address_line1' => 'A', 'city' => 'Pune', 'state_code' => '27', 'pincode' => '411001']);
        self::assertSame(201, $r['status'], $r['body']);
        $r = $this->api('POST', 'checkout/place-order.php', ['address_id' => $r['json']['data']['id'], 'payment_plan' => 'full', 'payment_method' => 'upi'], ['Idempotency-Key' => bin2hex(random_bytes(8))]);
        self::assertSame(201, $r['status'], $r['body']);
        return (int) $r['json']['data']['id'];
    }
}
