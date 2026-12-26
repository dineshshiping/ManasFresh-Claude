<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Unit;

use ManasFresh\Core\IndianStates;
use PHPUnit\Framework\TestCase;

final class IndianStatesTest extends TestCase
{
    public function testThirtySixWithGstCodes(): void
    {
        self::assertCount(36, IndianStates::STATES);
        self::assertSame('Maharashtra', IndianStates::name('27'));
        self::assertSame('Uttar Pradesh', IndianStates::name('09'));
        self::assertSame('Delhi', IndianStates::name('07'));
        self::assertSame('09', IndianStates::normaliseCode('9'));
        self::assertNull(IndianStates::normaliseCode('28'));
        self::assertCount(36, IndianStates::asList());
        foreach (array_keys(IndianStates::STATES) as $c) {
            self::assertMatchesRegularExpression('/^\d{2}$/', (string) $c);
        }
    }
}
