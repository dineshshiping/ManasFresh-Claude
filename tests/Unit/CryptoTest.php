<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Unit;

use ManasFresh\Core\Crypto;
use PHPUnit\Framework\TestCase;

final class CryptoTest extends TestCase
{
    public function testPayoutDetailsRoundTrip(): void
    {
        $plain = json_encode(['bank_account_number' => '123456789012', 'bank_ifsc' => 'SBIN0001234']);
        $a = Crypto::encrypt($plain);
        $b = Crypto::encrypt($plain);
        self::assertStringStartsWith('enc1:', $a);
        self::assertNotSame($a, $b, 'random nonce per record');
        self::assertStringNotContainsString('123456789012', $a);
        self::assertSame($plain, Crypto::decrypt($a));
        $raw = base64_decode(substr($a, 5));
        self::assertSame(12 + strlen($plain) + 16, strlen($raw), 'nonce || ciphertext || tag');
    }

    public function testTamperingAndWrongKeyFail(): void
    {
        $c = Crypto::encrypt('secret');
        $raw = base64_decode(substr($c, 5));
        $raw[14] = chr(ord($raw[14]) ^ 1);
        try {
            Crypto::decrypt('enc1:' . base64_encode($raw));
            self::fail('tampered data must not decrypt');
        } catch (\RuntimeException) {
            self::assertTrue(true);
        }
        Crypto::setSecret('another-secret-another-secret-0123456789');
        try {
            $this->expectException(\RuntimeException::class);
            Crypto::decrypt($c);
        } finally {
            Crypto::setSecret('unit-test-secret-unit-test-secret-0123456789');
        }
    }

    public function testNewSecretIsBase64Url32Bytes(): void
    {
        $s = Crypto::newSecret();
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $s);
    }
}
