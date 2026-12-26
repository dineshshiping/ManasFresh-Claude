<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Unit;

use ManasFresh\Services\Upi;
use PHPUnit\Framework\TestCase;

final class UpiTest extends TestCase
{
    public function testLinkIsEncodedWithExactAmount(): void
    {
        $l = Upi::link('manas.fresh@okaxis', 'Manas & Co', 112000, 'MF260412K7Q2XD');
        self::assertSame('upi://pay?pa=manas.fresh%40okaxis&pn=Manas%20%26%20Co&am=1120.00&cu=INR&tn=MF260412K7Q2XD', $l);
        self::assertStringContainsString('am=0.50', Upi::link('a@b', 'x', 50, 'WR-1'));
    }
}
