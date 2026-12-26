<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Integration;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Auth;
use ManasFresh\Core\Database;
use ManasFresh\Core\Session;
use ManasFresh\Services\Otp;
use ManasFresh\Services\User;

final class AuthTest extends IntegrationTestCase
{
    private static function coolDown(): void
    {
        Database::execute('UPDATE otp_attempts SET created_at = DATE_SUB(created_at, INTERVAL 2 MINUTE)');
    }

    private function loginViaOtp(string $phone): array
    {
        $r = Otp::request($phone, 'login', null);
        $row = Otp::verify($r['challenge_id'], $phone, '123456', 'login', null);
        return User::loginByPhone($row['phone']);
    }

    public function testOtpLoginCreatesUserAndCodeIsSingleUse(): void
    {
        $r = Otp::request('9811111111', 'login', null);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $r['challenge_id']);
        try {
            Otp::verify($r['challenge_id'], '9811111111', '000000', 'login', null);
            self::fail('wrong code');
        } catch (ApiException $e) {
            self::assertSame('INVALID_OTP', $e->errorCode);
        }
        self::assertSame(1, (int) Database::fetchValue('SELECT verify_attempts FROM otp_attempts WHERE challenge_id = ?', [$r['challenge_id']]), 'failed attempt is counted');
        $row = Otp::verify($r['challenge_id'], '+91 98111 11111', '123456', 'login', null);
        $u = User::loginByPhone($row['phone']);
        self::assertSame('+919811111111', $u['phone']);
        self::assertNotNull(Auth::customer());
        $this->expectException(ApiException::class);
        Otp::verify($r['challenge_id'], '9811111111', '123456', 'login', null);
    }

    public function testAdminAndBlockedPhonesGetIdenticalResponseButNoRowOrSms(): void
    {
        $admin = self::makeAdmin();
        $blocked = self::makeUser('+919822222222');
        Database::execute("UPDATE users SET status = 'blocked' WHERE id = ?", [(int) $blocked['id']]);
        self::setting('otp_mode', 'sms_webhook');
        self::setting('sms_webhook_url', 'http://127.0.0.1:9/unreachable');
        self::setting('sms_webhook_token', 'tok');
        try {
            foreach ([$admin['phone'], $blocked['phone']] as $p) {
                $r = Otp::request($p, 'login', null);
                self::assertSame(['challenge_id', 'resend_after_seconds', 'expires_in_seconds', 'message'], array_keys($r));
                self::assertSame(0, (int) Database::fetchValue('SELECT COUNT(*) FROM otp_attempts WHERE phone = ?', [$p]), 'no row, no SMS');
                try {
                    Otp::verify($r['challenge_id'], $p, '123456', 'login', null);
                    self::fail('must be INVALID_OTP');
                } catch (ApiException $e) {
                    self::assertSame('INVALID_OTP', $e->errorCode);
                }
            }
            // a normal number really tries the webhook (and fails here)
            try {
                Otp::request('9833333333', 'login', null);
                self::fail('webhook is unreachable');
            } catch (ApiException $e) {
                self::assertSame('SMS_FAILED', $e->errorCode);
            }
            self::assertSame('failed', Database::fetchValue('SELECT send_status FROM otp_attempts WHERE phone = ?', ['+919833333333']));
        } finally {
            self::setting('otp_mode', 'dummy');
        }
    }

    public function testFirebaseTokenRejectedInServerOtpMode(): void
    {
        try {
            \ManasFresh\Services\Firebase::verify('a.b.c');
            self::fail('expected OTP_MODE_MISMATCH');
        } catch (ApiException $e) {
            self::assertSame('OTP_MODE_MISMATCH', $e->errorCode);
        }
    }

    public function testSessionVersionLogsOutEverywhere(): void
    {
        $u = $this->loginViaOtp('9844444444');
        self::assertNotNull(Auth::customer());
        Database::execute('UPDATE users SET session_version = session_version + 1 WHERE id = ?', [(int) $u['id']]);
        Auth::forgetCustomer();
        self::assertNull(Auth::customer(), 'old session is invalid');
    }

    public function testReauthGrantIsSingleUseAndExpires(): void
    {
        $u = $this->loginViaOtp('9855555555');
        self::coolDown();
        $r = Otp::request($u['phone'], 'reauth', $u);
        $g = Otp::verify($r['challenge_id'], $u['phone'], '123456', 'reauth', (int) $u['id']);
        $grant = $g['challenge_id'];
        User::logoutAll(self::fresh($u), $grant);
        try {
            User::logoutAll(self::fresh($u), $grant);
            self::fail('grant is single use');
        } catch (ApiException $e) {
            self::assertSame('REAUTH_REQUIRED', $e->errorCode);
        }
        // a grant expires after 10 minutes
        self::coolDown();
        $r2 = Otp::request($u['phone'], 'reauth', self::fresh($u));
        $g2 = Otp::verify($r2['challenge_id'], $u['phone'], '123456', 'reauth', (int) $u['id'])['challenge_id'];
        \ManasFresh\Core\Time::freeze(new \DateTimeImmutable('+11 minutes'));
        try {
            User::logoutAll(self::fresh($u), $g2);
            self::fail('expired grant');
        } catch (ApiException $e) {
            self::assertSame('REAUTH_REQUIRED', $e->errorCode);
        }
        \ManasFresh\Core\Time::freeze(null);
        // login OTP cannot be used as reauth
        self::coolDown();
        $l = Otp::request($u['phone'], 'login', null);
        $this->expectException(ApiException::class);
        Otp::verify($l['challenge_id'], $u['phone'], '123456', 'reauth', (int) $u['id']);
    }

    public function testReauthRightAfterLoginIsNotBlockedByCooldown(): void
    {
        $u = $this->loginViaOtp('9855555566');
        $r = Otp::request($u['phone'], 'reauth', $u);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $r['challenge_id']);
        try {
            Otp::request($u['phone'], 'reauth', $u);
            self::fail('a second reauth OTP inside the cooldown must wait');
        } catch (ApiException $e) {
            self::assertSame(429, $e->status);
        }
    }

    public function testReauthPhoneMustBeCurrentNumber(): void
    {
        $u = self::makeUser('+919866666666');
        $this->expectException(ApiException::class);
        Otp::request('9866666667', 'reauth', $u);
    }

    public function testChangePhoneKeepsGrantOnPhoneInUse(): void
    {
        $other = self::makeUser('+919877777777');
        $u = $this->loginViaOtp('9877777778');
        self::coolDown();
        $r = Otp::request($u['phone'], 'reauth', $u);
        $grant = Otp::verify($r['challenge_id'], $u['phone'], '123456', 'reauth', (int) $u['id'])['challenge_id'];
        Database::execute('UPDATE otp_attempts SET created_at = DATE_SUB(created_at, INTERVAL 2 MINUTE)');
        $c = Otp::request($other['phone'], 'change_phone', $u);
        try {
            User::changePhone(self::fresh($u), $grant, $c['challenge_id'], $other['phone'], '123456', null);
            self::fail('expected PHONE_IN_USE');
        } catch (ApiException $e) {
            self::assertSame('PHONE_IN_USE', $e->errorCode);
        }
        self::assertNull(Database::fetchValue('SELECT consumed_at FROM otp_attempts WHERE challenge_id = ?', [$grant]), 'grant survives the rollback');
        self::coolDown();
        $c2 = Otp::request('9877777779', 'change_phone', self::fresh($u));
        $new = User::changePhone(self::fresh($u), $grant, $c2['challenge_id'], '9877777779', '123456', null);
        self::assertSame('+919877777779', $new['phone']);
        self::assertSame((int) $u['session_version'] + 1, (int) $new['session_version']);
        self::assertNotNull(Database::fetchValue('SELECT consumed_at FROM otp_attempts WHERE challenge_id = ?', [$grant]));
    }

    public function testSamePhoneIsRejected(): void
    {
        $u = self::makeUser('+919888888888');
        try {
            Otp::request($u['phone'], 'change_phone', $u);
            self::fail('expected SAME_PHONE');
        } catch (ApiException $e) {
            self::assertSame('SAME_PHONE', $e->errorCode);
        }
    }

    public function testAccountDeleteConditions(): void
    {
        $u = $this->loginViaOtp('9899999999');
        $grant = function () use ($u): string {
            Database::execute('UPDATE otp_attempts SET created_at = DATE_SUB(created_at, INTERVAL 2 MINUTE)');
            $r = Otp::request($u['phone'], 'reauth', self::fresh($u));
            return Otp::verify($r['challenge_id'], $u['phone'], '123456', 'reauth', (int) $u['id'])['challenge_id'];
        };
        Database::transaction(static fn() => \ManasFresh\Services\Wallet::post((int) $u['id'], 'credit', 100, 'gift:' . $u['id'], 'system', 'x'));
        try {
            User::deleteAccount(self::fresh($u), $grant());
            self::fail('wallet balance blocks deletion');
        } catch (ApiException $e) {
            self::assertSame(409, $e->status);
        }
        Database::transaction(static fn() => \ManasFresh\Services\Wallet::post((int) $u['id'], 'debit', 100, 'ungift:' . $u['id'], 'system', 'x'));
        self::address($u);
        User::deleteAccount(self::fresh($u), $grant());
        $d = self::fresh($u);
        self::assertSame('Deleted user', $d['name']);
        self::assertNull($d['phone']);
        self::assertNotNull($d['anonymized_at']);
        self::assertSame(0, (int) Database::fetchValue('SELECT COUNT(*) FROM addresses WHERE user_id = ?', [(int) $u['id']]));
        self::assertNull(Auth::customer());
    }

    public function testAdminLoginThrottle(): void
    {
        $admin = self::makeAdmin();
        Session::start(Session::ADMIN);
        for ($i = 0; $i < 5; $i++) {
            try {
                \ManasFresh\Services\AdminAuth::attempt($admin['email'], 'wrong-password-1');
            } catch (ApiException $e) {
                self::assertSame('INVALID_CREDENTIALS', $e->errorCode);
            }
        }
        try {
            \ManasFresh\Services\AdminAuth::attempt($admin['email'], 'AdminPassword123');
            self::fail('6th attempt is throttled even with the right password');
        } catch (ApiException $e) {
            self::assertSame(429, $e->status);
        }
        self::assertSame(0, (int) Database::fetchValue("SELECT COUNT(*) FROM admin_audit_logs WHERE resource_id = ?", [$admin['email']]), 'email is stored only as a fingerprint');
    }
}
