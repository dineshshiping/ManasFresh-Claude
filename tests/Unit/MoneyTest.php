<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Unit;

use ManasFresh\Core\Money;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function testDecimalRoundTrip(): void
    {
        self::assertSame(112000, Money::toPaise('1120.00'));
        self::assertSame(112050, Money::toPaise('1120.5'));
        self::assertSame(5, Money::toPaise('0.05'));
        self::assertSame('1120.00', Money::toDecimal(112000));
        self::assertSame('0.05', Money::toDecimal(5));
        self::assertSame('-1.50', Money::toDecimal(-150));
    }

    public function testRejectsFloatsAndGarbage(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Money::toPaise('12.345');
    }

    public function testParseInput(): void
    {
        self::assertSame(49950, Money::parseInput('499.50'));
        self::assertSame(100000, Money::parseInput('₹1,000'));
        self::assertNull(Money::parseInput('abc'));
        self::assertNull(Money::parseInput('0'));
        self::assertSame(0, Money::parseInput('0', true));
        self::assertNull(Money::parseInput('-5'));
    }

    public function testIndianFormat(): void
    {
        self::assertSame('₹1,12,000.00', Money::format(11200000));
        self::assertSame('₹999.00', Money::format(99900));
        self::assertSame('₹1,00,00,000.00', Money::format(1000000000));
    }

    public function testHalfUpAndCeil(): void
    {
        self::assertSame(3, Money::divHalfUp(5, 2));   // 2.5 -> 3
        self::assertSame(2, Money::divHalfUp(9, 4));   // 2.25 -> 2
        self::assertSame(22400, Money::ceilToRupee(22301));
        self::assertSame(22400, Money::ceilToRupee(22400));
    }

    public function testInWords(): void
    {
        self::assertSame('Rupees One Thousand One Hundred Twenty Only', Money::inWords(112000));
        self::assertSame('Rupees Twelve Lakh Thirty Four Thousand Five Hundred Sixty Seven and Eighty Nine Paise Only', Money::inWords(123456789));
    }
}
