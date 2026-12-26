<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Auth;
use ManasFresh\Core\Database;
use ManasFresh\Core\Money;
use ManasFresh\Core\Phone;
use ManasFresh\Core\Time;
use ManasFresh\Core\Validator;

/** Customer accounts: login by phone, profile, phone change, logout-all, self-delete; admin actions. */
final class User
{
    public static function format(array $u): array
    {
        return [
            'id' => (int) $u['id'],
            'name' => $u['name'],
            'email' => $u['email'],
            'phone' => $u['phone'],
            'wallet_balance' => $u['wallet_balance'],
            'profile_complete' => $u['name'] !== null && $u['name'] !== '',
            'created_at' => Time::iso($u['created_at']),
        ];
    }

    /**
     * Find or create the customer for a verified phone. Admin, blocked, inactive and anonymised
     * accounts get the generic INVALID_OTP.
     */
    public static function loginByPhone(string $phone): array
    {
        $u = Database::transaction(static function () use ($phone): array {
            $u = Database::fetch('SELECT * FROM users WHERE phone = ? FOR UPDATE', [$phone]);
            if (!$u) {
                try {
                    $id = Database::insert("INSERT INTO users (phone, status, created_at) VALUES (?, 'active', UTC_TIMESTAMP())", [$phone]);
                } catch (\PDOException $e) {
                    if (!Database::isDuplicateKey($e)) {
                        throw $e;
                    }
                    $id = (int) Database::fetchValue('SELECT id FROM users WHERE phone = ?', [$phone]);
                }
                $u = Database::fetch('SELECT * FROM users WHERE id = ?', [$id]);
            }
            return $u;
        });
        if ((int) $u['is_admin'] === 1 || $u['status'] !== 'active' || $u['anonymized_at'] !== null) {
            throw ApiException::unprocessable('INVALID_OTP', 'The OTP is incorrect or has expired.', ['otp' => 'Incorrect or expired OTP.']);
        }
        Auth::loginCustomer($u);
        return Database::fetch('SELECT * FROM users WHERE id = ?', [(int) $u['id']]);
    }

    public static function updateProfile(array $user, array $d): array
    {
        Validator::assertAllowedKeys($d, ['name', 'email']);
        $v = new Validator($d);
        $vals = [];
        if (array_key_exists('name', $d)) {
            $vals['name'] = $v->text('name', 150, true, false, 2);
        }
        if (array_key_exists('email', $d)) {
            $vals['email'] = $v->email('email');
            if ($vals['email'] !== null && Database::fetchValue('SELECT id FROM users WHERE email = ? AND id <> ?', [$vals['email'], (int) $user['id']])) {
                $v->error('email', 'This email is used by another account.');
            }
        }
        $v->throwIfErrors();
        if ($vals) {
            Database::execute('UPDATE users SET ' . implode(', ', array_map(static fn($c) => "{$c} = ?", array_keys($vals))) . ' WHERE id = ?', [...array_values($vals), (int) $user['id']]);
        }
        return self::format(Database::fetch('SELECT * FROM users WHERE id = ?', [(int) $user['id']]));
    }

