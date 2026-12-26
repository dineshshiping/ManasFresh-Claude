<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Integration;

use ManasFresh\Core\Database;
use ManasFresh\Services\Cart;
use ManasFresh\Services\Order;
use ManasFresh\Services\Payment;
use ManasFresh\Services\Wallet;

/** Real parallel processes (tests/tools/worker.php). */
final class ConcurrencyTest extends IntegrationTestCase
{
    public function testLastUnitIsSoldOnce(): void
    {
        $pid = self::makeProduct('1000.00', '5.00', 1);
        $jobs = [];
        foreach ([1, 2] as $i) {
            $u = self::makeUser(null, 500000);
            Cart::add((int) $u['id'], $pid, 1);
            $a = self::address($u);
            $jobs[] = ['type' => 'place', 'user_id' => (int) $u['id'], 'key' => 'race-' . $i, 'input' => ['address_id' => $a['id'], 'payment_plan' => 'full', 'payment_method' => 'wallet'], 'start_at' => microtime(true) + 1.0];
        }
        $res = self::parallel($jobs);
        $ok = array_filter($res, static fn($r) => ($r['ok'] ?? false) === true);
        self::assertCount(1, $ok, json_encode($res));
        self::assertSame(0, (int) Database::fetchValue('SELECT stock FROM products WHERE id = ?', [$pid]));
        self::assertSame([], Wallet::reconciliation());
    }

    public function testTwoAdminsVerifySamePaymentOneWins(): void
    {
        $a1 = self::makeAdmin();
        $a2 = self::makeAdmin();
        $u = self::makeUser();
        $o = self::order($u, ['payment_plan' => 'full', 'payment_method' => 'upi']);
        Payment::uploadProof($u, (int) $o['id'], 'full', self::png(), null);
        $pid = (int) self::payment((int) $o['id'], 'full')['id'];
        $rv = self::rv((int) $o['id']);
        $start = microtime(true) + 1.0;
        $res = self::parallel([
            ['type' => 'verify', 'admin_id' => (int) $a1['id'], 'payment_id' => $pid, 'row_version' => $rv, 'start_at' => $start],
            ['type' => 'verify', 'admin_id' => (int) $a2['id'], 'payment_id' => $pid, 'row_version' => $rv, 'start_at' => $start],
        ]);
        $ok = array_values(array_filter($res, static fn($r) => ($r['ok'] ?? false) === true));
        $fail = array_values(array_filter($res, static fn($r) => ($r['ok'] ?? true) === false));
        self::assertCount(1, $ok, json_encode($res));
        self::assertSame(409, $fail[0]['status']);
        self::assertSame(1, (int) Database::fetchValue("SELECT COUNT(*) FROM order_payments WHERE id = ? AND receipt_number IS NOT NULL", [$pid]));
        self::assertReconciled((int) $o['id']);
    }

    public function testDocumentNumbersStayConsecutiveUnderConcurrency(): void
    {
        $start = microtime(true) + 1.0;
        $res = self::parallel([
            ['type' => 'doc', 'doc_type' => 'sales_bill', 'count' => 15, 'start_at' => $start],
            ['type' => 'doc', 'doc_type' => 'sales_bill', 'count' => 15, 'start_at' => $start],
            ['type' => 'doc', 'doc_type' => 'sales_bill', 'count' => 15, 'start_at' => $start],
        ]);
        $all = [];
        foreach ($res as $r) {
            self::assertTrue($r['ok'] ?? false, json_encode($r));
            $all = array_merge($all, $r['numbers']);
        }
        $n = array_map(static fn($x) => (int) substr($x, -6), $all);
        sort($n);
        self::assertSame(range($n[0], $n[0] + 44), $n, 'no gaps, no duplicates');
    }

    public function testCustomerCancelAndAdminRejectRefundOnce(): void
    {
        $admin = self::makeAdmin();
        $u = self::makeUser(null, 100000);
        $w = Wallet::createWithdrawal($u, 50000, 'upi', ['upi_id' => 'x@okaxis'], hash('sha256', 'cr'));
        $start = microtime(true) + 1.0;
        self::parallel([
            ['type' => 'wallet_cancel', 'user_id' => (int) $u['id'], 'request_id' => $w['id'], 'start_at' => $start],
            ['type' => 'wallet_reject', 'admin_id' => (int) $admin['id'], 'request_id' => $w['id'], 'start_at' => $start],
        ]);
        self::assertSame(100000, Wallet::balance((int) $u['id']));
        self::assertSame(1, (int) Database::fetchValue("SELECT COUNT(*) FROM wallet_transactions WHERE wallet_request_id = ? AND reference_type = 'withdrawal_reversal'", [$w['id']]));
        self::assertContains(Database::fetchValue('SELECT status FROM wallet_requests WHERE id = ?', [$w['id']]), ['cancelled', 'rejected']);
    }

    public function testDoubleSubmitSameKeyInParallelCreatesOneOrder(): void
    {
        $u = self::makeUser(null, 500000);
        Cart::add((int) $u['id'], self::makeProduct(), 1);
        $a = self::address($u);
        $job = ['type' => 'place', 'user_id' => (int) $u['id'], 'key' => 'dbl-submit', 'input' => ['address_id' => $a['id'], 'payment_plan' => 'full', 'payment_method' => 'wallet'], 'start_at' => microtime(true) + 1.0];
        $res = self::parallel([$job, $job]);
        self::assertSame(1, (int) Database::fetchValue('SELECT COUNT(*) FROM orders WHERE user_id = ?', [(int) $u['id']]), json_encode($res));
        $ok = array_filter($res, static fn($r) => ($r['ok'] ?? false) === true);
        foreach ($ok as $r) {
            self::assertSame((int) Database::fetchValue('SELECT id FROM orders WHERE user_id = ?', [(int) $u['id']]), (int) $r['order_id']);
        }
        self::assertReconciled((int) Database::fetchValue('SELECT id FROM orders WHERE user_id = ?', [(int) $u['id']]));
        self::assertSame(1, count(Order::payments((int) Database::fetchValue('SELECT id FROM orders WHERE user_id = ?', [(int) $u['id']]))));
    }
}
