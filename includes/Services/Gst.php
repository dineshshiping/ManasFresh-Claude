<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\Money;
use ManasFresh\Core\Settings;
use ManasFresh\Core\Validator;

/**
 * GST on GST-inclusive prices (section 10). Pure integer-paise arithmetic.
 *
 * taxable = floor((gross*10000*2 + (10000+rate_bp)) / (2*(10000+rate_bp)))   (half-up of gross*100/(100+gst%))
 * tax     = gross - taxable
 * Intra-state -> CGST + SGST, else IGST. Odd paisa alternates SGST, CGST, SGST ... over the odd lines
 * (items by product id, shipping last).
 */
final class Gst
{
    /** rate "5.00" -> 500 basis points */
    public static function rateBp(string|int $percent): int
    {
        return Money::toPaise(is_int($percent) ? (string) $percent : $percent);
    }

    public static function taxableFromGross(int $gross, int $rateBp): int
    {
        if ($rateBp <= 0 || $gross <= 0) {
            return $gross;
        }
        $den = 10000 + $rateBp;
        return intdiv($gross * 10000 * 2 + $den, 2 * $den);
    }

    /** Is GST charged for this seller snapshot? (gst_enabled and a valid seller GSTIN) */
    public static function sellerGstActive(bool $gstEnabled, ?string $sellerGstin, ?string $sellerStateCode): bool
    {
        return $gstEnabled && $sellerGstin !== null && $sellerGstin !== ''
            && Validator::isGstin($sellerGstin, $sellerStateCode !== '' ? $sellerStateCode : null);
    }

    /** Current settings -> seller snapshot used at placement. */
    public static function sellerSnapshot(): array
    {
        $stateCode = Settings::str('seller_state_code');
        $gstin = strtoupper(trim(Settings::str('seller_gstin')));
        $validGstin = $gstin !== '' && Validator::isGstin($gstin, $stateCode !== '' ? $stateCode : null);
        $active = Settings::bool('gst_enabled') && $validGstin;
        return [
            'seller_legal_name' => Settings::str('seller_legal_name') ?: Settings::str('site_name', 'ManasFresh'),
            // Stored only when GST is charged: the dispatch document type is decided from this snapshot.
            'seller_gstin' => $active ? $gstin : null,
            'seller_has_gstin' => $validGstin,
            'seller_state' => Settings::str('seller_state'),
            'seller_state_code' => $stateCode,
            'seller_address' => mb_substr(Settings::str('seller_address'), 0, 500),
            'gst_active' => $active,
        ];
    }

    /**
     * Pick the principal item for composite-supply shipping: highest gross, then higher rate, then
     * smaller product_id.
     *
     * @param list<array{product_id:int,gross:int,rate_bp:int,hsn:?string}> $items
     */
    public static function principalItem(array $items): ?array
    {
        $best = null;
        foreach ($items as $it) {
            if ($best === null
                || $it['gross'] > $best['gross']
                || ($it['gross'] === $best['gross'] && $it['rate_bp'] > $best['rate_bp'])
                || ($it['gross'] === $best['gross'] && $it['rate_bp'] === $best['rate_bp'] && $it['product_id'] < $best['product_id'])) {
                $best = $it;
            }
        }
        return $best;
    }

