<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Integration;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Database;
use ManasFresh\Services\Cart;
use ManasFresh\Services\Order;
use ManasFresh\Services\Shipping;
use PHPUnit\Framework\Attributes\DataProvider;

/** Unmapped pincode rules, advance_only pincodes, COD limits, NO_PAYMENT_METHOD (sections 9.4, 11.4). */
final class AvailabilityTest extends IntegrationTestCase
{
    private function quote(string $pin, array $sel = [], string $price = '1000.00'): array
    {
        $u = self::makeUser(null, 0);
        Cart::add((int) $u['id'], self::makeProduct($price), 1);
        return Order::formatQuote(Order::buildQuote($u, ['pincode' => $pin, 'state_code' => '27'], $sel));
    }

    private static function avail(array $q): array
    {
        $out = [];
        foreach ($q['payment_options']['full'] as $f) {
            $out[$f['method']] = $f['available'];
        }
        foreach ($q['payment_options']['partial_advance']['modes'] as $m) {
            $out['pa_' . $m['balance_mode']] = $m['available'];
        }
        return $out;
    }

    public static function unmappedMatrix(): array
    {
        return [
            // prepaid, cod policy, expect upi, expect full cod, expect pa_cod, expect pa_online
            ['1', 'none', true, false, false, true],
            ['1', 'full', true, true, true, true],
            ['1', 'advance_only', true, false, true, true],
            ['0', 'full', false, true, true, false],
            ['0', 'advance_only', false, false, true, false],
        ];
    }

    #[DataProvider('unmappedMatrix')]
    public function testUnmappedPincodeCombinations(string $prepaid, string $cod, bool $upi, bool $fullCod, bool $paCod, bool $paOnline): void
    {
        self::setting('unmapped_pincode_prepaid', $prepaid);
        self::setting('unmapped_pincode_cod_policy', $cod);
        $q = $this->quote('560001');
        $a = self::avail($q);
        self::assertSame([$upi, $fullCod, $paCod, $paOnline], [$a['upi'], $a['cod'], $a['pa_cod'], $a['pa_online']]);
        self::assertSame('Fallback Zone', $q['shipping']['zone_name']);
        self::setting('unmapped_pincode_prepaid', '1');
        self::setting('unmapped_pincode_cod_policy', 'none');
    }

    public function testBothOffIsNotServiceable(): void
    {
        self::setting('unmapped_pincode_prepaid', '0');
        self::setting('unmapped_pincode_cod_policy', 'none');
        try {
            $this->quote('560002');
            self::fail('expected NOT_SERVICEABLE');
        } catch (ApiException $e) {
            self::assertSame('NOT_SERVICEABLE', $e->errorCode);
        } finally {
            self::setting('unmapped_pincode_prepaid', '1');
        }
    }

    public function testListedNoCodPincodeStaysNoCodWhenZoneRemoved(): void
    {
        self::setting('unmapped_pincode_cod_policy', 'full');
        Database::execute("UPDATE pincodes SET zone_id = NULL WHERE pincode = '411002'");
        $r = Shipping::resolve('411002');
        self::assertSame('none', $r['cod_policy']);
        self::assertFalse(self::avail($this->quote('411002'))['cod']);
        self::setting('unmapped_pincode_cod_policy', 'none');
    }

    public function testAdvanceOnlyPincodeAndMinimumOrder(): void
    {
        $a = self::avail($this->quote('400001'));
        self::assertFalse($a['cod'], 'full COD hidden on advance_only pincode');
        self::assertTrue($a['pa_cod']);
        // order below min order value: advance+COD unavailable, prepaid still fine
        self::setting('upi_enabled', '0');
        self::setting('bank_enabled', '0');
        self::setting('wallet_enabled', '1');
        try {
            $this->quote('400001', [], '300.00');
            self::fail('expected NO_PAYMENT_METHOD');
        } catch (ApiException $e) {
            self::assertSame('NO_PAYMENT_METHOD', $e->errorCode);
            self::assertStringContainsString('₹500.00', $e->getMessage());
        } finally {
            self::setting('upi_enabled', '1');
            self::setting('bank_enabled', '1');
        }
    }

    public function testCodMaxOrderAmount(): void
    {
        self::setting('cod_max_order_amount', '1000');
        $a = self::avail($this->quote('411001'));
        self::assertFalse($a['cod'], '1120 > 1000');
        self::assertTrue($a['pa_cod'], 'balance 896 <= 1000');
        self::setting('cod_max_order_amount', '0');
    }

    public function testModeSwitchChangesShippingRateType(): void
    {
        $q = $this->quote('411001', ['payment_plan' => 'partial_advance', 'balance_mode' => 'cod']);
        self::assertSame(['cod', '120.00', '1120.00'], [$q['rate_type'], $q['shipping_cost'], $q['final_amount']]);
        $q = $this->quote('411001', ['payment_plan' => 'partial_advance', 'balance_mode' => 'online']);
        self::assertSame(['prepaid', '60.00', '1060.00'], [$q['rate_type'], $q['shipping_cost'], $q['final_amount']]);
    }

    public function testRequiredForCodHidesFullCod(): void
    {
        self::setting('partial_advance_required_for_cod', '1');
        $a = self::avail($this->quote('411001'));
        self::assertFalse($a['cod']);
        self::assertTrue($a['pa_cod']);
        self::setting('partial_advance_required_for_cod', '0');
    }

    public function testInactivePincodeNotServiceable(): void
    {
        Database::execute("INSERT INTO pincodes (pincode, zone_id, cod_policy, status) VALUES ('411099', 1, 'full', 'inactive')");
        $this->expectException(ApiException::class);
        $this->quote('411099');
    }
}
