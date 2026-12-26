<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Unit;

use ManasFresh\Core\Settings;
use ManasFresh\Core\SecurityHeaders;
use PHPUnit\Framework\TestCase;

final class SettingsAllowlistTest extends TestCase
{
    public function testSecretsAreNeverPublic(): void
    {
        foreach (['app_secret_key', 'dummy_otp', 'sms_webhook_token', 'smtp_password', 'bank_account_number', 'upi_id', 'unmapped_pincode_prepaid', 'unmapped_pincode_cod_policy', 'app_env', 'admin_notification_email'] as $k) {
            self::assertFalse(Settings::isPublicKey($k), $k);
        }
        foreach (['site_name', 'currency_symbol', 'cod_enabled', 'partial_advance_policy_text', 'firebase_web_api_key', 'seller_gstin', 'otp_mode'] as $k) {
            self::assertTrue(Settings::isPublicKey($k), $k);
        }
    }

    public function testCsp(): void
    {
        $c = SecurityHeaders::csp(false);
        self::assertStringContainsString("default-src 'self'", $c);
        self::assertStringNotContainsString('gstatic', $c);
        $f = SecurityHeaders::csp(true, 'shop.firebaseapp.com');
        self::assertStringContainsString('https://www.gstatic.com', $f);
        self::assertStringContainsString('https://identitytoolkit.googleapis.com', $f);
        self::assertStringContainsString('frame-src https://www.google.com https://shop.firebaseapp.com', $f);
    }
}
