<?php
declare(strict_types=1);

/**
 * Helper process for concurrency tests. Reads MF_WORKER_JOB (JSON) and prints a JSON result.
 * Jobs wait until a shared start time so that they really overlap.
 */

define('MF_TESTING', true);
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
restore_exception_handler();

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Config;
use ManasFresh\Core\Database;
use ManasFresh\Core\Url;
use ManasFresh\Services\DocumentNumber;
use ManasFresh\Services\Idempotency;
use ManasFresh\Services\Order;
use ManasFresh\Services\Payment;
use ManasFresh\Services\Wallet;

$job = json_decode((string) getenv('MF_WORKER_JOB'), true);
$db = json_decode((string) getenv('MF_WORKER_DB'), true);
Config::setPrivateDir((string) getenv('MF_WORKER_PRIVATE'));
Config::override(['db' => $db, 'base_url' => 'https://shop.example.in/', 'environment' => 'testing']);
Url::setBase('https://shop.example.in/');
Database::setPdo(Database::connect($db));

if (isset($job['start_at'])) {
    while (microtime(true) < (float) $job['start_at']) {
        usleep(1000);
    }
}
$user = static fn(int $id) => Database::fetch('SELECT * FROM users WHERE id = ?', [$id]);
try {
    $result = match ($job['type']) {
        'place' => (static function () use ($job, $user) {
            $key = $job['key'];
            $r = Idempotency::run((int) $job['user_id'], 'checkout.place_order', $key, $job['hash'] ?? 'h', static function () use ($job, $user, $key) {
                $id = Order::place($user((int) $job['user_id']), $job['input'], Idempotency::hashKey($key));
                return ['status' => 201, 'body' => ['data' => ['id' => $id]]];
            });
            return ['ok' => true, 'order_id' => $r['body']['data']['id'], 'replayed' => $r['replayed']];
        })(),
        'verify' => (static function () use ($job, $user) {
            Payment::verify($user((int) $job['admin_id']), (int) $job['payment_id'], (int) $job['row_version']);
            return ['ok' => true];
        })(),
        'doc' => (static function () use ($job) {
            $nums = [];
            for ($i = 0; $i < (int) $job['count']; $i++) {
                $nums[] = Database::transaction(static fn() => DocumentNumber::allocate($job['doc_type']));
            }
            return ['ok' => true, 'numbers' => $nums];
        })(),
        'wallet_cancel' => (static function () use ($job, $user) {
            Wallet::cancelRequest($user((int) $job['user_id']), (int) $job['request_id']);
            return ['ok' => true];
        })(),
        'wallet_reject' => (static function () use ($job, $user) {
            Wallet::reject($user((int) $job['admin_id']), (int) $job['request_id'], 'Rejected by test');
            return ['ok' => true];
        })(),
        default => ['ok' => false, 'error' => 'unknown job'],
    };
} catch (ApiException $e) {
    $result = ['ok' => false, 'status' => $e->status, 'code' => $e->errorCode, 'message' => $e->getMessage()];
} catch (\Throwable $e) {
    $result = ['ok' => false, 'status' => 500, 'code' => 'EXCEPTION', 'message' => $e->getMessage()];
}
echo json_encode($result);
