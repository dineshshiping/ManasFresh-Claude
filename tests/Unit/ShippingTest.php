<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Unit;

use ManasFresh\Core\ApiException;
use ManasFresh\Services\Shipping;
use PHPUnit\Framework\TestCase;

final class ShippingTest extends TestCase
{
    private static function slab(string $kg, string $pre, string $cod, string $preX = '25.00', string $codX = '35.00', string $fee = '30.00', string $min = '60.00', string $status = 'active'): array
    {
        return ['slab_kg' => $kg, 'prepaid_rate' => $pre, 'cod_rate' => $cod, 'prepaid_extra_per_kg' => $preX, 'cod_extra_per_kg' => $codX, 'cod_handling_fee' => $fee, 'minimum_shipping_charge' => $min, 'status' => $status];
    }

    private static function local(): array
    {
        return [self::slab('2.00', '60.00', '90.00'), self::slab('5.00', '120.00', '160.00'), self::slab('10.00', '220.00', '280.00'), self::slab('20.00', '400.00', '500.00')];
    }

    private static function line(string $kg, string $l, string $w, string $h, int $q = 1): array
    {
        return ['weight' => $kg, 'length' => $l, 'width' => $w, 'height' => $h, 'quantity' => $q];
    }

    /** Section 9 example: 1.2 kg, 30x20x15 -> volumetric 1.8 kg -> chargeable 2.0 kg; prepaid 60, COD 90+30. */
    public function testSpecExample(): void
    {
        $w = Shipping::weights([self::line('1.200', '30.00', '20.00', '15.00')], 5000, 'next_0_5kg');
        self::assertSame(1200, $w['actual_g']);
        self::assertSame(1800, $w['volumetric_g']);
        self::assertSame(2000, $w['chargeable_g']);
        self::assertSame(6000, Shipping::price(self::local(), 2000, 'prepaid')['amount']);
        $cod = Shipping::price(self::local(), 2000, 'cod');
        self::assertSame(12000, $cod['amount']);
        self::assertSame(3000, $cod['cod_fee']);
    }

    public function testRoundingModesInExactGrams(): void
    {
        $l = [self::line('1.500', '1.00', '1.00', '1.00')];
        self::assertSame(1500, Shipping::weights($l, 5000, 'next_0_5kg')['chargeable_g']);
        self::assertSame(2000, Shipping::weights($l, 5000, 'next_1kg')['chargeable_g']);
        self::assertSame(1500, Shipping::weights($l, 5000, 'next_0_1kg')['chargeable_g']);
        $l = [self::line('0.300', '1.00', '1.00', '1.00')];
        self::assertSame(500, Shipping::weights($l, 5000, 'next_0_5kg')['chargeable_g']);
        self::assertSame(300, Shipping::weights($l, 5000, 'next_0_1kg')['chargeable_g'], '0.3 kg stays 0.3 kg - no float drift');
        $l = [self::line('0.100', '1.00', '1.00', '1.00', 3)];
        self::assertSame(300, Shipping::weights($l, 5000, 'next_0_1kg')['chargeable_g']);
    }

    public function testSlabBoundaryHasNoExtraSlab(): void
    {
        $p = Shipping::price(self::local(), 5000, 'prepaid');
        self::assertSame('5.00', $p['slab_kg']);
        self::assertSame(12000, $p['amount']);
        $p = Shipping::price(self::local(), 5001, 'prepaid');
        self::assertSame('10.00', $p['slab_kg']);
    }

    public function testExtraKgAboveLargestSlab(): void
    {
        $p = Shipping::price(self::local(), 22300, 'prepaid'); // 2.3 kg over -> 3 extra kg
        self::assertSame(3, $p['extra_kg']);
        self::assertSame(40000 + 3 * 2500, $p['amount']);
        $c = Shipping::price(self::local(), 22300, 'cod');
        self::assertSame(50000 + 3 * 3500 + 3000, $c['amount']);
    }

    public function testMinimumCharge(): void
    {
        $p = Shipping::price([self::slab('1.00', '20.00', '25.00', min: '45.00')], 500, 'prepaid');
        self::assertTrue($p['minimum_applied']);
        self::assertSame(4500, $p['amount']);
    }

    public function testInactiveSlabsIgnoredAndNoSlabIsNotServiceable(): void
    {
        $p = Shipping::price([self::slab('2.00', '60.00', '90.00', status: 'inactive'), self::slab('5.00', '120.00', '160.00')], 1000, 'prepaid');
        self::assertSame('5.00', $p['slab_kg']);
        $this->expectException(ApiException::class);
        Shipping::price([self::slab('2.00', '60.00', '90.00', status: 'inactive')], 1000, 'prepaid');
    }

    public function testVolumetricDominates(): void
    {
        $w = Shipping::weights([self::line('0.200', '40.00', '30.00', '30.00', 2)], 5000, 'next_0_5kg');
        self::assertSame(7200 * 2, $w['volumetric_g']);
        self::assertSame(14500, $w['chargeable_g']);
    }

    public function testStricterPolicy(): void
    {
        self::assertSame('none', Shipping::stricter('none', 'full'));
        self::assertSame('advance_only', Shipping::stricter('full', 'advance_only'));
        self::assertSame('full', Shipping::stricter('full', 'full'));
    }

    public function testKgParsing(): void
    {
        self::assertSame(1200, Shipping::kgToGrams('1.2'));
        self::assertSame(2000, Shipping::kgToGrams('2.00'));
        self::assertSame(3000, Shipping::cmToHundredths('30.00'));
    }
}
