<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Integration;

use DateTimeImmutable;
use ManasFresh\Core\ApiException;
use ManasFresh\Core\Database;
use ManasFresh\Core\Money;
use ManasFresh\Core\Time;
use ManasFresh\Services\Cart;
use ManasFresh\Services\Order;
use ManasFresh\Services\Payment;
use ManasFresh\Services\Wallet;

final class OrderFlowTest extends IntegrationTestCase
{
    public function testFullUpiOrderLifecycleWithTaxInvoice(): void
    {
        $admin = self::makeAdmin();
        $u = self::makeUser();
        $o = self::order($u, ['payment_plan' => 'full', 'payment_method' => 'upi']);
        $id = (int) $o['id'];
        self::assertSame('pending', $o['order_status']);
        self::assertSame('1060.00', $o['final_amount'], '1000 + prepaid shipping 60');
        self::assertNotNull($o['payment_expires_at']);
        self::assertSame('27AAPFU0939F1ZV', $o['seller_gstin'], 'seller snapshot at placement');
        self::assertMatchesRegularExpression('/^MF\d{6}[A-HJ-NP-Z2-9]{6}$/', $o['order_number']);
        self::assertReconciled($id);

        Payment::uploadProof($u, $id, 'full', self::png(), 'UTR1');
        self::assertSame('proof_uploaded', Order::row($id)['payment_status']);
        Payment::verify($admin, (int) self::payment($id, 'full')['id'], self::rv($id));
        $o = Order::row($id);
        self::assertSame(['confirmed', 'paid'], [$o['order_status'], $o['payment_status']]);
        self::assertNull($o['payment_expires_at']);
        self::assertNotNull($o['paid_at']);
        self::assertMatchesRegularExpression('#^MFP/\d{4}/\d{6}$#', self::payment($id, 'full')['receipt_number']);

        Order::markProcessing($admin, $id, self::rv($id));
        $inv = Order::ship($admin, $id, self::rv($id), 'Delhivery', 'T1', false);
        self::assertMatchesRegularExpression('#^MFI/\d{4}/\d{6}$#', $inv);
        self::assertSame('tax_invoice', Order::row($id)['invoice_type']);
        Order::deliver($admin, $id, self::rv($id));
        self::assertSame('delivered', Order::row($id)['order_status']);
        self::assertReconciled($id);
    }

    public function testDocumentTypesFollowSnapshot(): void
    {
        $admin = self::makeAdmin();
        $u = self::makeUser();
        // all items 0% -> Bill of Supply
        $p0 = self::makeProduct('500.00', '0.00');
        $o = self::order($u, ['payment_plan' => 'full', 'payment_method' => 'cod'], $p0);
        Order::markProcessing($admin, (int) $o['id'], self::rv((int) $o['id']));
        Order::ship($admin, (int) $o['id'], self::rv((int) $o['id']), 'X', 'T', false);
        self::assertSame('bill_of_supply', Order::row((int) $o['id'])['invoice_type']);

        // placed while GST was off -> Sales Bill even after GST is turned back on
        self::setting('gst_enabled', '0');
        $o2 = self::order($u, ['payment_plan' => 'full', 'payment_method' => 'cod']);
        self::assertSame('0.00', $o2['tax_amount']);
        self::setting('gst_enabled', '1');
        Order::markProcessing($admin, (int) $o2['id'], self::rv((int) $o2['id']));
        $n = Order::ship($admin, (int) $o2['id'], self::rv((int) $o2['id']), 'X', 'T', false);
        self::assertStringStartsWith('MFB/', $n);
        self::assertReconciled((int) $o2['id']);
    }

