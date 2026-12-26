<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Database;
use ManasFresh\Core\IndianStates;
use ManasFresh\Core\Money;
use ManasFresh\Core\Request;
use ManasFresh\Core\Settings;
use ManasFresh\Core\Time;
use ManasFresh\Core\Url;
use ManasFresh\Core\Validator;

/**
 * Orders: quote, placement, lifecycle transitions, cancel/RTO refunds, shipping override.
 *
 * Lock order for actions on an existing order: order -> user -> payment rows -> products (ascending).
 * Placement: user -> cart -> products.
 */
final class Order
{
    public const TERMINAL = ['delivered', 'returned', 'cancelled'];
    public const OPEN = ['pending', 'confirmed', 'processing', 'shipped'];
    private const ORDER_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    // =============================================================================================
    // Quote
    // =============================================================================================

    /**
     * Build the full quote for the user's cart.
     *
     * @param array $dest ['pincode' => '400001', 'state_code' => '27']
     * @param array $sel  ['payment_plan' => ?, 'payment_method' => ?, 'balance_mode' => ?]
     */
    public static function buildQuote(array $user, array $dest, array $sel = [], bool $lock = false): array
    {
        $lines = Cart::lines((int) $user['id'], $lock);
        if ($lines === []) {
            throw ApiException::unprocessable('CART_EMPTY', 'Your cart is empty.');
        }
        $issues = Cart::issues($lines);
        if ($issues !== []) {
            throw ApiException::unprocessable('CART_INVALID', 'Some items in your cart need attention: ' . implode(' ', $issues), array_combine(array_map(static fn($k) => 'product_' . $k, array_keys($issues)), array_values($issues)));
        }
        $pincode = (string) $dest['pincode'];
        $stateCode = (string) $dest['state_code'];
        $resolved = Shipping::resolveOrFail($pincode);

        $seller = Gst::sellerSnapshot();
        if (!$seller['seller_has_gstin'] && !Settings::bool('allow_interstate_without_gstin')
            && $seller['seller_state_code'] !== '' && $seller['seller_state_code'] !== $stateCode) {
            throw ApiException::unprocessable('INTERSTATE_NOT_ALLOWED', 'We currently deliver only within ' . ($seller['seller_state'] ?: 'our state') . '. Please choose an address in ' . ($seller['seller_state'] ?: 'that state') . '.');
        }

        $shipLines = array_map(static fn($l) => [
            'weight' => (string) $l['weight'], 'length' => (string) $l['length'], 'width' => (string) $l['width'],
            'height' => (string) $l['height'], 'quantity' => (int) $l['quantity'],
        ], $lines);
        $ship = [
            'prepaid' => Shipping::quote($shipLines, $resolved, 'prepaid'),
            'cod' => Shipping::quote($shipLines, $resolved, 'cod'),
        ];
        $gstItems = array_map(static fn($l) => [
            'product_id' => (int) $l['product_id'], 'unit_price' => Cart::unitPrice($l), 'quantity' => (int) $l['quantity'],
            'gst_percent' => (string) $l['gst_percent'], 'hsn' => $l['hsn_code'],
        ], $lines);
        $mode = Settings::str('shipping_gst_mode', 'principal_rate') === 'none' ? 'none' : 'principal_rate';
        $gst = [
            'prepaid' => Gst::compute($gstItems, $ship['prepaid']['amount'], $seller['gst_active'], $seller['seller_state_code'], $stateCode, $mode),
            'cod' => Gst::compute($gstItems, $ship['cod']['amount'], $seller['gst_active'], $seller['seller_state_code'], $stateCode, $mode),
        ];
        $options = PartialAdvance::options([
            'cod_policy' => $resolved['cod_policy'],
            'prepaid' => $resolved['prepaid'],
            'wallet_balance' => Money::toPaise((string) Database::fetchValue('SELECT wallet_balance FROM users WHERE id = ?', [(int) $user['id']])),
            'final' => ['prepaid' => $gst['prepaid']['totals']['final'], 'cod' => $gst['cod']['totals']['final']],
            'shipping' => ['prepaid' => $ship['prepaid']['amount'], 'cod' => $ship['cod']['amount']],
            'selected_balance_mode' => $sel['balance_mode'] ?? null,
        ]);
        PartialAdvance::assertAnyAvailable($options);

        $rateType = self::rateTypeFor($sel['payment_plan'] ?? null, $sel['payment_method'] ?? null, $sel['balance_mode'] ?? null);
        if ($rateType === null) {
            $rateType = $resolved['prepaid'] ? 'prepaid' : 'cod';
        }
        return [
            'lines' => $lines,
            'resolved' => $resolved,
            'seller' => $seller,
            'shipping' => $ship,
            'gst' => $gst,
            'options' => $options,
            'rate_type' => $rateType,
            'state_code' => $stateCode,
            'pincode' => $pincode,
            'shipping_gst_mode' => $mode,
        ];
    }

    /** COD rate type whenever the courier collects money on delivery (section 9.7). */
    public static function rateTypeFor(?string $plan, ?string $method, ?string $balanceMode): ?string
    {
        if ($plan === 'full' && $method === 'cod') {
            return 'cod';
        }
        if ($plan === 'partial_advance' && $balanceMode === 'cod') {
            return 'cod';
        }
        if ($plan === 'full' || $plan === 'partial_advance') {
            return 'prepaid';
        }
        return null;
    }

    /** API representation of a quote. */
    public static function formatQuote(array $q): array
    {
        $t = $q['rate_type'];
        $g = $q['gst'][$t];
        $s = $q['shipping'][$t];
        $byId = [];
        foreach ($q['lines'] as $l) {
            $byId[(int) $l['product_id']] = $l;
        }
        $items = array_map(static function ($line) use ($byId) {
            $p = $byId[$line['product_id']];
            return [
                'product_id' => $line['product_id'], 'name' => $p['name'], 'sku' => $p['sku'], 'unit_label' => $p['unit_label'],
                'quantity' => $line['quantity'], 'unit_price' => Money::toDecimal($line['unit_price']), 'line_total' => Money::toDecimal($line['gross']),
                'gst_percent' => $line['gst_percent'], 'hsn_code' => $line['hsn'],
                'taxable_amount' => Money::toDecimal($line['taxable']), 'tax_amount' => Money::toDecimal($line['tax']),
                'cgst_amount' => Money::toDecimal($line['cgst']), 'sgst_amount' => Money::toDecimal($line['sgst']), 'igst_amount' => Money::toDecimal($line['igst']),
            ];
        }, $g['items']);
        return [
            'items' => $items,
            'subtotal' => Money::toDecimal($g['totals']['subtotal']),
            'shipping' => Shipping::breakdown($s) + [
                'gst_percent' => $g['shipping']['gst_percent'],
                'hsn_code' => $g['shipping']['hsn'],
                'taxable_amount' => Money::toDecimal($g['shipping']['taxable']),
                'tax_amount' => Money::toDecimal($g['shipping']['tax']),
                'cgst_amount' => Money::toDecimal($g['shipping']['cgst']),
                'sgst_amount' => Money::toDecimal($g['shipping']['sgst']),
                'igst_amount' => Money::toDecimal($g['shipping']['igst']),
            ],
            'shipping_cost' => Money::toDecimal($s['amount']),
            'taxable_amount' => Money::toDecimal($g['totals']['taxable']),
            'tax_amount' => Money::toDecimal($g['totals']['tax']),
            'cgst_amount' => Money::toDecimal($g['totals']['cgst']),
            'sgst_amount' => Money::toDecimal($g['totals']['sgst']),
            'igst_amount' => Money::toDecimal($g['totals']['igst']),
            'final_amount' => Money::toDecimal($g['totals']['final']),
            'tax_type' => $g['intra_state'] ? 'cgst_sgst' : 'igst',
            'gst_charged' => $q['seller']['gst_active'],
            'rate_type' => $t,
            'pincode' => $q['pincode'],
            'state_code' => $q['state_code'],
            'estimated_delivery_days' => $q['resolved']['estimated_delivery_days'],
            'payment_options' => [
                'full' => $q['options']['full'],
                'partial_advance' => $q['options']['partial_advance'],
            ],
        ];
    }