    /**
     * Phone change step 3. OTP mode: $challengeId + $newPhoneInput + $otp. Firebase mode: $firebaseToken.
     * Locks: user row, then both otp rows in ascending id order.
     */
    public static function changePhone(array $user, string $reauthId, ?string $challengeId, ?string $newPhoneInput, ?string $otp, ?string $firebaseToken): array
    {
        $uid = (int) $user['id'];
        if ($firebaseToken !== null) {
            $fb = Firebase::verify($firebaseToken, 300);
            $newPhone = $fb['phone'];
            if ($newPhone === $user['phone']) {
                throw ApiException::unprocessable('SAME_PHONE', 'This is already your mobile number.');
            }
            $changeRow = null;
        } else {
            $newPhone = Phone::normalize((string) $newPhoneInput);
            if ($newPhone === null) {
                throw ApiException::validation(['new_phone' => 'Enter a valid 10-digit Indian mobile number.']);
            }
            if ($newPhone === $user['phone']) {
                throw ApiException::unprocessable('SAME_PHONE', 'This is already your mobile number.');
            }
            // Counts the attempt even when the code is wrong.
            $changeRow = Otp::verify((string) $challengeId, $newPhone, (string) $otp, 'change_phone', $uid);
        }

        $updated = Database::transaction(static function () use ($uid, $reauthId, $changeRow, $newPhone): array {
            $u = Database::fetch('SELECT * FROM users WHERE id = ? FOR UPDATE', [$uid]);
            $grantRow = Database::fetch('SELECT id FROM otp_attempts WHERE challenge_id = ?', [$reauthId]);
            $ids = array_filter([$grantRow['id'] ?? null, $changeRow['id'] ?? null]);
            sort($ids);
            foreach ($ids as $id) {
                Database::fetch('SELECT id FROM otp_attempts WHERE id = ? FOR UPDATE', [(int) $id]);
            }
            $grant = Otp::lockReauthGrant($uid, $reauthId);
            if ($changeRow !== null) {
                $c = Database::fetch('SELECT * FROM otp_attempts WHERE id = ?', [(int) $changeRow['id']]);
                if (!$c || (int) $c['is_verified'] !== 1 || $c['consumed_at'] !== null || $c['expires_at'] < Time::nowDb()) {
                    throw ApiException::unprocessable('INVALID_OTP', 'The OTP is incorrect or has expired.');
                }
            }
            $other = Database::fetchValue('SELECT id FROM users WHERE phone = ? AND id <> ?', [$newPhone, $uid]);
            if ($other) {
                throw ApiException::conflict('PHONE_IN_USE', 'This mobile number is linked to another account.');
            }
            Database::execute('UPDATE users SET phone = ?, session_version = session_version + 1 WHERE id = ?', [$newPhone, $uid]);
            Otp::consume((int) $grant['id']);
            if ($changeRow !== null) {
                Otp::consume((int) $changeRow['id']);
            }
            return Database::fetch('SELECT * FROM users WHERE id = ?', [$uid]);
        });
        Auth::loginCustomer($updated);
        return $updated;
    }

    public static function logoutAll(array $user, string $reauthId): void
    {
        Database::transaction(static function () use ($user, $reauthId): void {
            Database::fetch('SELECT id FROM users WHERE id = ? FOR UPDATE', [(int) $user['id']]);
            Otp::consumeReauthGrant((int) $user['id'], $reauthId);
            Database::execute('UPDATE users SET session_version = session_version + 1 WHERE id = ?', [(int) $user['id']]);
        });
        Auth::logoutCustomer();
    }

    /** Why the account cannot be deleted/anonymised right now (null = ok). */
    public static function deletionBlocker(int $userId): ?string
    {
        $open = (int) Database::fetchValue("SELECT COUNT(*) FROM orders WHERE user_id = ? AND order_status IN ('pending','confirmed','processing','shipped')", [$userId]);
        if ($open > 0) {
            return 'You have ' . $open . ' open order(s). Wait until they are delivered or cancel them first.';
        }
        $bal = Money::toPaise((string) Database::fetchValue('SELECT wallet_balance FROM users WHERE id = ?', [$userId]));
        if ($bal > 0) {
            return 'Your wallet has ' . Money::format($bal) . '. Request a withdrawal first.';
        }
        $pendingWr = (int) Database::fetchValue("SELECT COUNT(*) FROM wallet_requests WHERE user_id = ? AND status = 'pending'", [$userId]);
        if ($pendingWr > 0) {
            return 'You have a pending wallet request. Wait for it to be processed or cancel it.';
        }
        return null;
    }

    private static function anonymize(int $userId): void
    {
        Database::execute(
            "UPDATE users SET name = 'Deleted user', email = NULL, phone = NULL, last_login_ip = NULL, anonymized_at = UTC_TIMESTAMP(), status = 'inactive', session_version = session_version + 1 WHERE id = ?",
            [$userId]
        );
        Database::execute('DELETE FROM addresses WHERE user_id = ?', [$userId]);
        Database::execute('DELETE FROM cart WHERE user_id = ?', [$userId]);
    }