    public function testPartialAdvanceCodSpecNumbersAndDelivery(): void
    {
        $admin = self::makeAdmin();
        $u = self::makeUser();
        $o = self::order($u, ['payment_plan' => 'partial_advance', 'payment_method' => 'upi', 'balance_mode' => 'cod', 'accept_advance_policy' => true]);
        $id = (int) $o['id'];
        self::assertSame(['1120.00', '224.00', 'cod'], [$o['final_amount'], $o['advance_amount'], $o['shipping_rate_type']]);
        self::assertSame(['26.66', '26.67', '53.33'], [$o['cgst_amount'], $o['sgst_amount'], $o['tax_amount']]);
        self::assertSame('896.00', self::payment($id, 'balance')['amount']);
        self::assertSame('cod_cash', self::payment($id, 'balance')['method']);

        Payment::uploadProof($u, $id, 'advance', self::png(), null);
        Payment::verify($admin, (int) self::payment($id, 'advance')['id'], self::rv($id));
        $o = Order::row($id);
        self::assertSame(['confirmed', 'partially_paid', '224.00'], [$o['order_status'], $o['payment_status'], $o['amount_paid']]);
        self::assertNotNull($o['advance_paid_at']);
        Order::markProcessing($admin, $id, self::rv($id));
        Order::ship($admin, $id, self::rv($id), 'X', 'T', false);
        Order::deliver($admin, $id, self::rv($id));
        $o = Order::row($id);
        self::assertSame(['paid', '1120.00'], [$o['payment_status'], $o['amount_paid']]);
        self::assertSame('verified', self::payment($id, 'balance')['status']);
        self::assertNull(self::payment($id, 'balance')['receipt_number'], 'no receipt for cod_cash');
        self::assertReconciled($id);
    }

    public function testWalletAdvanceOnlineBalanceMustBePaidBeforeDispatch(): void
    {
        $admin = self::makeAdmin();
        $u = self::makeUser(null, 500000);
        $o = self::order($u, ['payment_plan' => 'partial_advance', 'payment_method' => 'wallet', 'balance_mode' => 'online', 'accept_advance_policy' => true]);
        $id = (int) $o['id'];
        self::assertSame('confirmed', $o['order_status'], 'wallet advance confirms at placement');
        self::assertSame('1060.00', $o['final_amount'], 'online balance uses prepaid rate');
        self::assertNotNull($o['balance_due_by']);
        self::assertNull($o['payment_expires_at']);
        self::assertSame(500000 - 21200, Wallet::balance((int) $u['id']));
        Order::markProcessing($admin, $id, self::rv($id));
        try {
            Order::ship($admin, $id, self::rv($id), 'X', 'T', false);
            self::fail('expected BALANCE_UNPAID');
        } catch (ApiException $e) {
            self::assertSame([409, 'BALANCE_UNPAID'], [$e->status, $e->errorCode]);
        }
        try {
            Payment::uploadProof($u, $id, 'balance', self::png(), null);
            self::fail('expected METHOD_REQUIRED');
        } catch (ApiException $e) {
            self::assertSame('METHOD_REQUIRED', $e->errorCode);
        }
        Payment::payBalance(self::fresh($u), $id, 'upi');
        Payment::payBalance(self::fresh($u), $id, 'bank_transfer'); // can still change method
        Payment::uploadProof($u, $id, 'balance', self::png(), 'UTR');
        Payment::reject($admin, (int) self::payment($id, 'balance')['id'], self::rv($id), 'Amount does not match');
        self::assertSame('rejected', self::payment($id, 'balance')['status']);
        self::assertSame('partially_paid', Order::row($id)['payment_status']);
        Payment::payBalance(self::fresh($u), $id, 'wallet');
        $o = Order::row($id);
        self::assertSame('paid', $o['payment_status']);
        Order::ship($admin, $id, self::rv($id), 'X', 'T', false);
        self::assertReconciled($id);
    }

    public function testCancelRefundsOnceAndRestoresStockOnce(): void
    {
        $u = self::makeUser(null, 300000);
        $pid = self::makeProduct('1000.00', '5.00', 10);
        $o = self::order($u, ['payment_plan' => 'full', 'payment_method' => 'wallet'], $pid, 2);
        $id = (int) $o['id'];
        self::assertSame(8, (int) Database::fetchValue('SELECT stock FROM products WHERE id = ?', [$pid]));
        $after = Wallet::balance((int) $u['id']);
        Order::cancel($id, 'customer', 'Changed my mind', null, null, (int) $u['id']);
        self::assertSame($after + Money::toPaise($o['final_amount']), Wallet::balance((int) $u['id']));
        self::assertSame(10, (int) Database::fetchValue('SELECT stock FROM products WHERE id = ?', [$pid]));
        self::assertSame('refunded', Order::row($id)['payment_status']);
        try {
            Order::cancel($id, 'customer', null, null, null, (int) $u['id']);
            self::fail('second cancel must fail');
        } catch (ApiException $e) {
            self::assertSame('INVALID_TRANSITION', $e->errorCode);
        }
        self::assertSame(1, (int) Database::fetchValue("SELECT COUNT(*) FROM wallet_transactions WHERE order_id = ? AND reference_type = 'order_refund'", [$id]));
        self::assertReconciled($id);
    }

