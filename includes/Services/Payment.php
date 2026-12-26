<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Database;
use ManasFresh\Core\Money;
use ManasFresh\Core\Settings;
use ManasFresh\Core\Time;
use ManasFresh\Core\Url;
use ManasFresh\Core\Validator;

/**
 * order_payments actions: proof upload (customer), verify / reject / manual override (admin), and
 * paying the online balance (customer).
 */
final class Payment
{
    private const CLOSED_ORDER = ['cancelled', 'returned', 'delivered'];

    /** Customer uploads or replaces a payment proof. */
    public static function uploadProof(array $user, int $orderId, string $purpose, array $file, ?string $bankRef): array
    {
        if (!in_array($purpose, ['full', 'advance', 'balance'], true)) {
            throw ApiException::validation(['purpose' => 'Must be one of: full, advance, balance.']);
        }
        $bankRef = $bankRef !== null ? Validator::cleanText($bankRef) : null;
        if ($bankRef !== null && mb_strlen($bankRef) > 150) {
            throw ApiException::validation(['bank_reference' => 'Must be at most 150 characters.']);
        }
        // Validate ownership/state before touching the disk.
        self::assertProofAllowed(Database::fetch('SELECT * FROM orders WHERE id = ? AND user_id = ?', [$orderId, (int) $user['id']]), $orderId, $purpose);

        $ref = Upload::storeProof($file, 'proofs');
        try {
            return Database::transaction(static function () use ($user, $orderId, $purpose, $ref, $bankRef): array {
                [$o, $payments] = Order::lock($orderId, null, (int) $user['id']);
                $row = self::assertProofAllowed($o, $orderId, $purpose, $payments);
                $old = $row['proof_file'];
                Database::execute(
                    "UPDATE order_payments SET status = 'proof_uploaded', proof_file = ?, bank_reference = ?, proof_uploaded_at = UTC_TIMESTAMP(), reject_reason = NULL WHERE id = ?",
                    [$ref, $bankRef !== '' ? $bankRef : null, (int) $row['id']]
                );
                Order::bump($o);
                Order::refreshPayment($orderId);
                Order::log($orderId, 'payment', $row['status'], 'proof_uploaded', ucfirst($purpose) . ' proof uploaded' . ($old ? '; previous file: ' . $old : ''), 'customer');
                $o2 = Order::row($orderId);
                Email::notifyAdmin('proof:' . $row['id'] . ':' . substr(hash('sha256', $ref), 0, 12), $row['id'], 'admin_new_proof', ['order' => $o2, 'amount' => $row['amount'], 'purpose' => $purpose], 'order', $orderId);
                return Order::formatForCustomer($o2);
            });
        } catch (\Throwable $e) {
            Upload::deletePrivate($ref);
            throw $e;
        }
    }

    private static function assertProofAllowed(?array $o, int $orderId, string $purpose, ?array $payments = null): array
    {
        if (!$o) {
            throw ApiException::notFound('Order not found.');
        }
        $payments ??= Order::payments($orderId);
        $row = Order::paymentByPurpose($payments, $purpose);
        if (!$row) {
            throw ApiException::notFound('This order has no ' . $purpose . ' payment.');
        }
        if (in_array($row['status'], ['verified', 'cancelled'], true)) {
            throw ApiException::conflict('PAYMENT_CLOSED', 'This payment is already ' . $row['status'] . '.');
        }
        if (in_array($row['method'], ['wallet', 'cod_cash'], true)) {
            throw ApiException::unprocessable('PROOF_NOT_APPLICABLE', 'A proof is not needed for this payment method.');
        }
        if (in_array($o['order_status'], self::CLOSED_ORDER, true)) {
            throw ApiException::conflict('ORDER_CLOSED', 'This order is ' . $o['order_status'] . '.');
        }
        if ($row['method'] === null) {
            throw ApiException::conflict('METHOD_REQUIRED', 'Choose how you will pay the balance first.');
        }
        if ($purpose === 'balance' && $o['order_status'] === 'pending') {
            throw ApiException::conflict('ADVANCE_UNPAID', 'Please pay the advance first.');
        }
        return $row;
    }

