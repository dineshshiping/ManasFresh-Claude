<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Unit;

use ManasFresh\Services\PartialAdvance;
use PHPUnit\Framework\TestCase;

final class PartialAdvanceTest extends TestCase
{
    public function testPercentExample(): void
    {
        // final 1120.00, 20% -> advance 224, balance 896.00
        self::assertSame(['advance' => 22400, 'balance' => 89600], PartialAdvance::compute(112000, ['type' => 'percent', 'value' => '20', 'min_amount' => 10000]));
    }

    public function testCeilToRupeeAndPaiseBalance(): void
    {
        // 20% of 1000.55 = 200.11 -> 201; balance 799.55
        self::assertSame(['advance' => 20100, 'balance' => 79955], PartialAdvance::compute(100055, ['type' => 'percent', 'value' => '20', 'min_amount' => 0]));
    }

    public function testMinimumAdvance(): void
    {
        self::assertSame(['advance' => 10000, 'balance' => 50000], PartialAdvance::compute(60000, ['type' => 'percent', 'value' => '10', 'min_amount' => 10000]));
    }

    public function testFixedAdvanceNotBelowTotal(): void
    {
        // fixed 300 on final 280 -> not available
        self::assertNull(PartialAdvance::compute(28000, ['type' => 'fixed', 'value' => '300', 'min_amount' => 10000]));
        self::assertSame(['advance' => 30000, 'balance' => 70000], PartialAdvance::compute(100000, ['type' => 'fixed', 'value' => '300', 'min_amount' => 10000]));
    }

    public function testAdvanceEqualTotalIsUnavailable(): void
    {
        self::assertNull(PartialAdvance::compute(10000, ['type' => 'percent', 'value' => '20', 'min_amount' => 10000]));
    }
}
