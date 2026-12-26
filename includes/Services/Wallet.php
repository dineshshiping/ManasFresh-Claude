<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Crypto;
use ManasFresh\Core\Database;
use ManasFresh\Core\Money;
use ManasFresh\Core\Settings;
use ManasFresh\Core\Time;
use ManasFresh\Core\Validator;

/**
 * Wallet (section 13). The ledger is append-only (DB triggers). Every change locks the user row,
 * uses a unique operation_key and records balance_before / balance_after.
 */
final class Wallet
{
    public static function opKey(string $op): string
    {
        return hash('sha256', $op);
    }

    /**
     * Credit or debit inside the caller's transaction. Idempotent per operation key: a repeated key
     * returns the existing ledger row and changes nothing.
     *
     * @return array{id:int,created:bool,balance_after:int}
     */
    public static function post(int $userId, string $type, int $amount, string $operation, string $referenceType, string $description, ?int $orderId = null, ?int $requestId = null, ?int $adminId = null, ?string $referenceId = null): array
    {
        if (!Database::inTransaction()) {
            throw new \LogicException('Wallet changes must run inside a transaction.');
        }
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Wallet amount must be positive.');
        }
        $key = self::opKey($operation);
        $user = Database::fetch('SELECT id, wallet_balance FROM users WHERE id = ? FOR UPDATE', [$userId]);
        if (!$user) {
            throw ApiException::notFound('User not found.');
        }
        $existing = Database::fetch('SELECT id, balance_after FROM wallet_transactions WHERE operation_key = ?', [$key]);
        if ($existing) {
            return ['id' => (int) $existing['id'], 'created' => false, 'balance_after' => Money::toPaise($existing['balance_after'])];
        }
        $before = Money::toPaise($user['wallet_balance']);
        $after = $type === 'credit' ? $before + $amount : $before - $amount;
        if ($after < 0) {
            throw ApiException::unprocessable('INSUFFICIENT_WALLET_BALANCE', 'Your wallet balance is not enough for this payment.');
        }
        $id = Database::insert(
            'INSERT INTO wallet_transactions (user_id, operation_key, amount, type, description, order_id, wallet_request_id, reference_type, reference_id, balance_before, balance_after, created_by_admin_id, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())',
            [$userId, $key, Money::toDecimal($amount), $type, mb_substr($description, 0, 500), $orderId, $requestId, $referenceType, $referenceId ?? $operation, Money::toDecimal($before), Money::toDecimal($after), $adminId]
        );
        Database::execute('UPDATE users SET wallet_balance = ? WHERE id = ?', [Money::toDecimal($after), $userId]);
        return ['id' => $id, 'created' => true, 'balance_after' => $after];
    }

    public static function balance(int $userId): int
    {
        return Money::toPaise((string) Database::fetchValue('SELECT wallet_balance FROM users WHERE id = ?', [$userId]));
    }

    public static function transactions(int $userId, int $page, int $size): array
    {
        $total = (int) Database::fetchValue('SELECT COUNT(*) FROM wallet_transactions WHERE user_id = ?', [$userId]);
        $rows = Database::fetchAll(
            'SELECT id, amount, type, description, order_id, wallet_request_id, reference_type, balance_before, balance_after, created_at
             FROM wallet_transactions WHERE user_id = ? ORDER BY id DESC LIMIT ' . $size . ' OFFSET ' . (($page - 1) * $size),
            [$userId]
        );
        return [
            'items' => array_map(static fn($r) => [
                'id' => (int) $r['id'], 'type' => $r['type'], 'amount' => $r['amount'], 'description' => $r['description'],
                'order_id' => $r['order_id'] !== null ? (int) $r['order_id'] : null,
                'wallet_request_id' => $r['wallet_request_id'] !== null ? (int) $r['wallet_request_id'] : null,
                'reference_type' => $r['reference_type'], 'balance_before' => $r['balance_before'], 'balance_after' => $r['balance_after'],
                'created_at' => Time::iso($r['created_at']),
            ], $rows),
            'page' => $page, 'page_size' => $size, 'total' => $total, 'total_pages' => (int) ceil($total / max(1, $size)),
        ];
    }

    // ---- top-up -----------------------------------------------------------------------------------

    public static function createTopup(array $user, int $amount, array $file, ?string $note, string $idemKeyHash): array
    {
        if (!Settings::bool('wallet_enabled')) {
            throw ApiException::unprocessable('WALLET_DISABLED', 'Wallet is not available right now.');
        }
        if (!Settings::bool('upi_enabled') && !Settings::bool('bank_enabled')) {
            throw ApiException::unprocessable('TOPUP_UNAVAILABLE', 'Wallet top-up is not available right now.');
        }
        $min = Settings::paise('wallet_min_addition');
        $max = Settings::paise('wallet_max_addition');
        if ($amount < $min || ($max > 0 && $amount > $max)) {
            throw ApiException::validation(['amount' => 'Amount must be between ' . Money::format($min) . ' and ' . Money::format($max) . '.']);
        }
        $ref = Upload::storeProof($file, 'topups');
        try {
            return Database::transaction(static function () use ($user, $amount, $ref, $note, $idemKeyHash): array {
                $id = Database::insert(
                    "INSERT INTO wallet_requests (user_id, idempotency_key, request_type, amount, payment_proof, reference_note, status, created_at)
                     VALUES (?, ?, 'topup', ?, ?, ?, 'pending', UTC_TIMESTAMP())",
                    [(int) $user['id'], $idemKeyHash, Money::toDecimal($amount), $ref, $note]
                );
                Email::notifyAdmin('wallet_request', $id, 'admin_new_wallet_request', ['type' => 'top-up', 'amount' => Money::toDecimal($amount)], 'wallet_request', $id);
                return self::getRequest((int) $user['id'], $id);
            });
        } catch (\Throwable $e) {
            Upload::deletePrivate($ref);
            throw $e;
        }
    }

    // ---- withdrawal -------------------------------------------------------------------------------

    public static function validatePayout(array $data): array
    {
        $v = new Validator($data);
        $method = $v->enum('payout_method', ['upi', 'bank_transfer']);
        $details = [];
        if ($method === 'upi') {
            $upi = trim((string) ($data['upi_id'] ?? ''));
            if (!Validator::isUpiId($upi)) {
                $v->error('upi_id', 'Enter a valid UPI ID (name@bank).');
            }
            $details = ['upi_id' => $upi];
        } elseif ($method === 'bank_transfer') {
            $name = $v->text('bank_account_name', 150, true);
            $acc = preg_replace('/\s+/', '', (string) ($data['bank_account_number'] ?? ''));
            $ifsc = strtoupper(trim((string) ($data['bank_ifsc'] ?? '')));
            if (!Validator::isBankAccount($acc)) {
                $v->error('bank_account_number', 'Account number must be 9 to 18 digits.');
            }
            if (!Validator::isIfsc($ifsc)) {
                $v->error('bank_ifsc', 'Enter a valid IFSC (e.g. SBIN0001234).');
            }
            $details = ['bank_account_name' => $name, 'bank_account_number' => $acc, 'bank_ifsc' => $ifsc];
        }
        $v->throwIfErrors();
        return [$method, $details];
    }

    public static function createWithdrawal(array $user, int $amount, string $method, array $details, string $idemKeyHash): array
    {
        if (!Settings::bool('wallet_enabled') || !Settings::bool('wallet_withdrawal_enabled')) {
            throw ApiException::unprocessable('WITHDRAWAL_DISABLED', 'Wallet withdrawal is not available right now.');
        }
        $min = Settings::paise('wallet_min_withdrawal');
        if ($amount < $min) {
            throw ApiException::validation(['amount' => 'The minimum withdrawal is ' . Money::format($min) . '.']);
        }
        $enc = Crypto::encrypt((string) json_encode($details));
        return Database::transaction(static function () use ($user, $amount, $method, $enc, $idemKeyHash): array {
            $u = Database::fetch('SELECT wallet_balance, status FROM users WHERE id = ? FOR UPDATE', [(int) $user['id']]);
            if (Money::toPaise($u['wallet_balance']) < $amount) {
                throw ApiException::validation(['amount' => 'You can withdraw at most ' . Money::format(Money::toPaise($u['wallet_balance'])) . '.']);
            }
            $id = Database::insert(
                "INSERT INTO wallet_requests (user_id, idempotency_key, request_type, amount, payout_method, payout_details, status, created_at)
                 VALUES (?, ?, 'withdrawal', ?, ?, ?, 'pending', UTC_TIMESTAMP())",
                [(int) $user['id'], $idemKeyHash, Money::toDecimal($amount), $method, $enc]
            );
            self::post((int) $user['id'], 'debit', $amount, 'withdrawal_hold:' . $id, 'withdrawal_hold', 'Withdrawal request #' . $id . ' (on hold)', null, $id);
            Email::notifyAdmin('wallet_request', $id, 'admin_new_wallet_request', ['type' => 'withdrawal', 'amount' => Money::toDecimal($amount)], 'wallet_request', $id);
            return self::getRequest((int) $user['id'], $id);
        });
    }

    /** Customer cancels their own pending request. Locks: request -> user. */
    public static function cancelRequest(array $user, int $requestId): array
    {
        return Database::transaction(static function () use ($user, $requestId): array {
            $r = Database::fetch('SELECT * FROM wallet_requests WHERE id = ? AND user_id = ? FOR UPDATE', [$requestId, (int) $user['id']]);
            if (!$r) {
                throw ApiException::notFound('Request not found.');
            }
            Database::fetch('SELECT id FROM users WHERE id = ? FOR UPDATE', [(int) $user['id']]);
            if ($r['status'] !== 'pending') {
                throw ApiException::conflict('REQUEST_NOT_PENDING', 'Only pending requests can be cancelled.');
            }
            Database::execute("UPDATE wallet_requests SET status = 'cancelled', cancelled_at = UTC_TIMESTAMP(), payout_details = NULL WHERE id = ?", [$requestId]);
            if ($r['request_type'] === 'withdrawal') {
                self::post((int) $user['id'], 'credit', Money::toPaise($r['amount']), 'withdrawal_reversal:' . $requestId, 'withdrawal_reversal', 'Withdrawal request #' . $requestId . ' cancelled', null, $requestId);
            }
            return self::getRequest((int) $user['id'], $requestId);
        });
    }

    // ---- admin ------------------------------------------------------------------------------------

    private static function lockForAdmin(array $admin, int $requestId): array
    {
        $r = Database::fetch('SELECT * FROM wallet_requests WHERE id = ? FOR UPDATE', [$requestId]);
        if (!$r) {
            throw ApiException::notFound('Request not found.');
        }
        Database::fetch('SELECT id FROM users WHERE id = ? FOR UPDATE', [(int) $r['user_id']]);
        if ($r['status'] !== 'pending') {
            throw ApiException::conflict('REQUEST_ALREADY_PROCESSED', 'This request was already processed.');
        }
        if ((int) $r['user_id'] === (int) $admin['id']) {
            throw ApiException::forbidden('You cannot process your own wallet request.', 'SELF_APPROVAL');
        }
        return $r;
    }

    public static function approve(array $admin, int $requestId, ?string $utr, ?string $notes): void
    {
        Database::transaction(static function () use ($admin, $requestId, $utr, $notes): void {
            $r = self::lockForAdmin($admin, $requestId);
            $amount = Money::toPaise($r['amount']);
            if ($r['request_type'] === 'topup') {
                $receipt = DocumentNumber::allocate('payment_receipt');
                self::post((int) $r['user_id'], 'credit', $amount, 'wallet_topup:' . $requestId, 'wallet_topup', 'Wallet top-up #' . $requestId, null, $requestId, (int) $admin['id']);
                Database::execute(
                    "UPDATE wallet_requests SET status = 'approved', approved_at = UTC_TIMESTAMP(), processed_by_admin_id = ?, admin_notes = ?, receipt_number = ?, receipt_date = UTC_TIMESTAMP() WHERE id = ?",
                    [(int) $admin['id'], $notes, $receipt, $requestId]
                );
            } else {
                $utr = trim((string) $utr);
                if ($utr === '' || mb_strlen($utr) > 150) {
                    throw ApiException::validation(['payout_reference' => 'Enter the payout UTR / reference (max 150 characters).']);
                }
                Database::execute(
                    "UPDATE wallet_requests SET status = 'approved', approved_at = UTC_TIMESTAMP(), processed_by_admin_id = ?, admin_notes = ?, payout_reference = ? WHERE id = ?",
                    [(int) $admin['id'], $notes, $utr, $requestId]
                );
            }
            Audit::log($admin, 'wallet.request_approved', 'wallet_request', $requestId, ['status' => 'pending'], ['status' => 'approved', 'type' => $r['request_type'], 'amount' => $r['amount'], 'payout_reference' => $utr]);
            self::notifyCustomer($r, 'approved', $notes, $utr);
        });
    }

    public static function reject(array $admin, int $requestId, string $reason): void
    {
        $reason = Validator::cleanText($reason, true);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 1000) {
            throw ApiException::validation(['reason' => 'Enter a reason (5 to 1000 characters).']);
        }
        Database::transaction(static function () use ($admin, $requestId, $reason): void {
            $r = self::lockForAdmin($admin, $requestId);
            Database::execute(
                "UPDATE wallet_requests SET status = 'rejected', rejected_at = UTC_TIMESTAMP(), processed_by_admin_id = ?, admin_notes = ?, payout_details = NULL WHERE id = ?",
                [(int) $admin['id'], $reason, $requestId]
            );
            if ($r['request_type'] === 'withdrawal') {
                self::post((int) $r['user_id'], 'credit', Money::toPaise($r['amount']), 'withdrawal_reversal:' . $requestId, 'withdrawal_reversal', 'Withdrawal request #' . $requestId . ' rejected', null, $requestId, (int) $admin['id']);
            }
            Audit::log($admin, 'wallet.request_rejected', 'wallet_request', $requestId, ['status' => 'pending'], ['status' => 'rejected', 'reason' => $reason]);
            self::notifyCustomer($r, 'rejected', $reason, null);
        });
    }

    private static function notifyCustomer(array $r, string $status, ?string $reason, ?string $utr): void
    {
        $u = Database::fetch('SELECT name, email FROM users WHERE id = ?', [(int) $r['user_id']]);
        if ($u && $u['email']) {
            Email::queue('wallet_request.' . $status, $r['id'], $u['email'], $u['name'], 'wallet_request_processed', [
                'type' => $r['request_type'], 'status' => $status, 'amount' => $r['amount'], 'reason' => $reason, 'utr' => $utr,
            ], 'wallet_request', $r['id']);
        }
    }

    /** Admin views payout details (decrypt) - always audited. */
    public static function revealPayout(array $admin, int $requestId): ?array
    {
        $r = Database::fetch('SELECT id, user_id, payout_method, payout_details FROM wallet_requests WHERE id = ?', [$requestId]);
        if (!$r || $r['payout_details'] === null) {
            return null;
        }
        Audit::log($admin, 'wallet.payout_details_viewed', 'wallet_request', $requestId, null, ['payout_method' => $r['payout_method']]);
        $d = json_decode(Crypto::decrypt($r['payout_details']), true);
        return is_array($d) ? $d : null;
    }

    public static function manualAdjust(array $admin, int $userId, string $type, int $amount, string $reason): void
    {
        $reason = Validator::cleanText($reason, true);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 1000) {
            throw ApiException::validation(['reason' => 'Enter a reason (5 to 1000 characters).']);
        }
        if (!in_array($type, ['credit', 'debit'], true) || $amount <= 0) {
            throw ApiException::validation(['amount' => 'Enter a valid amount.']);
        }
        Database::transaction(static function () use ($admin, $userId, $type, $amount, $reason): void {
            $before = self::balance($userId);
            $op = 'manual_adjustment:' . $userId . ':' . bin2hex(random_bytes(12));
            $res = self::post($userId, $type, $amount, $op, 'manual_adjustment', 'Adjustment: ' . $reason, null, null, (int) $admin['id']);
            Audit::log($admin, 'wallet.manual_adjustment', 'user', $userId, ['wallet_balance' => Money::toDecimal($before)], ['wallet_balance' => Money::toDecimal($res['balance_after']), 'type' => $type, 'amount' => Money::toDecimal($amount), 'reason' => $reason]);
        });
    }

    /** Users whose wallet_balance != credits - debits. */
    public static function reconciliation(): array
    {
        return Database::fetchAll(
            "SELECT u.id, u.name, u.phone, u.wallet_balance,
                    COALESCE(SUM(CASE WHEN t.type = 'credit' THEN t.amount ELSE 0 END), 0) AS credits,
                    COALESCE(SUM(CASE WHEN t.type = 'debit' THEN t.amount ELSE 0 END), 0) AS debits
             FROM users u LEFT JOIN wallet_transactions t ON t.user_id = u.id
             GROUP BY u.id, u.name, u.phone, u.wallet_balance
             HAVING u.wallet_balance <> COALESCE(SUM(CASE WHEN t.type = 'credit' THEN t.amount ELSE 0 END), 0) - COALESCE(SUM(CASE WHEN t.type = 'debit' THEN t.amount ELSE 0 END), 0)
             ORDER BY u.id"
        );
    }

    // ---- read models ------------------------------------------------------------------------------

    public static function formatRequest(array $r, bool $forOwner = true): array
    {
        $out = [
            'id' => (int) $r['id'],
            'request_type' => $r['request_type'],
            'amount' => $r['amount'],
            'status' => $r['status'],
            'reference_note' => $r['reference_note'],
            'payout_method' => $r['payout_method'],
            'payout_reference' => $r['payout_reference'],
            'admin_notes' => $r['status'] === 'rejected' ? $r['admin_notes'] : null,
            'receipt_number' => $r['receipt_number'],
            'has_proof' => $r['payment_proof'] !== null,
            'created_at' => Time::iso($r['created_at']),
            'approved_at' => Time::iso($r['approved_at']),
            'rejected_at' => Time::iso($r['rejected_at']),
            'cancelled_at' => Time::iso($r['cancelled_at']),
            'can_cancel' => $r['status'] === 'pending',
        ];
        if ($forOwner && $r['request_type'] === 'topup' && $r['status'] === 'pending') {
            $out['payment_instructions'] = array_values(array_filter([
                Settings::bool('upi_enabled') ? Upi::instructions('upi', Money::toPaise($r['amount']), 'WR-' . $r['id']) : null,
                Settings::bool('bank_enabled') ? Upi::instructions('bank_transfer', Money::toPaise($r['amount']), 'WR-' . $r['id']) : null,
            ]));
        }
        return $out;
    }

    public static function getRequest(int $userId, int $id): array
    {
        $r = Database::fetch('SELECT * FROM wallet_requests WHERE id = ? AND user_id = ?', [$id, $userId]);
        if (!$r) {
            throw ApiException::notFound('Request not found.');
        }
        return self::formatRequest($r);
    }

    public static function listRequests(int $userId, int $page, int $size): array
    {
        $total = (int) Database::fetchValue('SELECT COUNT(*) FROM wallet_requests WHERE user_id = ?', [$userId]);
        $rows = Database::fetchAll('SELECT * FROM wallet_requests WHERE user_id = ? ORDER BY id DESC LIMIT ' . $size . ' OFFSET ' . (($page - 1) * $size), [$userId]);
        return [
            'items' => array_map([self::class, 'formatRequest'], $rows),
            'page' => $page, 'page_size' => $size, 'total' => $total, 'total_pages' => (int) ceil($total / max(1, $size)),
        ];
    }

    /** Instructions shown before a top-up (amount entered on the client). */
    public static function topupInstructions(int $amount): array
    {
        return array_values(array_filter([
            Settings::bool('upi_enabled') ? Upi::instructions('upi', $amount, 'Wallet top-up') : null,
            Settings::bool('bank_enabled') ? Upi::instructions('bank_transfer', $amount, 'Wallet top-up') : null,
        ]));
    }
}
