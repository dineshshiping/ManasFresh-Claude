<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Database;
use ManasFresh\Core\Money;
use ManasFresh\Core\Url;

/** Signed-in customers only. Qty 1..min(stock, 50); at most 50 distinct products. */
final class Cart
{
    public const MAX_QTY = 50;
    public const MAX_LINES = 50;

    /**
     * Cart lines joined with products. With $lock the cart rows and then products are locked
     * (ascending product id) for order placement.
     */
    public static function lines(int $userId, bool $lock = false): array
    {
        if ($lock) {
            Database::fetchAll('SELECT id FROM cart WHERE user_id = ? ORDER BY product_id FOR UPDATE', [$userId]);
            $ids = Database::fetchColumn('SELECT product_id FROM cart WHERE user_id = ? ORDER BY product_id', [$userId]);
            if ($ids) {
                Database::fetchAll('SELECT id FROM products WHERE id IN (' . Database::placeholders(count($ids)) . ') ORDER BY id FOR UPDATE', array_map('intval', $ids));
            }
        }
        return Database::fetchAll(
            'SELECT c.product_id, c.quantity, p.sku, p.name, p.slug, p.unit_label, p.price, p.sale_price, p.stock, p.status,
                    p.weight, p.length, p.width, p.height, p.hsn_code, p.gst_percent, p.images
             FROM cart c JOIN products p ON p.id = c.product_id
             WHERE c.user_id = ? ORDER BY c.product_id',
            [$userId]
        );
    }

    public static function unitPrice(array $p): int
    {
        return $p['sale_price'] !== null ? Money::toPaise($p['sale_price']) : Money::toPaise($p['price']);
    }

    /** Problems that block checkout, keyed by product id. */
    public static function issues(array $lines): array
    {
        $issues = [];
        foreach ($lines as $l) {
            $pid = (string) $l['product_id'];
            if ($l['status'] !== 'active') {
                $issues[$pid] = $l['name'] . ' is no longer available. Please remove it.';
            } elseif ((int) $l['stock'] <= 0) {
                $issues[$pid] = $l['name'] . ' is out of stock. Please remove it.';
            } elseif ((int) $l['quantity'] > (int) $l['stock']) {
                $issues[$pid] = 'Only ' . (int) $l['stock'] . ' of ' . $l['name'] . ' left. Please reduce the quantity.';
            }
        }
        return $issues;
    }

    public static function summary(int $userId): array
    {
        $lines = self::lines($userId);
        $issues = self::issues($lines);
        $items = [];
        $subtotal = 0;
        foreach ($lines as $l) {
            $unit = self::unitPrice($l);
            $total = $unit * (int) $l['quantity'];
            $subtotal += $total;
            $imgs = json_decode((string) $l['images'], true) ?: [];
            $items[] = [
                'product_id' => (int) $l['product_id'],
                'name' => $l['name'],
                'slug' => $l['slug'],
                'sku' => $l['sku'],
                'unit_label' => $l['unit_label'],
                'image' => Url::upload('products', $imgs[0] ?? null),
                'url' => Url::to('product.php', ['slug' => $l['slug']]),
                'quantity' => (int) $l['quantity'],
                'max_quantity' => max(1, min((int) $l['stock'], self::MAX_QTY)),
                'unit_price' => Money::toDecimal($unit),
                'mrp' => $l['sale_price'] !== null ? $l['price'] : null,
                'line_total' => Money::toDecimal($total),
                'available' => !isset($issues[(string) $l['product_id']]),
                'issue' => $issues[(string) $l['product_id']] ?? null,
            ];
        }
        return [
            'items' => $items,
            'count' => array_sum(array_column($items, 'quantity')),
            'subtotal' => Money::toDecimal($subtotal),
            'can_checkout' => $items !== [] && $issues === [],
            'issues' => $issues,
        ];
    }

    private static function product(int $productId): array
    {
        $p = Database::fetch('SELECT id, name, stock, status FROM products WHERE id = ?', [$productId]);
        if (!$p || $p['status'] !== 'active') {
            throw ApiException::notFound('This product is not available.', 'PRODUCT_NOT_FOUND');
        }
        return $p;
    }

    public static function add(int $userId, int $productId, int $qty): array
    {
        if ($qty < 1 || $qty > self::MAX_QTY) {
            throw ApiException::validation(['quantity' => 'Quantity must be between 1 and ' . self::MAX_QTY . '.']);
        }
        Database::transaction(static function () use ($userId, $productId, $qty): void {
            Database::fetch('SELECT id FROM users WHERE id = ? FOR UPDATE', [$userId]);
            $p = self::product($productId);
            if ((int) $p['stock'] <= 0) {
                throw ApiException::unprocessable('OUT_OF_STOCK', $p['name'] . ' is out of stock.');
            }
            $existing = Database::fetch('SELECT quantity FROM cart WHERE user_id = ? AND product_id = ?', [$userId, $productId]);
            $max = min((int) $p['stock'], self::MAX_QTY);
            $new = ($existing ? (int) $existing['quantity'] : 0) + $qty;
            if ($new > $max) {
                throw ApiException::unprocessable('QUANTITY_LIMIT', 'You can add at most ' . $max . ' of this product.', ['quantity' => 'Maximum ' . $max . '.']);
            }
            if ($existing) {
                Database::execute('UPDATE cart SET quantity = ? WHERE user_id = ? AND product_id = ?', [$new, $userId, $productId]);
            } else {
                $count = (int) Database::fetchValue('SELECT COUNT(*) FROM cart WHERE user_id = ?', [$userId]);
                if ($count >= self::MAX_LINES) {
                    throw ApiException::unprocessable('CART_FULL', 'Your cart can hold at most ' . self::MAX_LINES . ' different products.');
                }
                Database::execute('INSERT INTO cart (user_id, product_id, quantity) VALUES (?, ?, ?)', [$userId, $productId, $new]);
            }
        });
        return self::summary($userId);
    }

    public static function update(int $userId, int $productId, int $qty): array
    {
        $row = Database::fetch('SELECT quantity FROM cart WHERE user_id = ? AND product_id = ?', [$userId, $productId]);
        if (!$row) {
            throw ApiException::notFound('This product is not in your cart.');
        }
        $p = Database::fetch('SELECT name, stock, status FROM products WHERE id = ?', [$productId]);
        $max = $p ? max(1, min((int) $p['stock'], self::MAX_QTY)) : 1;
        if ($qty < 1 || $qty > $max) {
            throw ApiException::validation(['quantity' => 'Quantity must be between 1 and ' . $max . '.']);
        }
        Database::execute('UPDATE cart SET quantity = ? WHERE user_id = ? AND product_id = ?', [$qty, $userId, $productId]);
        return self::summary($userId);
    }

    public static function remove(int $userId, int $productId): array
    {
        Database::execute('DELETE FROM cart WHERE user_id = ? AND product_id = ?', [$userId, $productId]);
        return self::summary($userId);
    }

    public static function count(int $userId): int
    {
        return (int) Database::fetchValue('SELECT COALESCE(SUM(quantity), 0) FROM cart WHERE user_id = ?', [$userId]);
    }
}