    public static function deleteAccount(array $user, string $reauthId): void
    {
        Database::transaction(static function () use ($user, $reauthId): void {
            Database::fetch('SELECT id FROM users WHERE id = ? FOR UPDATE', [(int) $user['id']]);
            $why = self::deletionBlocker((int) $user['id']);
            if ($why !== null) {
                throw ApiException::conflict('ACCOUNT_HAS_OPEN_ITEMS', $why);
            }
            Otp::consumeReauthGrant((int) $user['id'], $reauthId);
            self::anonymize((int) $user['id']);
        });
        Auth::logoutCustomer();
    }

    // ---- admin ------------------------------------------------------------------------------------

    public static function adminSetStatus(array $admin, int $userId, string $status): void
    {
        if (!in_array($status, ['active', 'inactive', 'blocked'], true)) {
            throw ApiException::validation(['status' => 'Invalid status.']);
        }
        Database::transaction(static function () use ($admin, $userId, $status): void {
            $u = Database::fetch('SELECT * FROM users WHERE id = ? FOR UPDATE', [$userId]);
            if (!$u || (int) $u['is_admin'] === 1 || $u['anonymized_at'] !== null) {
                throw ApiException::notFound('Customer not found.');
            }
            Database::execute('UPDATE users SET status = ?, session_version = session_version + 1 WHERE id = ?', [$status, $userId]);
            Audit::log($admin, 'user.status_changed', 'user', $userId, ['status' => $u['status']], ['status' => $status]);
        });
    }

    public static function adminChangePhone(array $admin, int $userId, string $phoneInput, string $reason): void
    {
        $phone = Phone::normalize($phoneInput);
        $reason = Validator::cleanText($reason, true);
        if ($phone === null) {
            throw ApiException::validation(['phone' => 'Enter a valid 10-digit Indian mobile number.']);
        }
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 1000) {
            throw ApiException::validation(['reason' => 'Enter a reason (5 to 1000 characters).']);
        }
        Database::transaction(static function () use ($admin, $userId, $phone, $reason): void {
            $u = Database::fetch('SELECT * FROM users WHERE id = ? FOR UPDATE', [$userId]);
            if (!$u || (int) $u['is_admin'] === 1 || $u['anonymized_at'] !== null) {
                throw ApiException::notFound('Customer not found.');
            }
            if ($u['phone'] === $phone) {
                throw ApiException::unprocessable('SAME_PHONE', 'This is already the customer\'s number.');
            }
            if (Database::fetchValue('SELECT id FROM users WHERE phone = ? AND id <> ?', [$phone, $userId])) {
                throw ApiException::conflict('PHONE_IN_USE', 'This mobile number is linked to another account.');
            }
            Database::execute('UPDATE users SET phone = ?, session_version = session_version + 1 WHERE id = ?', [$phone, $userId]);
            Audit::log($admin, 'user.phone_changed', 'user', $userId, ['phone' => Phone::mask($u['phone'])], ['phone' => Phone::mask($phone), 'reason' => $reason]);
        });
    }

    public static function adminAnonymize(array $admin, int $userId): void
    {
        Database::transaction(static function () use ($admin, $userId): void {
            $u = Database::fetch('SELECT * FROM users WHERE id = ? FOR UPDATE', [$userId]);
            if (!$u || (int) $u['is_admin'] === 1 || $u['anonymized_at'] !== null) {
                throw ApiException::notFound('Customer not found.');
            }
            $why = self::deletionBlocker($userId);
            if ($why !== null) {
                throw ApiException::conflict('ACCOUNT_HAS_OPEN_ITEMS', str_replace(['You have', 'Your wallet has', 'Request a withdrawal first.'], ['Customer has', 'Wallet has', 'Settle the wallet first.'], $why));
            }
            self::anonymize($userId);
            Audit::log($admin, 'user.anonymized', 'user', $userId, ['name' => $u['name'], 'phone' => Phone::mask($u['phone'])], ['anonymized' => true]);
        });
    }
}
