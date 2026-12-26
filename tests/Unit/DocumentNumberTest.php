<?php
declare(strict_types=1);

namespace ManasFresh\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use ManasFresh\Core\Time;
use ManasFresh\Services\DocumentNumber;
use PHPUnit\Framework\TestCase;

final class DocumentNumberTest extends TestCase
{
    public function testFormatAndLength(): void
    {
        self::assertSame('MFI/2627/000001', DocumentNumber::format('tax_invoice', 'MF', '2627', 1));
        self::assertSame('ABCC/2627/999999', DocumentNumber::format('credit_note', 'ABC', '2627', 999999));
        foreach (DocumentNumber::LETTERS as $type => $_) {
            self::assertLessThanOrEqual(16, strlen(DocumentNumber::format($type, 'XYZ', '9900', 999999)));
        }
    }

    public function testPrefixRules(): void
    {
        self::assertTrue(DocumentNumber::isValidPrefix('MF'));
        self::assertTrue(DocumentNumber::isValidPrefix('A'));
        self::assertFalse(DocumentNumber::isValidPrefix('ABCD'));
        self::assertFalse(DocumentNumber::isValidPrefix('mf'));
        self::assertFalse(DocumentNumber::isValidPrefix('M1'));
    }

    public function testFinancialYearBoundaryInIst(): void
    {
        $ist = new DateTimeZone('Asia/Kolkata');
        self::assertSame('2526', Time::fiscalYear(new DateTimeImmutable('2026-03-31 23:59:59', $ist)));
        self::assertSame('2627', Time::fiscalYear(new DateTimeImmutable('2026-04-01 00:00:00', $ist)));
        // 31 Mar 18:45 UTC is already 1 Apr 00:15 IST
        self::assertSame('2627', Time::fiscalYear(new DateTimeImmutable('2026-03-31 18:45:00', new DateTimeZone('UTC'))));
        self::assertSame('9900', Time::fiscalYear(new DateTimeImmutable('2099-06-01 00:00:00', $ist)));
    }

    public function testDispatchDocumentType(): void
    {
        self::assertSame('sales_bill', DocumentNumber::dispatchType(null, ['5.00']));
        self::assertSame('bill_of_supply', DocumentNumber::dispatchType('27AAPFU0939F1ZV', ['0.00', '0.00']));
        self::assertSame('tax_invoice', DocumentNumber::dispatchType('27AAPFU0939F1ZV', ['0.00', '5.00']));
    }
}
