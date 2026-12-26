<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Unit;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Phone;
use ManasFresh\Core\Validator;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testGstinChecksum(): void
    {
        self::assertTrue(Validator::isGstin('27AAPFU0939F1ZV'));
        self::assertTrue(Validator::isGstin('27AAPFU0939F1ZV', '27'));
        self::assertFalse(Validator::isGstin('27AAPFU0939F1ZV', '09'), 'state code must match');
        self::assertFalse(Validator::isGstin('27AAPFU0939F1ZA'), 'bad check digit');
        self::assertFalse(Validator::isGstin('27aapfu0939f1zv'));
        self::assertFalse(Validator::isGstin('99AAPFU0939F1Z'));
        self::assertSame('V', Validator::gstinCheckChar('27AAPFU0939F1Z'));
    }

    public function testPhoneNormalization(): void
    {
        foreach (['9876543210', '+91 98765 43210', '091-9876543210', '09876543210', '919876543210', '(98765) 43210'] as $in) {
            self::assertSame('+919876543210', Phone::normalize($in), $in);
        }
        foreach (['5876543210', '+1 9876543210', '98765', '98765432101', 'abc9876543210', ''] as $in) {
            self::assertNull(Phone::normalize($in), $in);
        }
        self::assertSame('+91 98•••••210', Phone::mask('+919876543210'));
    }

    public function testFormats(): void
    {
        self::assertTrue(Validator::isPincode('411001'));
        self::assertFalse(Validator::isPincode('011001'));
        self::assertFalse(Validator::isPincode('41100'));
        self::assertTrue(Validator::isIfsc('SBIN0001234'));
        self::assertFalse(Validator::isIfsc('SBIN1001234'));
        self::assertTrue(Validator::isBankAccount('123456789'));
        self::assertFalse(Validator::isBankAccount('12345678'));
        self::assertTrue(Validator::isUpiId('ravi.kumar@okaxis'));
        self::assertFalse(Validator::isUpiId('ravi@ok1'));
        self::assertTrue(Validator::isHsn('0409'));
        self::assertFalse(Validator::isHsn('04091'));
        self::assertSame('0.25', Validator::gstPercent('0.25'));
        self::assertSame('5.00', Validator::gstPercent('5'));
        self::assertNull(Validator::gstPercent('7'));
        self::assertTrue(Validator::isDummyOtp('123456'));
        self::assertFalse(Validator::isDummyOtp('12345'));
    }

    public function testUnknownAndForbiddenFields(): void
    {
        try {
            Validator::assertAllowedKeys(['product_id' => 1, 'price' => '1.00', 'foo' => 'x'], ['product_id']);
            self::fail('expected 422');
        } catch (ApiException $e) {
            self::assertSame(422, $e->status);
            self::assertArrayHasKey('price', $e->errors);
            self::assertArrayHasKey('foo', $e->errors);
        }
    }

    public function testTextCleaning(): void
    {
        self::assertSame('ab', Validator::cleanText("a\x00b\x07"));
        self::assertSame("a\nb", Validator::cleanText("a\r\nb", true));
        $v = new Validator(['notes' => str_repeat('x', 501)]);
        $v->text('notes', 500);
        self::assertTrue($v->hasErrors());
    }
}