    public function testRtoDeductionCapAndCreditNote(): void
    {
        $admin = self::makeAdmin();
        $u = self::makeUser();
        $o = self::order($u, ['payment_plan' => 'partial_advance', 'payment_method' => 'upi', 'balance_mode' => 'cod', 'accept_advance_policy' => true]);
        $id = (int) $o['id'];
        Payment::uploadProof($u, $id, 'advance', self::png(), null);
        Payment::verify($admin, (int) self::payment($id, 'advance')['id'], self::rv($id));
        Order::markProcessing($admin, $id, self::rv($id));
        Order::ship($admin, $id, self::rv($id), 'X', 'T', false);
        self::assertSame(12000, Order::maxRtoDeduction(Order::row($id)));
        try {
            Order::markReturned($admin, $id, self::rv($id), true, 12001, 'Refused at door');
            self::fail('deduction above cap must be rejected');
        } catch (ApiException $e) {
            self::assertSame(422, $e->status);
        }
        Order::markReturned($admin, $id, self::rv($id), true, 12000, 'Refused at door');
        $o = Order::row($id);
        self::assertSame(['returned', 'partially_refunded', '104.00', '120.00'], [$o['order_status'], $o['payment_status'], $o['amount_refunded'], $o['rto_deduction_amount']]);
        self::assertMatchesRegularExpression('#^MFC/\d{4}/\d{6}$#', (string) $o['credit_note_number']);
        self::assertSame('cancelled', self::payment($id, 'balance')['status']);
        self::assertReconciled($id);
    }

    public function testFullPlanRtoHasNoDeduction(): void
    {
        $admin = self::makeAdmin();
        $u = self::makeUser();
        $o = self::order($u, ['payment_plan' => 'full', 'payment_method' => 'cod']);
        $id = (int) $o['id'];
        Order::markProcessing($admin, $id, self::rv($id));
        Order::ship($admin, $id, self::rv($id), 'X', 'T', false);
        self::assertSame(0, Order::maxRtoDeduction(Order::row($id)));
        Order::markReturned($admin, $id, self::rv($id), false, 0, 'Refused delivery');
        self::assertSame('void', Order::row($id)['payment_status']);
    }

    public function testAutoExpirySkipsProofUploaded(): void
    {
        $u = self::makeUser();
        $a = self::order($u, ['payment_plan' => 'full', 'payment_method' => 'upi']);
        $b = self::order($u, ['payment_plan' => 'full', 'payment_method' => 'bank_transfer']);
        Payment::uploadProof($u, (int) $b['id'], 'full', self::png(), null);
        Time::freeze(new DateTimeImmutable('+2 days'));
        Database::execute('UPDATE orders SET payment_expires_at = ? WHERE id IN (?, ?)', [gmdate('Y-m-d H:i:s', time() - 60), (int) $a['id'], (int) $b['id']]);
        Order::expireUnpaid();
        Time::freeze(null);
        self::assertSame('cancelled', Order::row((int) $a['id'])['order_status']);
        self::assertSame('system', Order::row((int) $a['id'])['cancelled_by']);
        self::assertSame('pending', Order::row((int) $b['id'])['order_status']);
    }