    /**
     * Admin verifies a row. Manual override verifies without a proof (reason >= 5 chars, audited).
     */
    public static function verify(array $admin, int $paymentId, int $rowVersion, bool $manual = false, ?string $reason = null, ?string $method = null): void
    {
        $reason = $reason !== null ? Validator::cleanText($reason, true) : null;
        if ($manual && ($reason === null || mb_strlen($reason) < 5 || mb_strlen($reason) > 1000)) {
            throw ApiException::validation(['reason' => 'A manual override needs a reason (5 to 1000 characters).']);
        }
        $p0 = Database::fetch('SELECT order_id FROM order_payments WHERE id = ?', [$paymentId]);
        if (!$p0) {
            throw ApiException::notFound('Payment not found.');
        }
        Database::transaction(static function () use ($admin, $paymentId, $rowVersion, $manual, $reason, $method, $p0): void {
            $orderId = (int) $p0['order_id'];
            [$o, $payments] = Order::lock($orderId, $rowVersion);
            $row = null;
            foreach ($payments as $p) {
                if ((int) $p['id'] === $paymentId) {
                    $row = $p;
                }
            }
            if ($row['status'] === 'verified') {
                throw ApiException::conflict('PAYMENT_ALREADY_VERIFIED', 'This payment is already verified.');
            }
            if ($row['status'] === 'cancelled' || in_array($o['order_status'], self::CLOSED_ORDER, true)) {
                throw ApiException::conflict('PAYMENT_CLOSED', 'This payment can no longer be verified.');
            }
            if (in_array($row['method'], ['wallet', 'cod_cash'], true)) {
                throw ApiException::unprocessable('PROOF_NOT_APPLICABLE', 'Wallet and cash-on-delivery payments are not verified here.');
            }
            if ($row['purpose'] === 'balance' && $o['order_status'] === 'pending') {
                throw ApiException::conflict('ADVANCE_UNPAID', 'Verify the advance first.');
            }
            $setMethod = $row['method'];
            if (!$manual && $row['status'] !== 'proof_uploaded') {
                throw ApiException::conflict('PROOF_REQUIRED', 'There is no uploaded proof to verify. Use manual override if the money was received.');
            }
            if ($setMethod === null) {
                if (!in_array($method, ['upi', 'bank_transfer'], true)) {
                    throw ApiException::validation(['method' => 'Choose the method the balance was received by (UPI or bank transfer).']);
                }
                $setMethod = $method;
            }
            $receipt = DocumentNumber::allocate('payment_receipt');
            Database::execute(
                "UPDATE order_payments SET status = 'verified', method = ?, verified_at = UTC_TIMESTAMP(), verified_by_admin_id = ?, is_manual_override = ?, receipt_number = ?, receipt_date = UTC_TIMESTAMP(), reject_reason = NULL WHERE id = ?",
                [$setMethod, (int) $admin['id'], $manual ? 1 : 0, $receipt, $paymentId]
            );
            Order::bump($o);
            if ($manual) {
                Database::execute('UPDATE orders SET manual_override_used = 1 WHERE id = ?', [$orderId]);
            }
            Order::refreshPayment($orderId);
            Order::log($orderId, 'payment', $row['status'], 'verified', ucfirst($row['purpose']) . ' verified, receipt ' . $receipt . ($manual ? ' (manual override: ' . $reason . ')' : ''), 'admin', $admin, $manual);
            Audit::log($admin, $manual ? 'payment.manual_override' : 'payment.verified', 'order_payment', $paymentId, ['status' => $row['status']], ['status' => 'verified', 'receipt_number' => $receipt, 'reason' => $reason, 'order_id' => $orderId]);
            Order::confirmIfReady($orderId, 'admin', $admin);
            $o2 = Order::row($orderId);
            if (Money::toPaise($o2['amount_paid']) === Money::toPaise($o2['final_amount']) && $o2['paid_at'] === null) {
                Database::execute('UPDATE orders SET paid_at = UTC_TIMESTAMP() WHERE id = ?', [$orderId]);
            }
            Order::assertReconciled($orderId);
            Email::forOrder('payment.verified', Order::row($orderId), 'payment_verified', [
                'amount' => $row['amount'], 'receipt_number' => $receipt,
                'receipt_url' => Url::absolute('user/receipt.php', ['payment_id' => $paymentId]),
            ], (string) $paymentId);
        });
    }

