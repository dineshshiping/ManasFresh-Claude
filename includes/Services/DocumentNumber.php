<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use DateTimeImmutable;
use ManasFresh\Core\ApiException;
use ManasFresh\Core\Database;
use ManasFresh\Core\Settings;
use ManasFresh\Core\Time;

/**
 * Consecutive document numbers per type and financial year (section 12.3):
 *   {prefix}{letter}/{FY}/{6 digits}, e.g. MFI/2627/000001 (<= 16 chars with a 1-3 letter prefix).
 * Allocation must run inside the caller's transaction (row lock on document_sequences).
 */
final class DocumentNumber
{
    public const LETTERS = [
        'tax_invoice' => 'I',
        'bill_of_supply' => 'S',
        'sales_bill' => 'B',
        'payment_receipt' => 'P',
        'credit_note' => 'C',
    ];

    public const MAX = 999999;

    public static function isValidPrefix(string $p): bool
    {
        return preg_match('/^[A-Z]{1,3}$/', $p) === 1;
    }

    public static function prefix(): string
    {
        $p = strtoupper(trim(Settings::str('invoice_prefix', 'MF')));
        if (!self::isValidPrefix($p)) {
            throw ApiException::unprocessable('INVALID_PREFIX', 'The invoice prefix must be 1 to 3 letters (A-Z). Fix it in Settings → Seller & GST.');
        }
        return $p;
    }

    public static function format(string $docType, string $prefix, string $fy, int $n): string
    {
        return $prefix . self::LETTERS[$docType] . '/' . $fy . '/' . str_pad((string) $n, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Decide the dispatch document from the placement snapshot (seller GSTIN) and item rates.
     *
     * @param list<string> $itemRates gst_percent values of the order items
     */
    public static function dispatchType(?string $sellerGstinSnapshot, array $itemRates): string
    {
        if ($sellerGstinSnapshot === null || $sellerGstinSnapshot === '') {
            return 'sales_bill';
        }
        foreach ($itemRates as $r) {
            if (Gst::rateBp((string) $r) > 0) {
                return 'tax_invoice';
            }
        }
        return 'bill_of_supply';
    }

    /** Allocate the next number. Must be called inside a transaction. */
    public static function allocate(string $docType, ?DateTimeImmutable $at = null): string
    {
        if (!isset(self::LETTERS[$docType])) {
            throw new \InvalidArgumentException('Unknown document type');
        }
        if (!Database::inTransaction()) {
            throw new \LogicException('Document numbers must be allocated inside a transaction.');
        }
        $prefix = self::prefix();
        $fy = Time::fiscalYear($at);
        $row = Database::fetch('SELECT last_number FROM document_sequences WHERE doc_type = ? AND fiscal_year = ? FOR UPDATE', [$docType, $fy]);
        if (!$row) {
            try {
                Database::execute('INSERT INTO document_sequences (doc_type, fiscal_year, last_number) VALUES (?, ?, 0)', [$docType, $fy]);
            } catch (\PDOException $e) {
                if (!Database::isDuplicateKey($e)) {
                    throw $e;
                }
            }
            $row = Database::fetch('SELECT last_number FROM document_sequences WHERE doc_type = ? AND fiscal_year = ? FOR UPDATE', [$docType, $fy]);
        }
        $next = (int) $row['last_number'] + 1;
        if ($next > self::MAX) {
            throw ApiException::conflict('DOCUMENT_SEQUENCE_EXHAUSTED', 'Document numbers for ' . str_replace('_', ' ', $docType) . " in FY {$fy} are used up. Set a new invoice prefix in Settings.");
        }
        Database::execute('UPDATE document_sequences SET last_number = ? WHERE doc_type = ? AND fiscal_year = ?', [$next, $docType, $fy]);
        return self::format($docType, $prefix, $fy, $next);
    }

    public static function label(string $docType): string
    {
        return match ($docType) {
            'tax_invoice' => 'Tax Invoice',
            'bill_of_supply' => 'Bill of Supply',
            'sales_bill' => 'Sales Bill',
            'payment_receipt' => 'Payment Receipt',
            'credit_note' => 'Credit Note',
            default => $docType,
        };
    }
}