    public function testIdempotentDoubleSubmitCreatesOneOrder(): void
    {
        $u = self::makeUser(null, 500000);
        $pid = self::makeProduct();
        Cart::add((int) $u['id'], $pid, 1);
        $addr = self::address($u);
        $in = ['address_id' => $addr['id'], 'payment_plan' => 'partial_advance', 'payment_method' => 'wallet', 'balance_mode' => 'cod', 'accept_advance_policy' => true];
        $run = fn() => \ManasFresh\Services\Idempotency::run((int) $u['id'], 'checkout.place_order', 'same-key-123', 'hash-1', static function () use ($u, $in) {
            $id = Order::place(Database::fetch('SELECT * FROM users WHERE id = ?', [(int) $u['id']]), $in, hash('sha256', 'same-key-123'));
            return ['status' => 201, 'body' => ['data' => ['id' => $id]]];
        });
        $a = $run();
        $b = $run();
        self::assertFalse($a['replayed']);
        self::assertTrue($b['replayed']);
        self::assertSame($a['body'], $b['body']);
        self::assertSame(1, (int) Database::fetchValue('SELECT COUNT(*) FROM orders WHERE user_id = ?', [(int) $u['id']]));
        self::assertSame(1, (int) Database::fetchValue("SELECT COUNT(*) FROM wallet_transactions WHERE user_id = ? AND reference_type = 'order_payment'", [(int) $u['id']]));
        try {
            \ManasFresh\Services\Idempotency::run((int) $u['id'], 'checkout.place_order', 'same-key-123', 'other-hash', static fn() => ['status' => 200, 'body' => []]);
            self::fail('expected key reuse conflict');
        } catch (ApiException $e) {
            self::assertSame('IDEMPOTENCY_KEY_REUSED', $e->errorCode);
        }
    }

    public function testInterstateWithoutGstinIsRejected(): void
    {
        self::setting('seller_gstin', '');
        try {
            $u = self::makeUser();
            Cart::add((int) $u['id'], self::makeProduct(), 1);
            Order::buildQuote($u, ['pincode' => '110001', 'state_code' => '07']);
            self::fail('expected INTERSTATE_NOT_ALLOWED');
        } catch (ApiException $e) {
            self::assertSame([422, 'INTERSTATE_NOT_ALLOWED'], [$e->status, $e->errorCode]);
        } finally {
            self::setting('seller_gstin', '27AAPFU0939F1ZV');
        }
    }

    public function testShippingOverrideMovesDifferenceToLastUnpaidRow(): void
    {
        $admin = self::makeAdmin();
        $u = self::makeUser();
        $o = self::order($u, ['payment_plan' => 'partial_advance', 'payment_method' => 'upi', 'balance_mode' => 'cod', 'accept_advance_policy' => true]);
        $id = (int) $o['id'];
        Order::overrideShipping($admin, $id, self::rv($id), 20000, 'Remote area surcharge');
        $o = Order::row($id);
        self::assertSame('1200.00', $o['final_amount']);
        self::assertSame('976.00', self::payment($id, 'balance')['amount']);
        self::assertSame('224.00', self::payment($id, 'advance')['amount']);
        self::assertReconciled($id);
        try {
            Order::overrideShipping($admin, $id, self::rv($id) - 1, 0, 'stale form');
            self::fail('expected STALE_ORDER');
        } catch (ApiException $e) {
            self::assertSame('STALE_ORDER', $e->errorCode);
        }
    }

    public function testProofRulesAndStaleForms(): void
    {
        $admin = self::makeAdmin();
        $u = self::makeUser(null, 900000);
        $w = self::order($u, ['payment_plan' => 'full', 'payment_method' => 'wallet']);
        try {
            Payment::uploadProof($u, (int) $w['id'], 'full', self::png(), null);
            self::fail('wallet payment needs no proof');
        } catch (ApiException $e) {
            self::assertSame('PAYMENT_CLOSED', $e->errorCode, 'wallet row is already verified');
        }
        $c = self::order($u, ['payment_plan' => 'full', 'payment_method' => 'cod']);
        try {
            Payment::uploadProof($u, (int) $c['id'], 'full', self::png(), null);
            self::fail('cod needs no proof');
        } catch (ApiException $e) {
            self::assertSame('PROOF_NOT_APPLICABLE', $e->errorCode);
        }
        $x = self::order($u, ['payment_plan' => 'full', 'payment_method' => 'upi']);
        Payment::uploadProof($u, (int) $x['id'], 'full', self::png(), null);
        Payment::uploadProof($u, (int) $x['id'], 'full', self::png(), null); // replace proof
        self::assertSame(1, (int) Database::fetchValue("SELECT COUNT(*) FROM order_status_logs WHERE order_id = ? AND reason LIKE '%previous file%'", [(int) $x['id']]));
        try {
            Order::markProcessing($admin, (int) $x['id'], self::rv((int) $x['id']));
            self::fail('pending -> processing is invalid');
        } catch (ApiException $e) {
            self::assertSame('INVALID_TRANSITION', $e->errorCode);
        }
    }
}
