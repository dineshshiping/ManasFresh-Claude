<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Http;

final class ApiContractTest extends HttpTestCase
{
    public function testEnvelopeOnSuccessAndFailure(): void
    {
        $r = $this->api('GET', 'init/settings.php');
        self::assertSame(200, $r['status']);
        self::assertSame(['success', 'message', 'data', 'error_code'], array_keys($r['json']));
        self::assertTrue($r['json']['success']);
        self::assertStringStartsWith('application/json', $r['headers']['content-type']);
        $r = $this->api('GET', 'catalog/product.php', null);
        self::assertSame(404, $r['status']);
        self::assertFalse($r['json']['success']);
        self::assertNull($r['json']['data']);
        self::assertSame('PRODUCT_NOT_FOUND', $r['json']['error_code']);
    }

    public function testStatusCodes(): void
    {
        self::assertSame(405, $this->api('PUT', 'init/settings.php')['status']);
        $this->session();
        self::assertSame(403, $this->api('POST', 'auth/request-otp.php', ['phone' => '9876543210'], ['X-CSRF-Token' => 'nope'])['status'], 'CSRF');
        self::assertSame(400, $this->api('POST', 'auth/request-otp.php', '{bad json')['status']);
        self::assertSame(415, $this->api('POST', 'auth/request-otp.php', 'phone=1', ['Content-Type' => 'text/plain'])['status']);
        $r = $this->api('GET', 'catalog/products.php?nope=1');
        self::assertSame(422, $r['status']);
        self::assertArrayHasKey('nope', $r['json']['errors']);
        $r = $this->api('POST', 'auth/request-otp.php', ['phone' => '9876543210', 'purpose' => 'login', 'is_admin' => 1]);
        self::assertSame(422, $r['status']);
        self::assertArrayHasKey('is_admin', $r['json']['errors']);
        self::assertSame(401, $this->api('GET', 'cart/index.php')['status']);
        self::assertSame(401, $this->api('GET', 'user/orders.php')['status']);
    }

    public function testServerComputedFieldsAreRejected(): void
    {
        $this->login();
        $r = $this->api('POST', 'checkout/quote.php', ['pincode' => '411001', 'state_code' => '27', 'shipping_cost' => '0']);
        self::assertSame(422, $r['status']);
        self::assertArrayHasKey('shipping_cost', $r['json']['errors']);
        $r = $this->api('POST', 'checkout/place-order.php', ['address_id' => 1, 'payment_plan' => 'full', 'payment_method' => 'upi', 'total' => '1.00'], ['Idempotency-Key' => 'abcdefgh123']);
        self::assertSame(422, $r['status']);
    }

    public function testPublicSettingsContainNoSecrets(): void
    {
        $r = $this->api('GET', 'init/settings.php');
        $d = $r['json']['data'];
        foreach (['app_secret_key', 'dummy_otp', 'sms_webhook_token', 'smtp_password', 'bank_account_number', 'upi_id', 'unmapped_pincode_prepaid', 'unmapped_pincode_cod_policy'] as $k) {
            self::assertArrayNotHasKey($k, $d);
        }
        self::assertCount(36, $d['states']);
        self::assertStringNotContainsString('secret', strtolower(json_encode(array_keys($d))));
    }

    public function testOtpResponseIsSameForEveryPhone(): void
    {
        $this->session();
        $admin = getenv('MF_HTTP_ADMIN_PHONE') ?: '+919800000001';
        $a = $this->api('POST', 'auth/request-otp.php', ['phone' => $admin, 'purpose' => 'login']);
        $b = $this->api('POST', 'auth/request-otp.php', ['phone' => '+9195' . random_int(10000000, 99999999), 'purpose' => 'login']);
        self::assertSame($a['status'], $b['status']);
        self::assertSame(array_keys($a['json']['data']), array_keys($b['json']['data']));
    }

    public function testMaintenanceMode(): void
    {
        self::setting('maintenance_mode', '1');
        try {
            $r = $this->api('GET', 'catalog/products.php');
            self::assertSame(503, $r['status']);
            self::assertSame('MAINTENANCE_MODE', $r['json']['error_code']);
            self::assertSame(200, $this->api('GET', 'init/settings.php')['status']);
            self::assertSame(200, $this->api('GET', 'auth/session.php')['status']);
            self::assertSame(200, $this->api('GET', 'init/page.php?slug=privacy')['status']);
            self::assertSame(503, $this->http('GET', '')['status']);
            self::assertSame(200, $this->http('GET', 'page.php?slug=account-deletion')['status']);
            self::assertSame(200, $this->http('GET', 'robots.txt')['status']);
            self::assertContains($this->http('GET', 'admin/login.php')['status'], [200]);
        } finally {
            self::setting('maintenance_mode', '0');
        }
    }

    public function testSecurityHeaders(): void
    {
        $r = $this->http('GET', '');
        self::assertStringContainsString("default-src 'self'", $r['headers']['content-security-policy'] ?? '');
        self::assertSame('DENY', $r['headers']['x-frame-options'] ?? '');
        self::assertSame('nosniff', $r['headers']['x-content-type-options'] ?? '');
        self::assertSame('strict-origin-when-cross-origin', $r['headers']['referrer-policy'] ?? '');
        $this->session();
        $cookie = (string) file_get_contents($this->jar);
        self::assertStringContainsString('MFSESS', $cookie);
        self::assertStringContainsString('#HttpOnly_', $cookie);
    }
}