    /**
     * Compute item lines and shipping line.
     *
     * @param list<array{product_id:int,unit_price:int,quantity:int,gst_percent:string,hsn:?string}> $items paise
     * @param string $shippingMode 'principal_rate' | 'none'
     * @return array{items:list<array>,shipping:array,totals:array,intra_state:bool}
     */
    public static function compute(array $items, int $shippingGross, bool $gstActive, ?string $sellerStateCode, string $buyerStateCode, string $shippingMode = 'principal_rate'): array
    {
        usort($items, static fn($a, $b) => $a['product_id'] <=> $b['product_id']);
        $intra = $sellerStateCode !== null && $sellerStateCode !== '' && $sellerStateCode === $buyerStateCode;
        $oddToggle = 0; // 0 -> next odd paisa to SGST, 1 -> CGST

        $split = static function (int $tax) use ($intra, &$oddToggle): array {
            if (!$intra) {
                return [0, 0, $tax];
            }
            $half = intdiv($tax, 2);
            if ($tax % 2 === 0) {
                return [$half, $half, 0];
            }
            if ($oddToggle === 0) {
                $oddToggle = 1;
                return [$half, $half + 1, 0]; // extra paisa to SGST
            }
            $oddToggle = 0;
            return [$half + 1, $half, 0]; // extra paisa to CGST
        };

        $lines = [];
        $principalInput = [];
        foreach ($items as $it) {
            $gross = $it['unit_price'] * $it['quantity'];
            $rateBp = $gstActive ? self::rateBp($it['gst_percent']) : 0;
            $taxable = self::taxableFromGross($gross, $rateBp);
            $tax = $gross - $taxable;
            [$c, $s, $i] = $split($tax);
            $lines[] = [
                'product_id' => $it['product_id'],
                'quantity' => $it['quantity'],
                'unit_price' => $it['unit_price'],
                'gross' => $gross,
                // The rate actually applied (0 when the seller does not charge GST).
                'gst_percent' => Money::toDecimal($rateBp),
                'applied_rate_bp' => $rateBp,
                'hsn' => $it['hsn'] ?? null,
                'taxable' => $taxable,
                'tax' => $tax,
                'cgst' => $c,
                'sgst' => $s,
                'igst' => $i,
            ];
            $principalInput[] = ['product_id' => $it['product_id'], 'gross' => $gross, 'rate_bp' => self::rateBp($it['gst_percent']), 'hsn' => $it['hsn'] ?? null];
        }

        $principal = self::principalItem($principalInput);
        $shipRateBp = 0;
        $shipHsn = null;
        if ($gstActive && $shippingMode === 'principal_rate' && $principal !== null) {
            $shipRateBp = $principal['rate_bp'];
            $shipHsn = $principal['hsn'];
        }
        $shipTaxable = self::taxableFromGross($shippingGross, $shipRateBp);
        $shipTax = $shippingGross - $shipTaxable;
        [$sc, $ss, $si] = $split($shipTax);
        $shipping = [
            'gross' => $shippingGross,
            'rate_bp' => $shipRateBp,
            'gst_percent' => Money::toDecimal($shipRateBp),
            'hsn' => $shipHsn,
            'taxable' => $shipTaxable,
            'tax' => $shipTax,
            'cgst' => $sc,
            'sgst' => $ss,
            'igst' => $si,
        ];

        $t = ['subtotal' => 0, 'taxable' => 0, 'tax' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0];
        foreach ($lines as $l) {
            $t['subtotal'] += $l['gross'];
            $t['taxable'] += $l['taxable'];
            $t['tax'] += $l['tax'];
            $t['cgst'] += $l['cgst'];
            $t['sgst'] += $l['sgst'];
            $t['igst'] += $l['igst'];
        }
        $t['shipping'] = $shippingGross;
        $t['taxable'] += $shipTaxable;
        $t['tax'] += $shipTax;
        $t['cgst'] += $sc;
        $t['sgst'] += $ss;
        $t['igst'] += $si;
        $t['final'] = $t['subtotal'] + $shippingGross;

        return ['items' => $lines, 'shipping' => $shipping, 'totals' => $t, 'intra_state' => $intra];
    }

