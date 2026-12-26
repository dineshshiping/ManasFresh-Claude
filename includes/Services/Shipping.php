<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Database;
use ManasFresh\Core\Money;
use ManasFresh\Core\Settings;
use ManasFresh\Core\Validator;

/**
 * Shipping (section 9). All weights are integer grams; all money is integer paise.
 */
final class Shipping
{
    public const ROUNDING = ['next_0_5kg' => 500, 'next_1kg' => 1000, 'next_0_1kg' => 100];
    public const COD_POLICIES = ['none', 'full', 'advance_only'];
    private const POLICY_RANK = ['none' => 0, 'advance_only' => 1, 'full' => 2];

    /** "1.200" (kg, DECIMAL) -> 1200 g, without floats. */
    public static function kgToGrams(string|int $kg): int
    {
        $kg = trim((string) $kg);
        if (!preg_match('/^(\d{1,9})(?:\.(\d{1,3}))?$/', $kg, $m)) {
            throw new \InvalidArgumentException('Invalid weight: ' . $kg);
        }
        return (int) $m[1] * 1000 + (int) str_pad($m[2] ?? '0', 3, '0');
    }

    /** "30.00" (cm) -> 3000 (hundredths of a cm). */
    public static function cmToHundredths(string|int $cm): int
    {
        $cm = trim((string) $cm);
        if (!preg_match('/^(\d{1,9})(?:\.(\d{1,2}))?$/', $cm, $m)) {
            throw new \InvalidArgumentException('Invalid dimension: ' . $cm);
        }
        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    public static function gramsToKgDecimal(int $g): string
    {
        return intdiv($g, 1000) . '.' . str_pad((string) ($g % 1000), 3, '0', STR_PAD_LEFT);
    }

    /** Stricter of two COD policies: none < advance_only < full. */
    public static function stricter(string $a, string $b): string
    {
        return (self::POLICY_RANK[$a] ?? 0) <= (self::POLICY_RANK[$b] ?? 0) ? $a : $b;
    }

    /**
     * @param list<array{weight:string,length:string,width:string,height:string,quantity:int}> $lines
     * @return array{actual_g:int,volumetric_g:int,chargeable_raw_g:int,chargeable_g:int}
     */
    public static function weights(array $lines, int $divisor, string $rounding): array
    {
        if ($divisor <= 0) {
            $divisor = 5000;
        }
        $step = self::ROUNDING[$rounding] ?? 500;
        $actual = 0;
        $vol = 0;
        foreach ($lines as $l) {
            $q = (int) $l['quantity'];
            $actual += self::kgToGrams($l['weight']) * $q;
            $L = self::cmToHundredths($l['length']);
            $W = self::cmToHundredths($l['width']);
            $H = self::cmToHundredths($l['height']);
            $vol += Money::ceilDiv($L * $W * $H * 1000, $divisor * 1000000) * $q;
        }
        $raw = max($actual, $vol);
        $chargeable = Money::ceilDiv($raw, $step) * $step;
        return ['actual_g' => $actual, 'volumetric_g' => $vol, 'chargeable_raw_g' => $raw, 'chargeable_g' => $chargeable];
    }

    /**
     * Price a chargeable weight against a zone's active slabs.
     *
     * @param list<array> $slabs shipping_rates rows (any order)
     * @return array{amount:int,slab_kg:string,base_rate:int,extra_kg:int,extra_charge:int,cod_fee:int,minimum:int,minimum_applied:bool,rate_type:string}
     */
    public static function price(array $slabs, int $chargeableG, string $rateType): array
    {
        $active = array_values(array_filter($slabs, static fn($r) => ($r['status'] ?? 'active') === 'active'));
        if ($active === []) {
            throw ApiException::unprocessable('NOT_SERVICEABLE', 'Delivery is not available to this pincode right now.');
        }
        usort($active, static fn($a, $b) => self::kgToGrams($a['slab_kg']) <=> self::kgToGrams($b['slab_kg']));
        $cod = $rateType === 'cod';
        $chosen = null;
        foreach ($active as $r) {
            if (self::kgToGrams($r['slab_kg']) >= $chargeableG) {
                $chosen = $r;
                break;
            }
        }
        $extraKg = 0;
        $extraCharge = 0;
        if ($chosen === null) {
            $chosen = $active[count($active) - 1];
            $extraKg = Money::ceilDiv($chargeableG - self::kgToGrams($chosen['slab_kg']), 1000);
            $extraCharge = $extraKg * Money::toPaise($cod ? $chosen['cod_extra_per_kg'] : $chosen['prepaid_extra_per_kg']);
        }
        $base = Money::toPaise($cod ? $chosen['cod_rate'] : $chosen['prepaid_rate']);
        $fee = $cod ? Money::toPaise($chosen['cod_handling_fee']) : 0;
        $amount = $base + $extraCharge + $fee;
        $min = Money::toPaise($chosen['minimum_shipping_charge']);
        $minApplied = $amount < $min;
        return [
            'amount' => max($amount, $min),
            'slab_kg' => (string) $chosen['slab_kg'],
            'base_rate' => $base,
            'extra_kg' => $extraKg,
            'extra_charge' => $extraCharge,
            'cod_fee' => $fee,
            'minimum' => $min,
            'minimum_applied' => $minApplied,
            'rate_type' => $cod ? 'cod' : 'prepaid',
        ];
    }

    /**
     * Resolve a pincode to a zone and the effective payment rules (section 9.4).
     */
    public static function resolve(string $pincode): array
    {
        $out = [
            'pincode' => $pincode, 'serviceable' => false, 'reason' => null, 'zone' => null,
            'in_list' => false, 'mapped' => false, 'pincode_row' => null,
            'cod_policy' => 'none', 'prepaid' => false, 'estimated_delivery_days' => null,
        ];
        if (!Validator::isPincode($pincode)) {
            $out['reason'] = 'Enter a valid 6-digit pincode.';
            return $out;
        }
        $row = Database::fetch('SELECT * FROM pincodes WHERE pincode = ?', [$pincode]);
        $unmappedPrepaid = Settings::bool('unmapped_pincode_prepaid', true);
        $unmappedCod = Settings::str('unmapped_pincode_cod_policy', 'none');
        if (!in_array($unmappedCod, self::COD_POLICIES, true)) {
            $unmappedCod = 'none';
        }
        $zone = null;
        if ($row) {
            $out['in_list'] = true;
            $out['pincode_row'] = $row;
            if ($row['status'] !== 'active') {
                $out['reason'] = 'Delivery is not available to this pincode right now.';
                return $out;
            }
            if ($row['zone_id'] !== null) {
                $zone = Database::fetch("SELECT * FROM shipping_zones WHERE id = ? AND status = 'active'", [(int) $row['zone_id']]);
            }
            if ($zone) {
                $out['mapped'] = true;
                $out['cod_policy'] = $row['cod_policy'];
                $out['prepaid'] = true;
            } else {
                $out['cod_policy'] = self::stricter($row['cod_policy'], $unmappedCod);
                $out['prepaid'] = $unmappedPrepaid;
            }
        } else {
            $out['cod_policy'] = $unmappedCod;
            $out['prepaid'] = $unmappedPrepaid;
        }
        if (!$zone) {
            $zone = Database::fetch("SELECT * FROM shipping_zones WHERE is_fallback = 1 AND status = 'active' ORDER BY id LIMIT 1");
            if (!$zone) {
                $out['reason'] = 'Delivery is not available to this pincode right now.';
                return $out;
            }
        }
        if (!$out['prepaid'] && $out['cod_policy'] === 'none') {
            $out['reason'] = 'Delivery is not available to this pincode right now.';
            return $out;
        }
        $out['zone'] = $zone;
        $out['serviceable'] = true;
        $out['estimated_delivery_days'] = $zone['estimated_delivery_days'];
        return $out;
    }

    /** Throwing variant of resolve(). */
    public static function resolveOrFail(string $pincode): array
    {
        $r = self::resolve($pincode);
        if (!$r['serviceable']) {
            throw ApiException::unprocessable('NOT_SERVICEABLE', $r['reason'] ?? 'Delivery is not available to this pincode right now.');
        }
        return $r;
    }

    public static function zoneSlabs(int $zoneId): array
    {
        return Database::fetchAll("SELECT * FROM shipping_rates WHERE zone_id = ? AND status = 'active' ORDER BY slab_kg", [$zoneId]);
    }

    /**
     * Full shipping quote for a cart against a resolved zone.
     */
    public static function quote(array $lines, array $resolved, string $rateType): array
    {
        $w = self::weights($lines, Settings::int('volumetric_divisor', 5000), Settings::str('weight_rounding_mode', 'next_0_5kg'));
        $price = self::price(self::zoneSlabs((int) $resolved['zone']['id']), $w['chargeable_g'], $rateType);
        return $w + $price + [
            'zone_id' => (int) $resolved['zone']['id'],
            'zone_name' => $resolved['zone']['zone_name'],
            'courier_name' => $resolved['zone']['courier_name'],
            'estimated_delivery_days' => $resolved['zone']['estimated_delivery_days'],
            'fallback_used' => !$resolved['mapped'],
        ];
    }

    /** JSON-safe breakdown for API/snapshot. */
    public static function breakdown(array $q): array
    {
        return [
            'zone_id' => $q['zone_id'],
            'zone_name' => $q['zone_name'],
            'fallback_zone' => $q['fallback_used'],
            'estimated_delivery_days' => $q['estimated_delivery_days'],
            'actual_weight_kg' => self::gramsToKgDecimal($q['actual_g']),
            'volumetric_weight_kg' => self::gramsToKgDecimal($q['volumetric_g']),
            'chargeable_weight_kg' => self::gramsToKgDecimal($q['chargeable_g']),
            'slab_kg' => $q['slab_kg'],
            'rate_type' => $q['rate_type'],
            'base_rate' => Money::toDecimal($q['base_rate']),
            'extra_kg' => $q['extra_kg'],
            'extra_kg_charge' => Money::toDecimal($q['extra_charge']),
            'cod_fee' => Money::toDecimal($q['cod_fee']),
            'minimum_charge' => Money::toDecimal($q['minimum']),
            'minimum_applied' => $q['minimum_applied'],
            'amount' => Money::toDecimal($q['amount']),
        ];
    }

    // ---- admin: zones, rates, pincodes ---------------------------------------------------------

    public static function saveZone(array $admin, ?int $id, array $d): int
    {
        $v = new Validator($d);
        $vals = [
            'zone_name' => $v->text('zone_name', 150, true),
            'courier_name' => $v->text('courier_name', 150),
            'estimated_delivery_days' => $v->text('estimated_delivery_days', 50),
            'is_fallback' => $v->bool('is_fallback') ? 1 : 0,
            'status' => $v->enum('status', ['active', 'inactive']) ?? 'active',
        ];
        if ($vals['zone_name'] !== null && Database::fetchValue('SELECT id FROM shipping_zones WHERE zone_name = ? AND id <> ?', [$vals['zone_name'], $id ?? 0])) {
            $v->error('zone_name', 'A zone with this name exists.');
        }
        $v->throwIfErrors();
        return Database::transaction(static function () use ($admin, $id, $vals): int {
            Database::fetchAll('SELECT id FROM shipping_zones ORDER BY id FOR UPDATE');
            if ($vals['is_fallback'] === 1 && $vals['status'] === 'active') {
                // the new fallback replaces the old one
                Database::execute('UPDATE shipping_zones SET is_fallback = 0 WHERE id <> ?', [$id ?? 0]);
            }
            $cols = array_keys($vals);
            if ($id === null) {
                $id2 = Database::insert('INSERT INTO shipping_zones (' . implode(', ', $cols) . ') VALUES (' . Database::placeholders(count($cols)) . ')', array_values($vals));
                $before = null;
            } else {
                $before = Database::fetch('SELECT * FROM shipping_zones WHERE id = ?', [$id]);
                if (!$before) {
                    throw ApiException::notFound('Zone not found.');
                }
                Database::execute('UPDATE shipping_zones SET ' . implode(', ', array_map(static fn($c) => "{$c} = ?", $cols)) . ' WHERE id = ?', [...array_values($vals), $id]);
                $id2 = $id;
            }
            self::assertFallbackInvariant();
            if ($vals['status'] === 'active') {
                $n = (int) Database::fetchValue("SELECT COUNT(*) FROM shipping_rates WHERE zone_id = ? AND status = 'active'", [$id2]);
                if ($n < 1 && $before !== null) {
                    throw ApiException::conflict('LAST_SLAB', 'Add an active rate slab before activating this zone.');
                }
            }
            Audit::log($admin, $id === null ? 'shipping.zone_created' : 'shipping.zone_updated', 'shipping_zone', $id2, $before, $vals);
            return $id2;
        });
    }

    public static function saveRate(array $admin, ?int $id, array $d): int
    {
        $v = new Validator($d);
        $zoneId = $v->int('zone_id', 1, PHP_INT_MAX);
        $slab = trim((string) ($d['slab_kg'] ?? ''));
        if (!preg_match('/^\d{1,4}(\.\d{1,2})?$/', $slab) || (float) $slab <= 0) {
            $v->error('slab_kg', 'Enter the slab weight in kg (e.g. 2 or 0.5).');
        }
        $vals = ['zone_id' => $zoneId, 'slab_kg' => $slab];
        foreach (['prepaid_rate', 'cod_rate', 'prepaid_extra_per_kg', 'cod_extra_per_kg', 'cod_handling_fee', 'minimum_shipping_charge'] as $k) {
            $p = $v->money($k, true, true);
            $vals[$k] = $p !== null ? Money::toDecimal($p) : '0.00';
        }
        $vals['status'] = $v->enum('status', ['active', 'inactive']) ?? 'active';
        if ($zoneId && !Database::fetchValue('SELECT id FROM shipping_zones WHERE id = ?', [$zoneId])) {
            $v->error('zone_id', 'Unknown zone.');
        }
        if ($zoneId && Database::fetchValue('SELECT id FROM shipping_rates WHERE zone_id = ? AND slab_kg = ? AND id <> ?', [$zoneId, $slab, $id ?? 0])) {
            $v->error('slab_kg', 'This zone already has this slab.');
        }
        $v->throwIfErrors();
        return Database::transaction(static function () use ($admin, $id, $vals): int {
            Database::fetch('SELECT id FROM shipping_zones WHERE id = ? FOR UPDATE', [$vals['zone_id']]);
            $cols = array_keys($vals);
            $before = null;
            if ($id === null) {
                $rid = Database::insert('INSERT INTO shipping_rates (' . implode(', ', $cols) . ') VALUES (' . Database::placeholders(count($cols)) . ')', array_values($vals));
            } else {
                $before = Database::fetch('SELECT * FROM shipping_rates WHERE id = ?', [$id]);
                if (!$before) {
                    throw ApiException::notFound('Rate not found.');
                }
                Database::execute('UPDATE shipping_rates SET ' . implode(', ', array_map(static fn($c) => "{$c} = ?", $cols)) . ' WHERE id = ?', [...array_values($vals), $id]);
                $rid = $id;
                if ((int) $before['zone_id'] !== (int) $vals['zone_id']) {
                    self::assertZoneHasSlab((int) $before['zone_id']);
                }
            }
            self::assertZoneHasSlab((int) $vals['zone_id']);
            Audit::log($admin, $id === null ? 'shipping.rate_created' : 'shipping.rate_updated', 'shipping_rate', $rid, $before, $vals);
            return $rid;
        });
    }

    public static function deleteRate(array $admin, int $id): void
    {
        Database::transaction(static function () use ($admin, $id): void {
            $r = Database::fetch('SELECT * FROM shipping_rates WHERE id = ? FOR UPDATE', [$id]);
            if (!$r) {
                throw ApiException::notFound('Rate not found.');
            }
            Database::execute('DELETE FROM shipping_rates WHERE id = ?', [$id]);
            self::assertZoneHasSlab((int) $r['zone_id']);
            Audit::log($admin, 'shipping.rate_deleted', 'shipping_rate', $id, $r, null);
        });
    }

    /** Insert or update one pincode. Returns the row id. */
    public static function upsertPincode(array $admin, array $d, bool $audit = true): int
    {
        $v = new Validator($d);
        $pin = trim((string) ($d['pincode'] ?? ''));
        if (!Validator::isPincode($pin)) {
            $v->error('pincode', 'Enter a valid 6-digit pincode.');
        }
        $zone = trim((string) ($d['zone_id'] ?? ''));
        $zoneId = $zone === '' ? null : (ctype_digit($zone) ? (int) $zone : -1);
        if ($zoneId !== null && !Database::fetchValue('SELECT id FROM shipping_zones WHERE id = ?', [$zoneId])) {
            $v->error('zone_id', 'Unknown zone.');
        }
        $code = trim((string) ($d['state_code'] ?? '')) === '' ? null : \ManasFresh\Core\IndianStates::normaliseCode($d['state_code']);
        if (trim((string) ($d['state_code'] ?? '')) !== '' && $code === null) {
            $v->error('state_code', 'Unknown GST state code.');
        }
        $city = $v->text('city', 120);
        $policy = $v->enum('cod_policy', self::COD_POLICIES, false) ?? 'none';
        $status = $v->enum('status', ['active', 'inactive'], false) ?? 'active';
        $v->throwIfErrors();
        $state = $code !== null ? \ManasFresh\Core\IndianStates::name($code) : null;
        $before = Database::fetch('SELECT * FROM pincodes WHERE pincode = ?', [$pin]);
        if ($before) {
            Database::execute('UPDATE pincodes SET zone_id = ?, city = ?, state = ?, state_code = ?, cod_policy = ?, status = ? WHERE id = ?', [$zoneId, $city, $state, $code, $policy, $status, (int) $before['id']]);
            $id = (int) $before['id'];
        } else {
            $id = Database::insert('INSERT INTO pincodes (pincode, zone_id, city, state, state_code, cod_policy, status) VALUES (?, ?, ?, ?, ?, ?, ?)', [$pin, $zoneId, $city, $state, $code, $policy, $status]);
        }
        if ($audit) {
            Audit::log($admin, $before ? 'pincode.updated' : 'pincode.created', 'pincode', $pin, $before, compact('zoneId', 'city', 'code', 'policy', 'status'));
        }
        return $id;
    }

    /**
     * CSV bulk import: pincode,zone_id,city,state_code,cod_policy (header optional). Upserts each row.
     *
     * @return array{inserted:int,updated:int,errors:list<array{line:int,pincode:string,error:string}>}
     */
    public static function importCsv(array $admin, string $path): array
    {
        $fh = fopen($path, 'rb');
        if ($fh === false) {
            throw ApiException::validation(['file' => 'Cannot read the file.']);
        }
        $res = ['inserted' => 0, 'updated' => 0, 'errors' => []];
        $line = 0;
        while (($row = fgetcsv($fh, 1000, ',', '"', '\\')) !== false) {
            $line++;
            if ($line > 50001) {
                $res['errors'][] = ['line' => $line, 'pincode' => '', 'error' => 'Stopped: at most 50,000 rows per file.'];
                break;
            }
            if ($row === [null] || count(array_filter($row, static fn($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            $row = array_map(static fn($c) => trim((string) $c), $row);
            if ($line === 1 && strtolower($row[0]) === 'pincode') {
                continue;
            }
            $data = ['pincode' => $row[0] ?? '', 'zone_id' => $row[1] ?? '', 'city' => $row[2] ?? '', 'state_code' => $row[3] ?? '', 'cod_policy' => ($row[4] ?? '') ?: 'none'];
            try {
                $exists = (bool) Database::fetchValue('SELECT 1 FROM pincodes WHERE pincode = ?', [$data['pincode']]);
                self::upsertPincode($admin, $data, false);
                $exists ? $res['updated']++ : $res['inserted']++;
            } catch (ApiException $e) {
                $res['errors'][] = ['line' => $line, 'pincode' => $data['pincode'], 'error' => implode(' ', $e->errors ?: [$e->getMessage()])];
            }
        }
        fclose($fh);
        Audit::log($admin, 'pincode.csv_import', 'pincode', null, null, ['inserted' => $res['inserted'], 'updated' => $res['updated'], 'errors' => count($res['errors'])]);
        return $res;
    }

    // ---- admin rules ---------------------------------------------------------------------------

    /** Exactly one active fallback zone must exist at all times. */
    public static function assertFallbackInvariant(): void
    {
        $n = (int) Database::fetchValue("SELECT COUNT(*) FROM shipping_zones WHERE is_fallback = 1 AND status = 'active'");
        if ($n !== 1) {
            throw ApiException::conflict('FALLBACK_ZONE_REQUIRED', 'Exactly one active fallback zone is required. Make another zone the fallback first.');
        }
    }

    /** An active zone must keep at least one active slab. */
    public static function assertZoneHasSlab(int $zoneId): void
    {
        $zone = Database::fetch('SELECT status FROM shipping_zones WHERE id = ?', [$zoneId]);
        if ($zone && $zone['status'] === 'active') {
            $n = (int) Database::fetchValue("SELECT COUNT(*) FROM shipping_rates WHERE zone_id = ? AND status = 'active'", [$zoneId]);
            if ($n < 1) {
                throw ApiException::conflict('LAST_SLAB', 'An active zone needs at least one active rate slab.');
            }
        }
    }
}
