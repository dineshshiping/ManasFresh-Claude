<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\Money;
use ManasFresh\Core\Settings;

/** Exact-amount UPI deep link (section 14) and payment instructions for signed-in customers. */
final class Upi
{
    public static function link(string $upiId, string $payee, int $amountPaise, string $note): string
    {
        $enc = static fn(string $v) => rawurlencode($v);
        return 'upi://pay?pa=' . $enc($upiId)
            . '&pn=' . $enc($payee)
            . '&am=' . $enc(Money::toDecimal($amountPaise))
            . '&cu=INR'
            . '&tn=' . $enc($note);
    }

    /**
     * Instructions for paying $amountPaise with $method. Only call for the owning customer.
     */
    public static function instructions(?string $method, int $amountPaise, string $note): ?array
    {
        if ($method === 'upi') {
            $id = Settings::str('upi_id');
            $payee = Settings::str('upi_payee_name') ?: Settings::str('site_name', 'ManasFresh');
            if ($id === '') {
                return null;
            }
            return [
                'method' => 'upi',
                'amount' => Money::toDecimal($amountPaise),
                'upi_id' => $id,
                'payee_name' => $payee,
                'upi_number' => Settings::str('upi_number') ?: null,
                'upi_link' => self::link($id, $payee, $amountPaise, $note),
                'reference' => $note,
            ];
        }
        if ($method === 'bank_transfer') {
            return [
                'method' => 'bank_transfer',
                'amount' => Money::toDecimal($amountPaise),
                'bank_name' => Settings::str('bank_name'),
                'account_name' => Settings::str('bank_account_name'),
                'account_number' => Settings::str('bank_account_number'),
                'ifsc' => Settings::str('bank_ifsc'),
                'branch' => Settings::str('bank_branch'),
                'reference' => $note,
            ];
        }
        return null;
    }
}