    /**
     * Reconcile an order row and its items (decimal strings from DB). Returns list of problems (empty = ok).
     */
    public static function reconcile(array $order, array $items): array
    {
        $p = static fn($v) => Money::toPaise((string) $v);
        $errors = [];
        $sum = ['subtotal' => 0, 'taxable' => 0, 'tax' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0];
        foreach ($items as $it) {
            $sum['subtotal'] += $p($it['total']);
            $sum['taxable'] += $p($it['taxable_amount']);
            $sum['tax'] += $p($it['tax_amount']);
            $sum['cgst'] += $p($it['cgst_amount']);
            $sum['sgst'] += $p($it['sgst_amount']);
            $sum['igst'] += $p($it['igst_amount']);
            if ($p($it['taxable_amount']) + $p($it['tax_amount']) !== $p($it['total'])) {
                $errors[] = 'item taxable + tax != total';
            }
            if ($p($it['cgst_amount']) + $p($it['sgst_amount']) + $p($it['igst_amount']) !== $p($it['tax_amount'])) {
                $errors[] = 'item tax split mismatch';
            }
        }
        $ship = $p($order['shipping_cost']);
        $shipTax = $p($order['shipping_tax_amount']);
        if ($p($order['shipping_taxable_amount']) + $shipTax !== $ship) {
            $errors[] = 'shipping taxable + tax != shipping';
        }
        if ($p($order['shipping_cgst_amount']) + $p($order['shipping_sgst_amount']) + $p($order['shipping_igst_amount']) !== $shipTax) {
            $errors[] = 'shipping tax split mismatch';
        }
        if ($sum['subtotal'] !== $p($order['subtotal'])) {
            $errors[] = 'subtotal mismatch';
        }
        if ($sum['taxable'] + $p($order['shipping_taxable_amount']) !== $p($order['taxable_amount'])) {
            $errors[] = 'taxable mismatch';
        }
        if ($sum['tax'] + $shipTax !== $p($order['tax_amount'])) {
            $errors[] = 'tax mismatch';
        }
        foreach (['cgst', 'sgst', 'igst'] as $k) {
            if ($sum[$k] + $p($order['shipping_' . $k . '_amount']) !== $p($order[$k . '_amount'])) {
                $errors[] = $k . ' mismatch';
            }
        }
        if ($p($order['cgst_amount']) + $p($order['sgst_amount']) + $p($order['igst_amount']) !== $p($order['tax_amount'])) {
            $errors[] = 'tax != cgst + sgst + igst';
        }
        if ($p($order['taxable_amount']) + $p($order['tax_amount']) !== $p($order['final_amount'])) {
            $errors[] = 'taxable + tax != final';
        }
        if ($p($order['subtotal']) + $ship !== $p($order['final_amount'])) {
            $errors[] = 'subtotal + shipping != final';
        }
        return $errors;
    }

    /**
     * HSN-wise summary for the Tax Invoice. Shipping joins the row of the principal item's HSN + rate.
     */
    public static function hsnSummary(array $order, array $items): array
    {
        $rows = [];
        foreach ($items as $it) {
            $key = ($it['product_hsn_code'] ?? '-') . '|' . $it['gst_percent'];
            $rows[$key] ??= ['hsn' => $it['product_hsn_code'] ?? '-', 'rate' => $it['gst_percent'], 'taxable' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0];
            $rows[$key]['taxable'] += Money::toPaise($it['taxable_amount']);
            $rows[$key]['cgst'] += Money::toPaise($it['cgst_amount']);
            $rows[$key]['sgst'] += Money::toPaise($it['sgst_amount']);
            $rows[$key]['igst'] += Money::toPaise($it['igst_amount']);
        }
        if (Money::toPaise($order['shipping_cost']) > 0) {
            $key = ($order['shipping_hsn_code'] ?? '-') . '|' . $order['shipping_gst_percent'];
            $rows[$key] ??= ['hsn' => $order['shipping_hsn_code'] ?? '-', 'rate' => $order['shipping_gst_percent'], 'taxable' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0];
            $rows[$key]['taxable'] += Money::toPaise($order['shipping_taxable_amount']);
            $rows[$key]['cgst'] += Money::toPaise($order['shipping_cgst_amount']);
            $rows[$key]['sgst'] += Money::toPaise($order['shipping_sgst_amount']);
            $rows[$key]['igst'] += Money::toPaise($order['shipping_igst_amount']);
        }
        return array_values($rows);
    }
}
