<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Database;
use ManasFresh\Core\Settings;

/**
 * Data for printable documents. Documents always print stored values; nothing is recomputed.
 * Pass $userId to enforce ownership (customer pages); null for admin.
 */
final class Invoice
{
    public static function order(int $orderId, ?int $userId): array
    {
        $o = Database::fetch('SELECT * FROM orders WHERE id = ?', [$orderId]);
        if (!$o || ($userId !== null && (int) $o['user_id'] !== $userId)) {
            throw ApiException::notFound('Document not found.');
        }
        return $o;
    }

    private static function common(array $o): array
    {
        return [
            'order' => $o,
            'items' => Order::items((int) $o['id']),
            'payments' => Order::payments((int) $o['id']),
            'address' => json_decode((string) $o['shipping_address'], true) ?: [],
            'site' => [
                'name' => Settings::str('site_name', 'ManasFresh'),
                'email' => Settings::str('site_email'),
                'phone' => Settings::str('site_phone'),
            ],
            'customer' => Database::fetch('SELECT name, email, phone FROM users WHERE id = ?', [(int) $o['user_id']]),
        ];
    }

    public static function invoiceData(int $orderId, ?int $userId): array
    {
        $o = self::order($orderId, $userId);
        if ($o['invoice_number'] === null) {
            throw ApiException::notFound('The invoice is issued when the order is dispatched.');
        }
        $d = self::common($o);
        $d['title'] = DocumentNumber::label((string) $o['invoice_type']);
        $d['hsn_summary'] = Gst::hsnSummary($o, $d['items']);
        return $d;
    }

    public static function creditNoteData(int $orderId, ?int $userId): array
    {
        $o = self::order($orderId, $userId);
        if ($o['credit_note_number'] === null) {
            throw ApiException::notFound('No credit note exists for this order.');
        }
        $d = self::common($o);
        $d['title'] = 'Credit Note';
        $d['hsn_summary'] = Gst::hsnSummary($o, $d['items']);
        return $d;
    }

    public static function packingSlipData(int $orderId): array
    {
        $d = self::common(self::order($orderId, null));
        $d['title'] = 'Order Summary / Packing Slip';
        return $d;
    }

    public static function paymentReceiptData(int $paymentId, ?int $userId): array
    {
        $p = Database::fetch('SELECT * FROM order_payments WHERE id = ?', [$paymentId]);
        if (!$p || $p['receipt_number'] === null || ($userId !== null && (int) $p['user_id'] !== $userId)) {
            throw ApiException::notFound('Receipt not found.');
        }
        $o = self::order((int) $p['order_id'], $userId);
        return self::common($o) + [
            'title' => 'Payment Receipt',
            'receipt' => [
                'number' => $p['receipt_number'], 'date' => $p['receipt_date'], 'amount' => $p['amount'], 'method' => $p['method'],
                'purpose' => $p['purpose'], 'reference' => $p['bank_reference'], 'against' => 'Order ' . $o['order_number'],
            ],
        ];
    }

    public static function walletReceiptData(int $requestId, ?int $userId): array
    {
        $r = Database::fetch("SELECT * FROM wallet_requests WHERE id = ? AND request_type = 'topup'", [$requestId]);
        if (!$r || $r['receipt_number'] === null || ($userId !== null && (int) $r['user_id'] !== $userId)) {
            throw ApiException::notFound('Receipt not found.');
        }
        return [
            'title' => 'Payment Receipt',
            'order' => null,
            'items' => [],
            'payments' => [],
            'address' => [],
            'site' => ['name' => Settings::str('site_name', 'ManasFresh'), 'email' => Settings::str('site_email'), 'phone' => Settings::str('site_phone')],
            'customer' => Database::fetch('SELECT name, email, phone FROM users WHERE id = ?', [(int) $r['user_id']]),
            'seller' => [
                'legal_name' => Settings::str('seller_legal_name') ?: Settings::str('site_name'),
                'gstin' => Settings::str('seller_gstin'),
                'address' => Settings::str('seller_address'),
                'state' => Settings::str('seller_state'),
                'state_code' => Settings::str('seller_state_code'),
            ],
            'receipt' => [
                'number' => $r['receipt_number'], 'date' => $r['receipt_date'], 'amount' => $r['amount'], 'method' => 'wallet top-up',
                'purpose' => 'wallet_topup', 'reference' => $r['reference_note'], 'against' => 'Wallet top-up request WR-' . $r['id'],
            ],
        ];
    }
}
