<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Database;
use ManasFresh\Core\IndianStates;
use ManasFresh\Core\Time;
use ManasFresh\Core\Validator;

/** Customer delivery addresses. Exactly one default per user (when any exist). */
final class Address
{
    public const MAX_PER_USER = 20;
    public const FIELDS = ['name', 'phone', 'address_line1', 'address_line2', 'landmark', 'city', 'state_code', 'pincode', 'address_type', 'company_name', 'gstin', 'is_default'];

    public static function format(array $a): array
    {
        return [
            'id' => (int) $a['id'],
            'name' => $a['name'],
            'phone' => $a['phone'],
            'address_line1' => $a['address_line1'],
            'address_line2' => $a['address_line2'],
            'landmark' => $a['landmark'],
            'city' => $a['city'],
            'state' => $a['state'],
            'state_code' => $a['state_code'],
            'pincode' => $a['pincode'],
            'country' => $a['country'],
            'address_type' => $a['address_type'],
            'company_name' => $a['company_name'],
            'gstin' => $a['gstin'],
            'is_default' => (bool) $a['is_default'],
            'created_at' => Time::iso($a['created_at']),
        ];
    }

    public static function list(int $userId): array
    {
        return array_map([self::class, 'format'], Database::fetchAll('SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC, id DESC', [$userId]));
    }

    public static function get(int $userId, int $id): array
    {
        $a = Database::fetch('SELECT * FROM addresses WHERE id = ? AND user_id = ?', [$id, $userId]);
        if (!$a) {
            throw ApiException::notFound('Address not found.');
        }
        return $a;
    }

    public static function validate(array $d, bool $partial = false, ?array $current = null): array
    {
        Validator::assertAllowedKeys($d, self::FIELDS);
        $merged = $partial && $current ? array_merge($current, $d) : $d;
        $v = new Validator($merged);
        $out = [];
        $out['name'] = $v->text('name', 150, true);
        $out['phone'] = $v->phone('phone');
        $out['address_line1'] = $v->text('address_line1', 255, true);
        $out['address_line2'] = $v->text('address_line2', 255);
        $out['landmark'] = $v->text('landmark', 150);
        $out['city'] = $v->text('city', 120, true);
        $code = IndianStates::normaliseCode($merged['state_code'] ?? null);
        if ($code === null) {
            $v->error('state_code', 'Choose a state from the list.');
        }
        $out['state_code'] = $code;
        $out['state'] = IndianStates::name($code);
        $pin = is_scalar($merged['pincode'] ?? null) ? trim((string) $merged['pincode']) : '';
        if (!Validator::isPincode($pin)) {
            $v->error('pincode', 'Enter a valid 6-digit pincode.');
        }
        $out['pincode'] = $pin;
        $out['address_type'] = $v->enum('address_type', ['home', 'office', 'other'], false) ?? 'home';
        $out['company_name'] = $v->text('company_name', 190);
        $gstin = strtoupper(trim(is_scalar($merged['gstin'] ?? null) ? (string) $merged['gstin'] : ''));
        if ($gstin !== '') {
            if (!Validator::isGstin($gstin)) {
                $v->error('gstin', 'Enter a valid 15-character GSTIN.');
            } elseif ($code !== null && substr($gstin, 0, 2) !== $code) {
                $v->error('gstin', 'The GSTIN does not belong to the selected state.');
            }
        }
        $out['gstin'] = $gstin !== '' ? $gstin : null;
        $out['is_default'] = $v->bool('is_default');
        $v->throwIfErrors();
        return $out;
    }

    public static function create(int $userId, array $d): array
    {
        $a = self::validate($d);
        return Database::transaction(static function () use ($userId, $a): array {
            Database::fetch('SELECT id FROM users WHERE id = ? FOR UPDATE', [$userId]);
            $count = (int) Database::fetchValue('SELECT COUNT(*) FROM addresses WHERE user_id = ?', [$userId]);
            if ($count >= self::MAX_PER_USER) {
                throw ApiException::unprocessable('ADDRESS_LIMIT', 'You can save at most ' . self::MAX_PER_USER . ' addresses.');
            }
            $default = $a['is_default'] || $count === 0;
            if ($default) {
                Database::execute('UPDATE addresses SET is_default = 0 WHERE user_id = ?', [$userId]);
            }
            $id = Database::insert(
                'INSERT INTO addresses (user_id, name, phone, address_line1, address_line2, landmark, city, state, state_code, pincode, address_type, company_name, gstin, is_default)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$userId, $a['name'], $a['phone'], $a['address_line1'], $a['address_line2'], $a['landmark'], $a['city'], $a['state'], $a['state_code'], $a['pincode'], $a['address_type'], $a['company_name'], $a['gstin'], $default ? 1 : 0]
            );
            return self::format(self::get($userId, $id));
        });
    }

    public static function update(int $userId, int $id, array $d): array
    {
        return Database::transaction(static function () use ($userId, $id, $d): array {
            Database::fetch('SELECT id FROM users WHERE id = ? FOR UPDATE', [$userId]);
            $cur = self::get($userId, $id);
            $a = self::validate($d, true, array_intersect_key($cur, array_flip(self::FIELDS)) + ['is_default' => (bool) $cur['is_default']]);
            if ($a['is_default']) {
                Database::execute('UPDATE addresses SET is_default = 0 WHERE user_id = ?', [$userId]);
            } elseif ((int) $cur['is_default'] === 1) {
                $a['is_default'] = true; // keep exactly one default; choose another default to move it
            }
            Database::execute(
                'UPDATE addresses SET name = ?, phone = ?, address_line1 = ?, address_line2 = ?, landmark = ?, city = ?, state = ?, state_code = ?, pincode = ?, address_type = ?, company_name = ?, gstin = ?, is_default = ? WHERE id = ? AND user_id = ?',
                [$a['name'], $a['phone'], $a['address_line1'], $a['address_line2'], $a['landmark'], $a['city'], $a['state'], $a['state_code'], $a['pincode'], $a['address_type'], $a['company_name'], $a['gstin'], $a['is_default'] ? 1 : 0, $id, $userId]
            );
            return self::format(self::get($userId, $id));
        });
    }

    public static function delete(int $userId, int $id): void
    {
        Database::transaction(static function () use ($userId, $id): void {
            Database::fetch('SELECT id FROM users WHERE id = ? FOR UPDATE', [$userId]);
            $cur = self::get($userId, $id);
            Database::execute('DELETE FROM addresses WHERE id = ? AND user_id = ?', [$id, $userId]);
            if ((int) $cur['is_default'] === 1) {
                $next = Database::fetchValue('SELECT id FROM addresses WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$userId]);
                if ($next) {
                    Database::execute('UPDATE addresses SET is_default = 1 WHERE id = ?', [(int) $next]);
                }
            }
        });
    }

    /** JSON snapshot stored on the order. */
    public static function snapshot(array $a): array
    {
        return [
            'name' => $a['name'], 'phone' => $a['phone'], 'address_line1' => $a['address_line1'], 'address_line2' => $a['address_line2'],
            'landmark' => $a['landmark'], 'city' => $a['city'], 'state' => $a['state'], 'state_code' => $a['state_code'],
            'pincode' => $a['pincode'], 'country' => $a['country'] ?? 'India', 'company_name' => $a['company_name'], 'gstin' => $a['gstin'],
            'address_type' => $a['address_type'],
        ];
    }
}