    public static function reject(array $admin, int $paymentId, int $rowVersion, string $reason): void
    {
        $reason = Validator::cleanText($reason, true);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw ApiException::validation(['reason' => 'Enter a reason (5 to 500 characters).']);
        }
        $p0 = Database::fetch('SELECT order_id FROM order_payments WHERE id = ?', [$paymentId]);
        if (!$p0) {
            throw ApiException::notFound('Payment not found.');
        }
        Database::transaction(static function () use ($admin, $paymentId, $rowVersion, $reason, $p0): void {
            $orderId = (int) $p0['order_id'];
            [$o, $payments] = Order::lock($orderId, $rowVersion);
            $row = null;
            foreach ($payments as $p) {
                if ((int) $p['id'] === $paymentId) {
                    $row = $p;
                }
            }
            if ($row['status'] !== 'proof_uploaded') {
                throw ApiException::conflict('NO_PROOF_TO_REJECT', 'Only an uploaded proof can be rejected.');
            }
            Database::execute("UPDATE order_payments SET status = 'rejected', reject_reason = ?, rejected_at = UTC_TIMESTAMP() WHERE id = ?", [$reason, $paymentId]);
            Order::bump($o);
            if ($o['order_status'] === 'pending' && in_array($row['purpose'], ['full', 'advance'], true)) {
                Database::execute('UPDATE orders SET payment_expires_at = ? WHERE id = ?', [Time::dbPlus('PT' . max(1, Settings::int('unpaid_order_expiry_hours', 24)) . 'H'), $orderId]);
            }
            Order::refreshPayment($orderId);
            Order::log($orderId, 'payment', 'proof_uploaded', 'rejected', $reason, 'admin', $admin);
            Audit::log($admin, 'payment.rejected', 'order_payment', $paymentId, ['status' => 'proof_uploaded'], ['status' => 'rejected', 'reason' => $reason, 'order_id' => $orderId]);
            Email::forOrder('payment.rejected', Order::row($orderId), 'payment_rejected', ['reason' => $reason], $paymentId . ':' . substr(hash('sha256', (string) $row['proof_file']), 0, 12));
        });
    }

    /** Customer chooses how to pay the online balance (wallet pays immediately). */
    public static function payBalance(array $user, int $orderId, string $method): array
    {
        if (!in_array($method, PartialAdvance::PREPAID_METHODS, true)) {
            throw ApiException::validation(['method' => 'Choose wallet, UPI or bank transfer.']);
        }
        if (!in_array($method, PartialAdvance::enabledPrepaidMethods(), true)) {
            throw ApiException::unprocessable('PAYMENT_OPTION_UNAVAILABLE', 'This payment method is not available right now.', ['method' => 'Not available.']);
        }
        return Database::transaction(static function () use ($user, $orderId, $method): array {
            [$o, $payments] = Order::lock($orderId, null, (int) $user['id']);
            if ($o['payment_plan'] !== 'partial_advance' || $o['balance_mode'] !== 'online') {
                throw ApiException::unprocessable('NOT_APPLICABLE', 'This order has no online balance to pay.');
            }
            if (in_array($o['order_status'], self::CLOSED_ORDER, true) || $o['order_status'] === 'shipped') {
                throw ApiException::conflict('ORDER_CLOSED', 'This order is ' . $o['order_status'] . '.');
            }
            if ($o['order_status'] === 'pending') {
                throw ApiException::conflict('ADVANCE_UNPAID', 'Please pay the advance first.');
            }
            $row = Order::paymentByPurpose($payments, 'balance');
            if (!$row || !in_array($row['status'], ['awaiting_payment', 'rejected'], true)) {
                throw ApiException::conflict('PAYMENT_CLOSED', 'The balance payment cannot be changed now.');
            }
            $amount = Money::toPaise($row['amount']);
            if ($method === 'wallet') {
                $tx = Wallet::post((int) $user['id'], 'debit', $amount, 'order_payment:' . $orderId . ':balance', 'order_payment', 'Balance for order ' . $o['order_number'], $orderId);
                Database::execute("UPDATE order_payments SET method = 'wallet', status = 'verified', verified_at = UTC_TIMESTAMP(), wallet_transaction_id = ?, reject_reason = NULL WHERE id = ?", [$tx['id'], (int) $row['id']]);
                Order::bump($o);
                Order::refreshPayment($orderId);
                Database::execute('UPDATE orders SET paid_at = UTC_TIMESTAMP() WHERE id = ? AND paid_at IS NULL AND amount_paid = final_amount', [$orderId]);
                Order::log($orderId, 'payment', $row['status'], 'verified', 'Balance paid from wallet', 'customer');
            } else {
                Database::execute('UPDATE order_payments SET method = ? WHERE id = ?', [$method, (int) $row['id']]);
                Order::bump($o);
                Order::log($orderId, 'payment', $row['method'] ?? 'none', $method, 'Balance method chosen', 'customer');
            }
            Order::assertReconciled($orderId);
            return Order::formatForCustomer(Order::row($orderId));
        });
    }
}