    // =============================================================================================
    // Placement
    // =============================================================================================

    public static function newOrderNumber(): string
    {
        $date = Time::now()->setTimezone(Time::storeTz())->format('ymd');
        $s = '';
        for ($i = 0; $i < 6; $i++) {
            $s .= self::ORDER_CHARS[random_int(0, strlen(self::ORDER_CHARS) - 1)];
        }
        return 'MF' . $date . $s;
    }

    /**
     * Place an order in one transaction (the caller's idempotency transaction).
     *
     * @return int order id
     */
    public static function place(array $user, array $in, string $idemKeyHash): int
    {
        $v = new Validator($in);
        $addressId = $v->int('address_id', 1, PHP_INT_MAX);
        $plan = $v->enum('payment_plan', ['full', 'partial_advance']);
        $method = $v->enum('payment_method', ['wallet', 'upi', 'bank_transfer', 'cod']);
        $balanceMode = $plan === 'partial_advance' ? $v->enum('balance_mode', ['cod', 'online']) : null;
        if ($plan === 'full' && isset($in['balance_mode']) && $in['balance_mode'] !== null) {
            $v->error('balance_mode', 'Only used with a partial advance.');
        }
        $accepted = $v->bool('accept_advance_policy');
        $notes = $v->text('notes', 500, false, true);
        $v->throwIfErrors();

        return Database::transaction(static function () use ($user, $addressId, $plan, $method, $balanceMode, $accepted, $notes, $idemKeyHash): int {
            $uid = (int) $user['id'];
            $u = Database::fetch('SELECT * FROM users WHERE id = ? FOR UPDATE', [$uid]);
            if (!$u || $u['status'] !== 'active') {
                throw ApiException::forbidden('Your account cannot place orders.');
            }
            $address = Address::get($uid, (int) $addressId);
            $q = self::buildQuote($u, ['pincode' => $address['pincode'], 'state_code' => $address['state_code']], [
                'payment_plan' => $plan, 'payment_method' => $method, 'balance_mode' => $balanceMode,
            ], true);
            $choice = PartialAdvance::assertChoice($q['options'], $plan, $method, $balanceMode, $accepted);
            $rateType = self::rateTypeFor($plan, $method, $balanceMode);
            $g = $q['gst'][$rateType];
            $s = $q['shipping'][$rateType];
            $final = $g['totals']['final'];
            $advance = $plan === 'partial_advance' ? Money::toPaise((string) $choice['advance_amount']) : 0;
            $seller = $q['seller'];

            $breakdown = Shipping::breakdown($s) + ['gst_mode' => $q['shipping_gst_mode']];
            $snapshot = Address::snapshot($address);
            $orderId = 0;
            $orderNumber = '';
            for ($try = 0; $try < 5; $try++) {
                $orderNumber = self::newOrderNumber();
                try {
                    $orderId = Database::insert(
                        'INSERT INTO orders (order_number, user_id, idempotency_key, subtotal, shipping_cost, shipping_gst_percent, shipping_taxable_amount, shipping_tax_amount,
                            shipping_cgst_amount, shipping_sgst_amount, shipping_igst_amount, shipping_hsn_code, taxable_amount, tax_amount, cgst_amount, sgst_amount, igst_amount,
                            final_amount, payment_plan, payment_method, balance_mode, advance_amount, order_status, payment_status,
                            total_weight_kg, volumetric_weight_kg, chargeable_weight_kg, shipping_rate_type, shipping_breakdown, shipping_address, shipping_pincode,
                            shipping_state_code, shipping_zone_id, shipping_zone_name, courier_name, notes,
                            seller_legal_name, seller_gstin, seller_state, seller_state_code, seller_address, place_of_supply, buyer_gstin, created_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'pending\', \'pending\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())',
                        [
                            $orderNumber, $uid, $idemKeyHash,
                            Money::toDecimal($g['totals']['subtotal']), Money::toDecimal($s['amount']), $g['shipping']['gst_percent'],
                            Money::toDecimal($g['shipping']['taxable']), Money::toDecimal($g['shipping']['tax']),
                            Money::toDecimal($g['shipping']['cgst']), Money::toDecimal($g['shipping']['sgst']), Money::toDecimal($g['shipping']['igst']),
                            $g['shipping']['hsn'],
                            Money::toDecimal($g['totals']['taxable']), Money::toDecimal($g['totals']['tax']),
                            Money::toDecimal($g['totals']['cgst']), Money::toDecimal($g['totals']['sgst']), Money::toDecimal($g['totals']['igst']),
                            Money::toDecimal($final), $plan, $method, $balanceMode, Money::toDecimal($advance),
                            Shipping::gramsToKgDecimal($s['actual_g']), Shipping::gramsToKgDecimal($s['volumetric_g']), Shipping::gramsToKgDecimal($s['chargeable_g']),
                            $rateType, json_encode($breakdown), json_encode($snapshot, JSON_UNESCAPED_UNICODE), $address['pincode'], $address['state_code'],
                            $s['zone_id'], $s['zone_name'], $s['courier_name'], $notes,
                            mb_substr((string) $seller['seller_legal_name'], 0, 190), $seller['seller_gstin'], $seller['seller_state'] ?: null,
                            $seller['seller_state_code'] ?: null, $seller['seller_address'] ?: null,
                            IndianStates::name($address['state_code']) . ' (' . $address['state_code'] . ')',
                            $address['gstin'],
                        ]
                    );
                    break;
                } catch (\PDOException $e) {
                    if (!Database::isDuplicateKey($e) || !str_contains($e->getMessage(), 'order_number') || $try === 4) {
                        if (Database::isDuplicateKey($e) && str_contains($e->getMessage(), 'idempotency')) {
                            throw ApiException::conflict('DUPLICATE_ORDER', 'This order was already placed.');
                        }
                        throw $e;
                    }
                }
            }

            $byId = [];
            foreach ($q['lines'] as $l) {
                $byId[(int) $l['product_id']] = $l;
            }
            foreach ($g['items'] as $line) {
                $p = $byId[$line['product_id']];
                Database::execute(
                    'INSERT INTO order_items (order_id, product_id, product_name, product_sku, product_unit, product_hsn_code, product_weight, product_length, product_width, product_height,
                        quantity, unit_price, gst_percent, taxable_amount, tax_amount, cgst_amount, sgst_amount, igst_amount, total, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())',
                    [
                        $orderId, $line['product_id'], $p['name'], $p['sku'], $p['unit_label'], $p['hsn_code'], $p['weight'], $p['length'], $p['width'], $p['height'],
                        $line['quantity'], Money::toDecimal($line['unit_price']), $line['gst_percent'],
                        Money::toDecimal($line['taxable']), Money::toDecimal($line['tax']), Money::toDecimal($line['cgst']), Money::toDecimal($line['sgst']), Money::toDecimal($line['igst']),
                        Money::toDecimal($line['gross']),
                    ]
                );
                $ok = Database::execute('UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?', [$line['quantity'], $line['product_id'], $line['quantity']]);
                if ($ok !== 1) {
                    throw ApiException::conflict('OUT_OF_STOCK', $p['name'] . ' just went out of stock.');
                }
            }
            Database::execute('DELETE FROM cart WHERE user_id = ?', [$uid]);

            // payment rows
            $rows = [];
            if ($plan === 'full') {
                $rows[] = ['purpose' => 'full', 'method' => $method === 'cod' ? 'cod_cash' : $method, 'amount' => $final];
            } else {
                $rows[] = ['purpose' => 'advance', 'method' => $method, 'amount' => $advance];
                $rows[] = ['purpose' => 'balance', 'method' => $balanceMode === 'cod' ? 'cod_cash' : null, 'amount' => $final - $advance];
            }
            foreach ($rows as $r) {
                $pid = Database::insert(
                    "INSERT INTO order_payments (order_id, user_id, purpose, method, amount, status, created_at) VALUES (?, ?, ?, ?, ?, 'awaiting_payment', UTC_TIMESTAMP())",
                    [$orderId, $uid, $r['purpose'], $r['method'], Money::toDecimal($r['amount'])]
                );
                if ($r['method'] === 'wallet') {
                    $tx = Wallet::post($uid, 'debit', $r['amount'], 'order_payment:' . $orderId . ':' . $r['purpose'], 'order_payment', 'Payment for order ' . $orderNumber . ($r['purpose'] === 'advance' ? ' (advance)' : ''), $orderId);
                    Database::execute("UPDATE order_payments SET status = 'verified', verified_at = UTC_TIMESTAMP(), wallet_transaction_id = ? WHERE id = ?", [$tx['id'], $pid]);
                }
            }

            $now = Time::nowDb();
            $first = $rows[0];
            if ($first['method'] === 'wallet') {
                // confirmed at placement
                $due = ($plan === 'partial_advance' && $balanceMode === 'online') ? Time::dbPlus('P' . PartialAdvance::config()['balance_due_days'] . 'D') : null;
                Database::execute(
                    "UPDATE orders SET order_status = 'confirmed', confirmed_at = ?, advance_paid_at = ?, paid_at = ?, payment_expires_at = NULL, balance_due_by = ? WHERE id = ?",
                    [$now, $plan === 'partial_advance' ? $now : null, $plan === 'full' ? $now : null, $due, $orderId]
                );
            } elseif ($first['method'] === 'cod_cash') {
                Database::execute("UPDATE orders SET order_status = 'confirmed', confirmed_at = ?, payment_expires_at = NULL WHERE id = ?", [$now, $orderId]);
            } else {
                Database::execute('UPDATE orders SET payment_expires_at = ? WHERE id = ?', [Time::dbPlus('PT' . max(1, Settings::int('unpaid_order_expiry_hours', 24)) . 'H'), $orderId]);
            }
            self::refreshPayment($orderId);
            self::log($orderId, 'order_status', null, 'pending', 'Order placed', 'customer');
            $order = self::row($orderId);
            if ($order['order_status'] === 'confirmed') {
                self::log($orderId, 'order_status', 'pending', 'confirmed', $first['method'] === 'wallet' ? 'Paid from wallet' : 'Cash on delivery order', 'system');
            }
            self::assertReconciled($orderId);
            Email::forOrder('order.placed', $order, 'order_placed');
            Email::notifyAdmin('order', $orderId, 'admin_new_order', ['order' => $order], 'order', $orderId);
            return $orderId;
        });
    }

    // =============================================================================================
    // Helpers
    // =============================================================================================

    public static function row(int $id): array
    {
        $o = Database::fetch('SELECT * FROM orders WHERE id = ?', [$id]);
        if (!$o) {
            throw ApiException::notFound('Order not found.');
        }
        return $o;
    }

    public static function items(int $orderId): array
    {
        return Database::fetchAll('SELECT * FROM order_items WHERE order_id = ? ORDER BY product_id, id', [$orderId]);
    }

    public static function payments(int $orderId): array
    {
        return Database::fetchAll("SELECT * FROM order_payments WHERE order_id = ? ORDER BY FIELD(purpose, 'full', 'advance', 'balance')", [$orderId]);
    }

    /**
     * Lock an existing order for an action: order -> user -> payment rows -> products (ascending id).
     * Optional row_version check (admin forms) -> 409 STALE_ORDER.
     *
     * @return array{0:array,1:array}
     */
    public static function lock(int $orderId, ?int $rowVersion = null, ?int $ownerId = null): array
    {
        $o = Database::fetch('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
        if (!$o || ($ownerId !== null && (int) $o['user_id'] !== $ownerId)) {
            throw ApiException::notFound('Order not found.');
        }
        if ($rowVersion !== null && (int) $o['row_version'] !== $rowVersion) {
            throw ApiException::conflict('STALE_ORDER', 'This order was changed by someone else. Reload the page and try again.');
        }
        Database::fetch('SELECT id FROM users WHERE id = ? FOR UPDATE', [(int) $o['user_id']]);
        $payments = Database::fetchAll('SELECT * FROM order_payments WHERE order_id = ? ORDER BY id FOR UPDATE', [$orderId]);
        $pids = Database::fetchColumn('SELECT DISTINCT product_id FROM order_items WHERE order_id = ? AND product_id IS NOT NULL ORDER BY product_id', [$orderId]);
        if ($pids) {
            Database::fetchAll('SELECT id FROM products WHERE id IN (' . Database::placeholders(count($pids)) . ') ORDER BY id FOR UPDATE', array_map('intval', $pids));
        }
        return [$o, $payments];
    }

    /** Bump row_version after a change (guarded by the version read under lock). */
    public static function bump(array $o): void
    {
        $n = Database::execute('UPDATE orders SET row_version = row_version + 1 WHERE id = ? AND row_version = ?', [(int) $o['id'], (int) $o['row_version']]);
        if ($n !== 1) {
            throw ApiException::conflict('STALE_ORDER', 'This order was changed by someone else. Reload the page and try again.');
        }
    }

    public static function log(int $orderId, string $type, ?string $old, string $new, ?string $reason, string $actor, ?array $admin = null, bool $manual = false): void
    {
        Database::execute(
            'INSERT INTO order_status_logs (order_id, admin_id, admin_name, actor, status_type, old_status, new_status, reason, is_manual_override, ip_address, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())',
            [
                $orderId, $admin ? (int) $admin['id'] : null, $admin ? mb_substr((string) $admin['name'], 0, 150) : null, $actor, $type,
                $old, $new, $reason, $manual ? 1 : 0, PHP_SAPI === 'cli' ? null : Request::clientIp(),
            ]
        );
    }

    /** First required payment row: 'full' or 'advance'. */
    public static function firstRequired(array $payments): ?array
    {
        foreach ($payments as $p) {
            if ($p['purpose'] === 'full' || $p['purpose'] === 'advance') {
                return $p;
            }
        }
        return null;
    }

    public static function paymentByPurpose(array $payments, string $purpose): ?array
    {
        foreach ($payments as $p) {
            if ($p['purpose'] === $purpose) {
                return $p;
            }
        }
        return null;
    }

    /** Section 11.6 - the only place payment_status is decided. */
    public static function computePaymentStatus(array $o, array $payments): string
    {
        $paid = Money::toPaise((string) $o['amount_paid']);
        $refunded = Money::toPaise((string) $o['amount_refunded']);
        $final = Money::toPaise((string) $o['final_amount']);
        if (in_array($o['order_status'], ['cancelled', 'returned'], true)) {
            if ($paid === 0) {
                return 'void';
            }
            if ($refunded === $paid) {
                return 'refunded';
            }
            return $refunded > 0 ? 'partially_refunded' : 'retained';
        }
        if ($paid >= $final && $final > 0) {
            return 'paid';
        }
        if ($paid > 0) {
            return 'partially_paid';
        }
        foreach ($payments as $p) {
            if ($p['status'] === 'proof_uploaded') {
                return 'proof_uploaded';
            }
        }
        $first = self::firstRequired($payments);
        if ($first && $first['status'] === 'rejected') {
            return 'failed';
        }
        return 'pending';
    }

    /** Recompute amount_paid (sum of verified rows) and payment_status in the current transaction. */
    public static function refreshPayment(int $orderId): void
    {
        $payments = Database::fetchAll('SELECT * FROM order_payments WHERE order_id = ?', [$orderId]);
        $paid = 0;
        foreach ($payments as $p) {
            if ($p['status'] === 'verified') {
                $paid += Money::toPaise($p['amount']);
            }
        }
        Database::execute('UPDATE orders SET amount_paid = ? WHERE id = ?', [Money::toDecimal($paid), $orderId]);
        $o = self::row($orderId);
        Database::execute('UPDATE orders SET payment_status = ? WHERE id = ?', [self::computePaymentStatus($o, $payments), $orderId]);
    }

    /** Reconciliation (exact to the paisa). Returns problems; empty = ok. */
    public static function reconcile(int $orderId): array
    {
        $o = self::row($orderId);
        $errors = Gst::reconcile($o, self::items($orderId));
        $sum = 0;
        $verified = 0;
        foreach (self::payments($orderId) as $p) {
            $sum += Money::toPaise($p['amount']);
            if ($p['status'] === 'verified') {
                $verified += Money::toPaise($p['amount']);
            }
        }
        if ($sum !== Money::toPaise($o['final_amount'])) {
            $errors[] = 'payment rows do not add up to final_amount';
        }
        if ($verified !== Money::toPaise($o['amount_paid'])) {
            $errors[] = 'amount_paid != sum of verified rows';
        }
        if ($o['payment_plan'] === 'partial_advance') {
            $adv = self::paymentByPurpose(self::payments($orderId), 'advance');
            if (!$adv || Money::toPaise($adv['amount']) !== Money::toPaise($o['advance_amount'])) {
                $errors[] = 'advance row != advance_amount';
            }
        }
        if (Money::toPaise($o['amount_refunded']) + Money::toPaise($o['rto_deduction_amount']) > Money::toPaise($o['amount_paid'])) {
            $errors[] = 'refund + deduction exceeds amount paid';
        }
        return $errors;
    }

    public static function assertReconciled(int $orderId): void
    {
        $e = self::reconcile($orderId);
        if ($e !== []) {
            throw new \RuntimeException('Order reconciliation failed: ' . implode('; ', $e));
        }
    }

    // =============================================================================================
    // Lifecycle (admin / customer / system)
    // =============================================================================================

    /** Allowed transitions and who may perform them. */
    public const TRANSITIONS = [
        'pending' => ['confirmed' => ['system', 'admin'], 'cancelled' => ['customer', 'admin', 'system']],
        'confirmed' => ['processing' => ['admin'], 'cancelled' => ['customer', 'admin']],
        'processing' => ['shipped' => ['admin'], 'cancelled' => ['admin']],
        'shipped' => ['delivered' => ['admin'], 'returned' => ['admin']],
    ];

    public static function assertTransition(string $from, string $to, string $actor): void
    {
        $allowed = self::TRANSITIONS[$from][$to] ?? null;
        if ($allowed === null || !in_array($actor, $allowed, true)) {
            throw ApiException::conflict('INVALID_TRANSITION', 'This order cannot be moved from ' . $from . ' to ' . $to . '.');
        }
    }

    /** Mark pending -> confirmed after the first required payment is verified (inside a transaction). */
    public static function confirmIfReady(int $orderId, string $actor, ?array $admin = null): bool
    {
        $o = self::row($orderId);
        if ($o['order_status'] !== 'pending') {
            return false;
        }
        $payments = self::payments($orderId);
        $first = self::firstRequired($payments);
        if (!$first || $first['status'] !== 'verified') {
            return false;
        }
        $now = Time::nowDb();
        $due = null;
        if ($o['payment_plan'] === 'partial_advance' && $o['balance_mode'] === 'online') {
            $due = Time::dbPlus('P' . PartialAdvance::config()['balance_due_days'] . 'D');
        }
        Database::execute(
            "UPDATE orders SET order_status = 'confirmed', confirmed_at = ?, payment_expires_at = NULL,
                advance_paid_at = CASE WHEN payment_plan = 'partial_advance' THEN COALESCE(advance_paid_at, ?) ELSE advance_paid_at END,
                paid_at = CASE WHEN payment_plan = 'full' THEN COALESCE(paid_at, ?) ELSE paid_at END,
                balance_due_by = COALESCE(balance_due_by, ?)
             WHERE id = ?",
            [$now, $now, $now, $due, $orderId]
        );
        self::log($orderId, 'order_status', 'pending', 'confirmed', 'Payment verified', $actor, $admin);
        self::refreshPayment($orderId);
        Email::forOrder('order.confirmed', self::row($orderId), 'order_confirmed');
        return true;
    }

    /** Admin: pending -> confirmed (only when the first required payment is verified). */
    public static function adminConfirm(array $admin, int $orderId, int $rowVersion): void
    {
        Database::transaction(static function () use ($admin, $orderId, $rowVersion): void {
            [$o, $payments] = self::lock($orderId, $rowVersion);
            self::assertTransition($o['order_status'], 'confirmed', 'admin');
            $first = self::firstRequired($payments);
            if (!$first || $first['status'] !== 'verified') {
                throw ApiException::conflict('PAYMENT_PENDING', 'Verify the first payment before confirming this order.');
            }
            self::bump($o);
            self::confirmIfReady($orderId, 'admin', $admin);
            Audit::log($admin, 'order.confirmed', 'order', $orderId, ['order_status' => $o['order_status']], ['order_status' => 'confirmed']);
        });
    }

    public static function markProcessing(array $admin, int $orderId, int $rowVersion): void
    {
        Database::transaction(static function () use ($admin, $orderId, $rowVersion): void {
            [$o] = self::lock($orderId, $rowVersion);
            self::assertTransition($o['order_status'], 'processing', 'admin');
            self::bump($o);
            Database::execute("UPDATE orders SET order_status = 'processing', processing_at = UTC_TIMESTAMP() WHERE id = ?", [$orderId]);
            self::log($orderId, 'order_status', $o['order_status'], 'processing', null, 'admin', $admin);
            Audit::log($admin, 'order.processing', 'order', $orderId, ['order_status' => $o['order_status']], ['order_status' => 'processing']);
        });
    }

    /** Is an e-way bill warning needed for this order value? */
    public static function needsEwayWarning(array $o): bool
    {
        $t = Settings::paise('eway_bill_threshold');
        return $t > 0 && Money::toPaise($o['final_amount']) > $t;
    }

    public static function ship(array $admin, int $orderId, int $rowVersion, string $courier, string $tracking, bool $ewayAck): string
    {
        $courier = Validator::cleanText($courier);
        $tracking = Validator::cleanText($tracking);
        $errors = [];
        if ($courier === '' || mb_strlen($courier) > 150) {
            $errors['courier_name'] = 'Courier name is required (max 150 characters).';
        }
        if ($tracking === '' || mb_strlen($tracking) > 150) {
            $errors['tracking_number'] = 'Tracking number is required (max 150 characters).';
        }
        if ($errors) {
            throw ApiException::validation($errors);
        }
        return Database::transaction(static function () use ($admin, $orderId, $rowVersion, $courier, $tracking, $ewayAck): string {
            [$o, $payments] = self::lock($orderId, $rowVersion);
            self::assertTransition($o['order_status'], 'shipped', 'admin');
            if ($o['payment_plan'] === 'full' && $o['payment_method'] !== 'cod' && Money::toPaise($o['amount_paid']) !== Money::toPaise($o['final_amount'])) {
                throw ApiException::conflict('PAYMENT_PENDING', 'This prepaid order is not fully paid yet.');
            }
            if ($o['payment_plan'] === 'partial_advance') {
                $adv = self::paymentByPurpose($payments, 'advance');
                if (!$adv || $adv['status'] !== 'verified') {
                    throw ApiException::conflict('PAYMENT_PENDING', 'The advance is not verified yet.');
                }
                if ($o['balance_mode'] === 'online') {
                    $bal = self::paymentByPurpose($payments, 'balance');
                    if (!$bal || $bal['status'] !== 'verified') {
                        throw ApiException::conflict('BALANCE_UNPAID', 'The balance must be paid and verified before dispatch.');
                    }
                }
            }
            if (self::needsEwayWarning($o) && !$ewayAck) {
                throw ApiException::unprocessable('EWAY_BILL_REQUIRED', 'This order is above the e-way bill threshold of ' . Money::format(Settings::paise('eway_bill_threshold')) . '. Generate the e-way bill and tick the confirmation box.', ['eway_ack' => 'Confirm that the e-way bill is ready.']);
            }
            $type = DocumentNumber::dispatchType($o['seller_gstin'], array_column(self::items($orderId), 'gst_percent'));
            $number = DocumentNumber::allocate($type);
            self::bump($o);
            Database::execute(
                "UPDATE orders SET order_status = 'shipped', shipped_at = UTC_TIMESTAMP(), courier_name = ?, tracking_number = ?, invoice_type = ?, invoice_number = ?, invoice_date = UTC_TIMESTAMP() WHERE id = ?",
                [$courier, $tracking, $type, $number, $orderId]
            );
            self::log($orderId, 'order_status', 'processing', 'shipped', $courier . ' / ' . $tracking, 'admin', $admin);
            self::log($orderId, 'document', null, $type, $number, 'system', $admin);
            Audit::log($admin, 'order.shipped', 'order', $orderId, ['order_status' => 'processing'], ['order_status' => 'shipped', 'invoice_number' => $number, 'courier' => $courier, 'tracking' => $tracking]);
            $codDue = 0;
            foreach ($payments as $p) {
                if ($p['method'] === 'cod_cash' && $p['status'] !== 'verified') {
                    $codDue += Money::toPaise($p['amount']);
                }
            }
            Email::forOrder('order.shipped', self::row($orderId), 'order_shipped', ['cod_due' => $codDue > 0 ? Money::toDecimal($codDue) : null]);
            return $number;
        });
    }

    public static function deliver(array $admin, int $orderId, int $rowVersion): void
    {
        Database::transaction(static function () use ($admin, $orderId, $rowVersion): void {
            [$o, $payments] = self::lock($orderId, $rowVersion);
            self::assertTransition($o['order_status'], 'delivered', 'admin');
            foreach ($payments as $p) {
                if ($p['method'] === 'cod_cash' && in_array($p['status'], ['awaiting_payment', 'proof_uploaded', 'rejected'], true)) {
                    Database::execute("UPDATE order_payments SET status = 'verified', verified_at = UTC_TIMESTAMP(), verified_by_admin_id = ? WHERE id = ?", [(int) $admin['id'], (int) $p['id']]);
                    self::log($orderId, 'payment', $p['status'], 'verified', ucfirst($p['purpose']) . ' collected in cash on delivery', 'admin', $admin);
                }
            }
            foreach (self::items($orderId) as $it) {
                if ($it['product_id'] !== null) {
                    Database::execute('UPDATE products SET sold_count = sold_count + ? WHERE id = ?', [(int) $it['quantity'], (int) $it['product_id']]);
                }
            }
            self::bump($o);
            Database::execute("UPDATE orders SET order_status = 'delivered', delivered_at = UTC_TIMESTAMP() WHERE id = ?", [$orderId]);
            self::refreshPayment($orderId);
            $o2 = self::row($orderId);
            if (Money::toPaise($o2['amount_paid']) === Money::toPaise($o2['final_amount']) && $o2['paid_at'] === null) {
                Database::execute('UPDATE orders SET paid_at = UTC_TIMESTAMP() WHERE id = ?', [$orderId]);
            }
            self::log($orderId, 'order_status', 'shipped', 'delivered', null, 'admin', $admin);
            Audit::log($admin, 'order.delivered', 'order', $orderId, ['order_status' => 'shipped'], ['order_status' => 'delivered']);
            self::assertReconciled($orderId);
            Email::forOrder('order.delivered', self::row($orderId), 'order_delivered');
        });
    }

    /** Restore stock once (stock_restored flag). */
    private static function restoreStock(array $o): void
    {
        if ((int) $o['stock_restored'] === 1) {
            return;
        }
        foreach (self::items((int) $o['id']) as $it) {
            if ($it['product_id'] !== null) {
                Database::execute('UPDATE products SET stock = stock + ? WHERE id = ?', [(int) $it['quantity'], (int) $it['product_id']]);
            }
        }
        Database::execute('UPDATE orders SET stock_restored = 1 WHERE id = ?', [(int) $o['id']]);
    }

    private static function cancelOpenRows(int $orderId, array $payments): void
    {
        foreach ($payments as $p) {
            if ($p['status'] !== 'verified' && $p['status'] !== 'cancelled') {
                Database::execute("UPDATE order_payments SET status = 'cancelled' WHERE id = ?", [(int) $p['id']]);
            }
        }
    }

    /** Refund amount to the wallet exactly once (operation key order_refund:{id}). */
    private static function refund(array $o, int $amount, string $description): int
    {
        if ($amount <= 0) {
            return 0;
        }
        $tx = Wallet::post((int) $o['user_id'], 'credit', $amount, 'order_refund:' . $o['id'], 'order_refund', $description, (int) $o['id']);
        if ($tx['created']) {
            Database::execute('UPDATE orders SET amount_refunded = ? WHERE id = ?', [Money::toDecimal($amount), (int) $o['id']]);
            self::log((int) $o['id'], 'wallet', null, 'refunded', Money::format($amount) . ' refunded to wallet', 'system');
        }
        return $amount;
    }

    /**
     * Cancel. Customer: pending/confirmed. Admin: pending/confirmed/processing (reason required).
     * System: pending (auto-expiry). Full amount_paid goes back to the wallet once.
     */
    public static function cancel(int $orderId, string $actor, ?string $reason, ?array $admin = null, ?int $rowVersion = null, ?int $ownerId = null): array
    {
        $reason = $reason !== null ? Validator::cleanText($reason, true) : null;
        if ($reason !== null && mb_strlen($reason) > 1000) {
            throw ApiException::validation(['reason' => 'Must be at most 1000 characters.']);
        }
        return Database::transaction(static function () use ($orderId, $actor, $reason, $admin, $rowVersion, $ownerId): array {
            [$o, $payments] = self::lock($orderId, $rowVersion, $ownerId);
            self::assertTransition($o['order_status'], 'cancelled', $actor);
            if ($actor === 'admin' && ($reason === null || mb_strlen($reason) < 5)) {
                throw ApiException::validation(['reason' => 'Enter a reason (at least 5 characters).']);
            }
            self::bump($o);
            $paid = Money::toPaise($o['amount_paid']);
            self::cancelOpenRows($orderId, $payments);
            Database::execute(
                "UPDATE orders SET order_status = 'cancelled', cancelled_at = UTC_TIMESTAMP(), cancelled_by = ?, cancel_reason = ?, payment_expires_at = NULL WHERE id = ?",
                [$actor, $reason, $orderId]
            );
            self::restoreStock($o);
            self::refund($o, $paid, 'Refund for cancelled order ' . $o['order_number']);
            self::refreshPayment($orderId);
            self::log($orderId, 'order_status', $o['order_status'], 'cancelled', $reason, $actor, $admin);
            if ($admin) {
                Audit::log($admin, 'order.cancelled', 'order', $orderId, ['order_status' => $o['order_status']], ['order_status' => 'cancelled', 'reason' => $reason, 'refund' => Money::toDecimal($paid)]);
            }
            self::assertReconciled($orderId);
            $o2 = self::row($orderId);
            Email::forOrder('order.cancelled', $o2, 'order_cancelled', ['reason' => $reason, 'refund' => Money::toDecimal($paid)]);
            return $o2;
        });
    }

    /** Maximum RTO deduction allowed for this order (section 11.8). */
    public static function maxRtoDeduction(array $o): int
    {
        if ($o['payment_plan'] !== 'partial_advance' || PartialAdvance::config()['rto_deduction'] !== 'shipping_cost') {
            return 0;
        }
        return min(Money::toPaise($o['amount_paid']), Money::toPaise($o['shipping_cost']));
    }

    /** shipped -> returned (RTO). */
    public static function markReturned(array $admin, int $orderId, int $rowVersion, bool $restock, int $deduction, string $reason): void
    {
        $reason = Validator::cleanText($reason, true);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 1000) {
            throw ApiException::validation(['reason' => 'Enter a reason (5 to 1000 characters).']);
        }
        if ($deduction < 0) {
            throw ApiException::validation(['deduction' => 'Invalid amount.']);
        }
        Database::transaction(static function () use ($admin, $orderId, $rowVersion, $restock, $deduction, $reason): void {
            [$o, $payments] = self::lock($orderId, $rowVersion);
            self::assertTransition($o['order_status'], 'returned', 'admin');
            $cap = self::maxRtoDeduction($o);
            if ($deduction > $cap) {
                throw ApiException::validation(['deduction' => 'The deduction can be at most ' . Money::format($cap) . '.'], 'The RTO deduction is above the allowed limit.');
            }
            self::bump($o);
            $paid = Money::toPaise($o['amount_paid']);
            self::cancelOpenRows($orderId, $payments);
            $creditNote = null;
            if ($o['invoice_number'] !== null) {
                $creditNote = DocumentNumber::allocate('credit_note');
            }
            Database::execute(
                "UPDATE orders SET order_status = 'returned', returned_at = UTC_TIMESTAMP(), rto_deduction_amount = ?, credit_note_number = ?, credit_note_date = CASE WHEN ? IS NULL THEN NULL ELSE UTC_TIMESTAMP() END, cancel_reason = ? WHERE id = ?",
                [Money::toDecimal($deduction), $creditNote, $creditNote, $reason, $orderId]
            );
            if ($restock) {
                self::restoreStock($o);
            }
            self::refund($o, $paid - $deduction, 'Refund for returned order ' . $o['order_number']);
            self::refreshPayment($orderId);
            self::log($orderId, 'order_status', 'shipped', 'returned', $reason . ($restock ? ' (restocked)' : ' (not restocked)'), 'admin', $admin);
            if ($creditNote) {
                self::log($orderId, 'document', null, 'credit_note', $creditNote, 'system', $admin);
            }
            Audit::log($admin, 'order.returned', 'order', $orderId, ['order_status' => 'shipped'], [
                'order_status' => 'returned', 'restock' => $restock, 'deduction' => Money::toDecimal($deduction), 'refund' => Money::toDecimal($paid - $deduction), 'credit_note' => $creditNote,
            ]);
            self::assertReconciled($orderId);
            Email::forOrder('order.returned', self::row($orderId), 'order_returned', ['refund' => Money::toDecimal($paid - $deduction), 'deduction' => Money::toDecimal($deduction)]);
        });
    }

    /** Section 12.4: change shipping before any payment is verified. */
    public static function overrideShipping(array $admin, int $orderId, int $rowVersion, int $newShipping, string $reason): void
    {
        $reason = Validator::cleanText($reason, true);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 1000) {
            throw ApiException::validation(['reason' => 'Enter a reason (5 to 1000 characters).']);
        }
        if ($newShipping < 0) {
            throw ApiException::validation(['shipping_cost' => 'Invalid amount.']);
        }
        Database::transaction(static function () use ($admin, $orderId, $rowVersion, $newShipping, $reason): void {
            [$o, $payments] = self::lock($orderId, $rowVersion);
            if (!in_array($o['order_status'], ['pending', 'confirmed', 'processing'], true)) {
                throw ApiException::conflict('INVALID_TRANSITION', 'Shipping can only be changed before dispatch.');
            }
            foreach ($payments as $p) {
                if ($p['status'] === 'verified') {
                    throw ApiException::conflict('PAYMENT_ALREADY_VERIFIED', 'Shipping cannot be changed after a payment has been verified.');
                }
            }
            $items = self::items($orderId);
            $gstItems = array_map(static fn($it) => [
                'product_id' => (int) $it['product_id'], 'unit_price' => Money::toPaise($it['unit_price']), 'quantity' => (int) $it['quantity'],
                'gst_percent' => (string) $it['gst_percent'], 'hsn' => $it['product_hsn_code'],
            ], $items);
            $gstActive = $o['seller_gstin'] !== null;
            $snap = json_decode((string) $o['shipping_breakdown'], true) ?: [];
            $mode = $snap['gst_mode'] ?? (Money::toPaise($o['shipping_gst_percent']) > 0 ? 'principal_rate' : 'none');
            $g = Gst::compute($gstItems, $newShipping, $gstActive, $o['seller_state_code'], $o['shipping_state_code'], $mode);
            $final = $g['totals']['final'];
            $adv = self::paymentByPurpose($payments, 'advance');
            if ($o['payment_plan'] === 'partial_advance') {
                $advance = Money::toPaise($adv['amount']);
                if ($final <= $advance) {
                    throw ApiException::validation(['shipping_cost' => 'The new total must stay above the advance of ' . Money::format($advance) . '.']);
                }
                $codMax = Settings::paise('cod_max_order_amount');
                if ($o['balance_mode'] === 'cod' && $codMax > 0 && $final - $advance > $codMax) {
                    throw ApiException::validation(['shipping_cost' => 'The new balance would exceed the cash-on-delivery limit of ' . Money::format($codMax) . '.']);
                }
                $target = self::paymentByPurpose($payments, 'balance');
                $targetAmount = $final - $advance;
            } else {
                $target = self::paymentByPurpose($payments, 'full');
                $targetAmount = $final;
            }
            self::bump($o);
            Database::execute('UPDATE order_payments SET amount = ? WHERE id = ?', [Money::toDecimal($targetAmount), (int) $target['id']]);
            Database::execute(
                'UPDATE orders SET shipping_cost = ?, shipping_gst_percent = ?, shipping_taxable_amount = ?, shipping_tax_amount = ?, shipping_cgst_amount = ?, shipping_sgst_amount = ?, shipping_igst_amount = ?,
                    shipping_hsn_code = ?, taxable_amount = ?, tax_amount = ?, cgst_amount = ?, sgst_amount = ?, igst_amount = ?, final_amount = ?, is_shipping_overridden = 1,
                    shipping_breakdown = JSON_SET(COALESCE(shipping_breakdown, \'{}\'), \'$.override\', JSON_OBJECT(\'previous\', ?, \'new\', ?, \'reason\', ?))
                 WHERE id = ?',
                [
                    Money::toDecimal($newShipping), $g['shipping']['gst_percent'], Money::toDecimal($g['shipping']['taxable']), Money::toDecimal($g['shipping']['tax']),
                    Money::toDecimal($g['shipping']['cgst']), Money::toDecimal($g['shipping']['sgst']), Money::toDecimal($g['shipping']['igst']), $g['shipping']['hsn'],
                    Money::toDecimal($g['totals']['taxable']), Money::toDecimal($g['totals']['tax']), Money::toDecimal($g['totals']['cgst']), Money::toDecimal($g['totals']['sgst']),
                    Money::toDecimal($g['totals']['igst']), Money::toDecimal($final), $o['shipping_cost'], Money::toDecimal($newShipping), $reason, $orderId,
                ]
            );
            // Item tax lines are recomputed too (odd-paisa alternation includes the shipping line last).
            foreach ($g['items'] as $line) {
                Database::execute(
                    'UPDATE order_items SET taxable_amount = ?, tax_amount = ?, cgst_amount = ?, sgst_amount = ?, igst_amount = ? WHERE order_id = ? AND product_id = ?',
                    [Money::toDecimal($line['taxable']), Money::toDecimal($line['tax']), Money::toDecimal($line['cgst']), Money::toDecimal($line['sgst']), Money::toDecimal($line['igst']), $orderId, $line['product_id']]
                );
            }
            self::refreshPayment($orderId);
            self::log($orderId, 'shipping', $o['shipping_cost'], Money::toDecimal($newShipping), $reason, 'admin', $admin, true);
            Audit::log($admin, 'order.shipping_override', 'order', $orderId, ['shipping_cost' => $o['shipping_cost'], 'final_amount' => $o['final_amount']], ['shipping_cost' => Money::toDecimal($newShipping), 'final_amount' => Money::toDecimal($final), 'reason' => $reason]);
            self::assertReconciled($orderId);
        });
    }

    public static function updateAdminNotes(array $admin, int $orderId, int $rowVersion, string $notes): void
    {
        $notes = Validator::cleanText($notes, true);
        if (mb_strlen($notes) > 5000) {
            throw ApiException::validation(['admin_notes' => 'Must be at most 5000 characters.']);
        }
        Database::transaction(static function () use ($admin, $orderId, $rowVersion, $notes): void {
            [$o] = self::lock($orderId, $rowVersion);
            self::bump($o);
            Database::execute('UPDATE orders SET admin_notes = ? WHERE id = ?', [$notes !== '' ? $notes : null, $orderId]);
            Audit::log($admin, 'order.notes', 'order', $orderId, ['admin_notes' => $o['admin_notes']], ['admin_notes' => $notes]);
        });
    }

    // =============================================================================================
    // Customer read model
    // =============================================================================================

    /** The row the customer should pay now (or null). */
    public static function actionablePayment(array $o, array $payments): ?array
    {
        if (in_array($o['order_status'], self::TERMINAL, true)) {
            return null;
        }
        foreach ($payments as $p) {
            if (in_array($p['purpose'], ['full', 'advance'], true) && in_array($p['status'], ['awaiting_payment', 'rejected', 'proof_uploaded'], true) && in_array($p['method'], ['upi', 'bank_transfer'], true)) {
                return $p;
            }
        }
        if ($o['payment_plan'] === 'partial_advance' && $o['balance_mode'] === 'online' && in_array($o['order_status'], ['confirmed', 'processing'], true)) {
            $b = self::paymentByPurpose($payments, 'balance');
            if ($b && $b['status'] !== 'verified' && $b['status'] !== 'cancelled') {
                return $b;
            }
        }
        return null;
    }

    public static function formatPayment(array $p): array
    {
        return [
            'id' => (int) $p['id'],
            'purpose' => $p['purpose'],
            'method' => $p['method'],
            'amount' => $p['amount'],
            'status' => $p['status'],
            'has_proof' => $p['proof_file'] !== null,
            'bank_reference' => $p['bank_reference'],
            'proof_uploaded_at' => Time::iso($p['proof_uploaded_at']),
            'reject_reason' => $p['status'] === 'rejected' ? $p['reject_reason'] : null,
            'rejected_at' => Time::iso($p['rejected_at']),
            'verified_at' => Time::iso($p['verified_at']),
            'receipt_number' => $p['receipt_number'],
            'receipt_url' => $p['receipt_number'] ? Url::to('user/receipt.php', ['payment_id' => $p['id']]) : null,
            'proof_url' => $p['proof_file'] ? Url::to('user/proof.php', ['payment_id' => $p['id']]) : null,
        ];
    }

    public static function formatForCustomer(array $o, bool $detail = true): array
    {
        $out = [
            'id' => (int) $o['id'],
            'order_number' => $o['order_number'],
            'order_status' => $o['order_status'],
            'payment_status' => $o['payment_status'],
            'payment_plan' => $o['payment_plan'],
            'payment_method' => $o['payment_method'],
            'balance_mode' => $o['balance_mode'],
            'final_amount' => $o['final_amount'],
            'amount_paid' => $o['amount_paid'],
            'amount_refunded' => $o['amount_refunded'],
            'created_at' => Time::iso($o['created_at']),
            'url' => Url::to('user/order.php', ['id' => $o['id']]),
        ];
        if (!$detail) {
            $out['item_count'] = (int) Database::fetchValue('SELECT COALESCE(SUM(quantity),0) FROM order_items WHERE order_id = ?', [(int) $o['id']]);
            return $out;
        }
        $payments = self::payments((int) $o['id']);
        $items = self::items((int) $o['id']);
        $act = self::actionablePayment($o, $payments);
        $out += [
            'row_version' => (int) $o['row_version'],
            'items' => array_map(static fn($it) => [
                'product_id' => $it['product_id'] !== null ? (int) $it['product_id'] : null, 'name' => $it['product_name'], 'sku' => $it['product_sku'],
                'unit_label' => $it['product_unit'], 'quantity' => (int) $it['quantity'], 'unit_price' => $it['unit_price'], 'gst_percent' => $it['gst_percent'],
                'taxable_amount' => $it['taxable_amount'], 'tax_amount' => $it['tax_amount'], 'cgst_amount' => $it['cgst_amount'], 'sgst_amount' => $it['sgst_amount'],
                'igst_amount' => $it['igst_amount'], 'total' => $it['total'],
            ], $items),
            'subtotal' => $o['subtotal'],
            'shipping_cost' => $o['shipping_cost'],
            'shipping_tax_amount' => $o['shipping_tax_amount'],
            'taxable_amount' => $o['taxable_amount'],
            'tax_amount' => $o['tax_amount'],
            'cgst_amount' => $o['cgst_amount'],
            'sgst_amount' => $o['sgst_amount'],
            'igst_amount' => $o['igst_amount'],
            'advance_amount' => $o['advance_amount'],
            'rto_deduction_amount' => $o['rto_deduction_amount'],
            'shipping_breakdown' => json_decode((string) $o['shipping_breakdown'], true),
            'shipping_address' => json_decode((string) $o['shipping_address'], true),
            'courier_name' => $o['order_status'] === 'shipped' || $o['order_status'] === 'delivered' ? $o['courier_name'] : null,
            'tracking_number' => $o['tracking_number'],
            'notes' => $o['notes'],
            'cancel_reason' => $o['cancel_reason'],
            'payment_expires_at' => Time::iso($o['payment_expires_at']),
            'balance_due_by' => Time::iso($o['balance_due_by']),
            'timeline' => [
                'placed' => Time::iso($o['created_at']), 'confirmed' => Time::iso($o['confirmed_at']), 'processing' => Time::iso($o['processing_at']),
                'shipped' => Time::iso($o['shipped_at']), 'delivered' => Time::iso($o['delivered_at']), 'returned' => Time::iso($o['returned_at']),
                'cancelled' => Time::iso($o['cancelled_at']), 'advance_paid' => Time::iso($o['advance_paid_at']), 'paid' => Time::iso($o['paid_at']),
            ],
            'payments' => array_map([self::class, 'formatPayment'], $payments),
            'amount_due_now' => $act ? $act['amount'] : '0.00',
            'actionable_payment' => $act ? self::formatPayment($act) : null,
            'payment_instructions' => $act && $act['method'] !== null ? Upi::instructions($act['method'], Money::toPaise($act['amount']), $o['order_number']) : null,
            'needs_balance_method' => $act !== null && $act['purpose'] === 'balance' && in_array($act['status'], ['awaiting_payment', 'rejected'], true),
            'can_cancel' => in_array($o['order_status'], ['pending', 'confirmed'], true),
            'invoice' => $o['invoice_number'] ? ['type' => $o['invoice_type'], 'label' => DocumentNumber::label($o['invoice_type']), 'number' => $o['invoice_number'], 'url' => Url::to('user/invoice.php', ['order_id' => $o['id']])] : null,
            'credit_note' => $o['credit_note_number'] ? ['number' => $o['credit_note_number'], 'url' => Url::to('user/credit-note.php', ['order_id' => $o['id']])] : null,
        ];
        return $out;
    }

    public static function listForCustomer(int $userId, int $page, int $size): array
    {
        $total = (int) Database::fetchValue('SELECT COUNT(*) FROM orders WHERE user_id = ?', [$userId]);
        $rows = Database::fetchAll('SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT ' . $size . ' OFFSET ' . (($page - 1) * $size), [$userId]);
        return [
            'items' => array_map(static fn($o) => self::formatForCustomer($o, false), $rows),
            'page' => $page, 'page_size' => $size, 'total' => $total, 'total_pages' => (int) ceil($total / max(1, $size)),
        ];
    }

    public static function getForCustomer(int $userId, int $orderId): array
    {
        $o = Database::fetch('SELECT * FROM orders WHERE id = ? AND user_id = ?', [$orderId, $userId]);
        if (!$o) {
            throw ApiException::notFound('Order not found.');
        }
        return self::formatForCustomer($o);
    }

    // =============================================================================================
    // Cron jobs
    // =============================================================================================

    /** Cancel pending orders whose first required payment is unpaid past payment_expires_at. */
    public static function expireUnpaid(): int
    {
        $ids = Database::fetchColumn("SELECT id FROM orders WHERE order_status = 'pending' AND payment_expires_at IS NOT NULL AND payment_expires_at < UTC_TIMESTAMP() ORDER BY id LIMIT 200");
        $n = 0;
        foreach ($ids as $id) {
            try {
                $done = Database::transaction(static function () use ($id): bool {
                    $o = Database::fetch('SELECT * FROM orders WHERE id = ? FOR UPDATE', [(int) $id]);
                    if (!$o || $o['order_status'] !== 'pending' || $o['payment_expires_at'] === null || $o['payment_expires_at'] >= Time::nowDb()) {
                        return false;
                    }
                    $first = self::firstRequired(self::payments((int) $id));
                    if (!$first || !in_array($first['status'], ['awaiting_payment', 'rejected'], true)) {
                        return false; // proof_uploaded orders are never auto-cancelled
                    }
                    self::cancel((int) $id, 'system', 'Payment not received in time');
                    return true;
                });
                $n += $done ? 1 : 0;
            } catch (\Throwable $e) {
                \ManasFresh\Core\Logger::error('auto-expiry failed', ['order_id' => $id, 'error' => $e->getMessage()]);
            }
        }
        return $n;
    }

    /** Balance reminders: 2 days before and on the due date (each once). */
    public static function balanceReminders(): int
    {
        $rows = Database::fetchAll(
            "SELECT o.*, p.amount AS balance_amount FROM orders o JOIN order_payments p ON p.order_id = o.id AND p.purpose = 'balance'
             WHERE o.payment_plan = 'partial_advance' AND o.balance_mode = 'online' AND o.order_status IN ('confirmed','processing')
               AND p.status IN ('awaiting_payment','rejected') AND o.balance_due_by IS NOT NULL AND o.balance_due_by <= ?",
            [Time::dbPlus('P2D')]
        );
        $n = 0;
        foreach ($rows as $o) {
            $kind = $o['balance_due_by'] <= Time::dbPlus('PT12H') ? 'due' : 'two_days';
            Email::forOrder('order.balance_reminder_' . $kind, $o, 'balance_reminder', ['amount' => $o['balance_amount'], 'due' => Time::display($o['balance_due_by'])]);
            $n++;
        }
        return $n;
    }
}
