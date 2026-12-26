<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Unit;

use ManasFresh\Core\Money;
use ManasFresh\Services\Gst;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GstTest extends TestCase
{
    private static function item(int $pid, int $price, int $qty, string $rate, ?string $hsn = '0409'): array
    {
        return ['product_id' => $pid, 'unit_price' => $price, 'quantity' => $qty, 'gst_percent' => $rate, 'hsn' => $hsn];
    }

    /** Section 10 example, exact to the paisa. */
    public function testSpecExample(): void
    {
        $r = Gst::compute([self::item(1, 100000, 1, '5.00')], 12000, true, '27', '27', 'principal_rate');
        $i = $r['items'][0];
        self::assertSame([95238, 4762, 2381, 2381, 0], [$i['taxable'], $i['tax'], $i['cgst'], $i['sgst'], $i['igst']]);
        $s = $r['shipping'];
        self::assertSame([11429, 571, 285, 286], [$s['taxable'], $s['tax'], $s['cgst'], $s['sgst']]);
        $t = $r['totals'];
        self::assertSame(100000, $t['subtotal']);
        self::assertSame(12000, $t['shipping']);
        self::assertSame(106667, $t['taxable']);
        self::assertSame(5333, $t['tax']);
        self::assertSame(2666, $t['cgst']);
        self::assertSame(2667, $t['sgst']);
        self::assertSame(112000, $t['final']);
        self::assertTrue($r['intra_state']);
    }

    public static function rates(): array
    {
        return [['0'], ['0.25'], ['3'], ['5'], ['12'], ['18'], ['28'], ['40']];
    }

    #[DataProvider('rates')]
    public function testEveryRateReconciles(string $rate): void
    {
        foreach ([1, 99, 12345, 99999, 123457] as $gross) {
            $bp = Gst::rateBp($rate);
            $taxable = Gst::taxableFromGross($gross, $bp);
            // half-up of gross*100/(100+rate)
            $expected = Money::divHalfUp($gross * 10000, 10000 + $bp);
            self::assertSame($expected, $taxable, "rate {$rate} gross {$gross}");
            self::assertLessThanOrEqual($gross, $taxable);
        }
    }

    public function testOddPaisaAlternatesSgstThenCgst(): void
    {
        // three lines with odd tax: item1, item2, shipping
        $r = Gst::compute([self::item(2, 10500, 1, '5.00'), self::item(1, 10501, 1, '5.00')], 10503, true, '27', '27');
        $odd = [];
        foreach (array_merge($r['items'], [$r['shipping']]) as $l) {
            if ($l['tax'] % 2 === 1) {
                $odd[] = $l['sgst'] > $l['cgst'] ? 'S' : 'C';
            }
            self::assertSame($l['tax'], $l['cgst'] + $l['sgst']);
        }
        self::assertSame(1, $r['items'][0]['product_id'], 'items ordered by product id');
        self::assertSame(array_slice(['S', 'C', 'S', 'C'], 0, count($odd)), $odd);
        self::assertLessThanOrEqual(1, abs($r['totals']['cgst'] - $r['totals']['sgst']));
    }

    public function testInterStateIsIgst(): void
    {
        $r = Gst::compute([self::item(1, 100000, 1, '5.00')], 12000, true, '27', '07');
        self::assertFalse($r['intra_state']);
        self::assertSame(0, $r['totals']['cgst'] + $r['totals']['sgst']);
        self::assertSame(5333, $r['totals']['igst']);
    }

    public function testShippingModeNone(): void
    {
        $r = Gst::compute([self::item(1, 100000, 1, '18.00')], 6000, true, '27', '27', 'none');
        self::assertSame(0, $r['shipping']['tax']);
        self::assertSame(6000, $r['shipping']['taxable']);
    }

    public function testPrincipalItemRules(): void
    {
        // equal gross: higher rate wins; then smaller product id
        $r = Gst::compute([self::item(5, 5000, 2, '5.00', '1111'), self::item(3, 10000, 1, '12.00', '2222'), self::item(1, 10000, 1, '12.00', '3333')], 5000, true, '27', '27');
        self::assertSame('12.00', $r['shipping']['gst_percent']);
        self::assertSame('3333', $r['shipping']['hsn']);
    }

    public function testGstInactiveMeansNoTax(): void
    {
        $r = Gst::compute([self::item(1, 100000, 1, '5.00')], 12000, false, '27', '27');
        self::assertSame(0, $r['totals']['tax']);
        self::assertSame(112000, $r['totals']['taxable']);
        self::assertSame('0.00', $r['items'][0]['gst_percent']);
    }

    public function testReconcileDetectsMismatch(): void
    {
        $order = ['subtotal' => '1000.00', 'shipping_cost' => '120.00', 'shipping_taxable_amount' => '114.29', 'shipping_tax_amount' => '5.71',
            'shipping_cgst_amount' => '2.85', 'shipping_sgst_amount' => '2.86', 'shipping_igst_amount' => '0.00', 'taxable_amount' => '1066.67',
            'tax_amount' => '53.33', 'cgst_amount' => '26.66', 'sgst_amount' => '26.67', 'igst_amount' => '0.00', 'final_amount' => '1120.00'];
        $items = [['total' => '1000.00', 'taxable_amount' => '952.38', 'tax_amount' => '47.62', 'cgst_amount' => '23.81', 'sgst_amount' => '23.81', 'igst_amount' => '0.00']];
        self::assertSame([], Gst::reconcile($order, $items));
        $order['cgst_amount'] = '26.65';
        self::assertNotSame([], Gst::reconcile($order, $items));
    }
}
