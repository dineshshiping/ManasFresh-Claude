<?php
declare(strict_types=1);

namespace ManasFresh\Core;

/** The 36 Indian states and union territories with their GST state codes. */
final class IndianStates
{
    public const STATES = [
        '01' => 'Jammu and Kashmir',
        '02' => 'Himachal Pradesh',
        '03' => 'Punjab',
        '04' => 'Chandigarh',
        '05' => 'Uttarakhand',
        '06' => 'Haryana',
        '07' => 'Delhi',
        '08' => 'Rajasthan',
        '09' => 'Uttar Pradesh',
        '10' => 'Bihar',
        '11' => 'Sikkim',
        '12' => 'Arunachal Pradesh',
        '13' => 'Nagaland',
        '14' => 'Manipur',
        '15' => 'Mizoram',
        '16' => 'Tripura',
        '17' => 'Meghalaya',
        '18' => 'Assam',
        '19' => 'West Bengal',
        '20' => 'Jharkhand',
        '21' => 'Odisha',
        '22' => 'Chhattisgarh',
        '23' => 'Madhya Pradesh',
        '24' => 'Gujarat',
        '26' => 'Dadra and Nagar Haveli and Daman and Diu',
        '27' => 'Maharashtra',
        '29' => 'Karnataka',
        '30' => 'Goa',
        '31' => 'Lakshadweep',
        '32' => 'Kerala',
        '33' => 'Tamil Nadu',
        '34' => 'Puducherry',
        '35' => 'Andaman and Nicobar Islands',
        '36' => 'Telangana',
        '37' => 'Andhra Pradesh',
        '38' => 'Ladakh',
    ];

    public static function isValidCode(?string $code): bool
    {
        return is_string($code) && isset(self::STATES[$code]);
    }

    public static function name(?string $code): ?string
    {
        return is_string($code) ? (self::STATES[$code] ?? null) : null;
    }

    /** Normalise "9" / "09" -> "09". */
    public static function normaliseCode(mixed $code): ?string
    {
        if (is_int($code)) {
            $code = (string) $code;
        }
        if (!is_string($code) || !preg_match('/^\d{1,2}$/', trim($code))) {
            return null;
        }
        $c = str_pad(trim($code), 2, '0', STR_PAD_LEFT);
        return self::isValidCode($c) ? $c : null;
    }

    /** @return list<array{code:string,name:string}> */
    public static function asList(): array
    {
        $out = [];
        foreach (self::STATES as $code => $name) {
            $out[] = ['code' => (string) $code, 'name' => $name];
        }
        return $out;
    }
}
