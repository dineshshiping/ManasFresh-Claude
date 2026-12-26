<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Integration;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Crypto;
use ManasFresh\Core\Database;
use ManasFresh\Services\Wallet;

final class WalletTest extends IntegrationTestCase
{
    public function testTopupApproveExactlyOnceWithReceipt(): void
    {
        $admin = self::makeAdmin();
        $u = self::makeUser();
        $r = Wallet::createTopup($u, 50000, self::png(), 'UTR555', hash('sha256', 'k1'));
        self::assertSame('pending', $r['status']);
        self::assertNotEmpty($r['payment_instructions']);
        Wallet::approve($admin, $r['id'], null, null);
        self::assertSame(50000, Wallet::balance((int) $u['id']));
        try {
            Wallet::approve($admin, $r['id'], null, null);
            self::fail('second approve must fail');
        } catch (ApiException $e) {
            self::assertSame('REQUEST_ALREADY_PROCESSED', $e->errorCode);
        }
        self::assertSame(50000, Wallet::balance((int) $u['id']));
        self::assertMatchesRegularExpression('#^MFP/#', (string) Database::fetchValue('SELECT receipt_number FROM wallet_requests WHERE id = ?', [$r['id']]));
        self::assertSame([], Wallet::reconciliation());
    }

    public function testWithdrawalHoldRejectAndCancelReversal(): void
    {
        $admin = self::makeAdmin();
        $u = self::makeUser(null, 100000);
        $w = Wallet::createWithdrawal($u, 40000, 'bank_transfer', ['bank_account_name' => 'A', 'bank_account_number' => '123456789012', 'bank_ifsc' => 'SBIN0001234'], hash('sha256', 'w1'));
        self::assertSame(60000, Wallet::balance((int) $u['id']), 'hold debit');
        $enc = (string) Database::fetchValue('SELECT payout_details FROM wallet_requests WHERE id = ?', [$w['id']]);
        self::assertStringStartsWith('enc1:', $enc);
        self::assertStringNotContainsString('123456789012', $enc);
        self::assertSame('123456789012', Wallet::revealPayout($admin, $w['id'])['bank_account_number']);
        self::assertSame(1, (int) Database::fetchValue("SELECT COUNT(*) FROM admin_audit_logs WHERE action = 'wallet.payout_details_viewed' AND resource_id = ?", [(string) $w['id']]));
        Wallet::reject($admin, $w['id'], 'Bank details are wrong');
        self::assertSame(100000, Wallet::balance((int) $u['id']));
        self::assertNull(Database::fetchValue('SELECT payout_details FROM wallet_requests WHERE id = ?', [$w['id']]));

        $w2 = Wallet::createWithdrawal(self::fresh($u), 30000, 'upi', ['upi_id' => 'a@okaxis'], hash('sha256', 'w2'));
        Wallet::cancelRequest(self::fresh($u), $w2['id']);
        self::assertSame(100000, Wallet::balance((int) $u['id']));
        try {
            Wallet::createWithdrawal(self::fresh($u), 200000, 'upi', ['upi_id' => 'a@okaxis'], hash('sha256', 'w3'));
            self::fail('cannot withdraw more than balance');
        } catch (ApiException $e) {
            self::assertSame(422, $e->status);
        }
        self::assertSame([], Wallet::reconciliation());
    }

    public function testAdminCannotApproveOwnRequest(): void
    {
        $admin = self::makeAdmin();
        $r = Wallet::createTopup($admin, 20000, self::png(), null, hash('sha256', 'self'));
        $this->expectException(ApiException::class);
        Wallet::approve($admin, $r['id'], null, null);
    }

    public function testLedgerIsAppendOnly(): void
    {
        $u = self::makeUser(null, 1000);
        foreach (['UPDATE wallet_transactions SET amount = 0 WHERE user_id = ?', 'DELETE FROM wallet_transactions WHERE user_id = ?'] as $sql) {
            try {
                Database::execute($sql, [(int) $u['id']]);
                self::fail('trigger must block: ' . $sql);
            } catch (\PDOException $e) {
                self::assertStringContainsString('append-only', $e->getMessage());
            }
        }
    }

    public function testSameOperationKeyCreditsOnce(): void
    {
        $u = self::makeUser();
        Database::transaction(static fn() => Wallet::post((int) $u['id'], 'credit', 500, 'test-op:1', 'system', 'x'));
        $r = Database::transaction(static fn() => Wallet::post((int) $u['id'], 'credit', 500, 'test-op:1', 'system', 'x'));
        self::assertFalse($r['created']);
        self::assertSame(500, Wallet::balance((int) $u['id']));
        self::assertNotEmpty(Crypto::secret());
    }
}
