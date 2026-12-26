<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Database;
use ManasFresh\Core\Money;
use ManasFresh\Core\Request;
use ManasFresh\Core\Session;
use ManasFresh\Core\Settings;
use ManasFresh\Core\Url;
use ManasFresh\Core\Validator;

/** Categories and products: public listing/search and admin management. */
final class Catalog
{
    public const SORTS = ['newest', 'price_asc', 'price_desc', 'name_asc', 'popular'];
    public const LIST_PARAMS = ['q', 'category', 'min_price', 'max_price', 'in_stock', 'sort', 'page', 'page_size', 'featured'];

    // ---- categories -------------------------------------------------------------------------------

    public static function categories(bool $activeOnly = true): array
    {
        $rows = Database::fetchAll(
            'SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.status = \'active\') AS product_count
             FROM categories c ' . ($activeOnly ? "WHERE c.status = 'active' " : '') . 'ORDER BY c.display_order, c.name, c.id'
        );
        return $rows;
    }

    public static function formatCategory(array $c): array
    {
        return [
            'id' => (int) $c['id'],
            'parent_id' => $c['parent_id'] !== null ? (int) $c['parent_id'] : null,
            'name' => $c['name'],
            'slug' => $c['slug'],
            'description' => $c['description'],
            'image' => $c['image'] ? Url::upload('categories', $c['image']) : null,
            'product_count' => isset($c['product_count']) ? (int) $c['product_count'] : null,
            'url' => Url::to('products.php', ['category' => $c['slug']]),
        ];
    }

    public static function categoryBySlugOrId(string $v): ?array
    {
        if (ctype_digit($v)) {
            return Database::fetch("SELECT * FROM categories WHERE id = ? AND status = 'active'", [(int) $v]);
        }
        return Database::fetch("SELECT * FROM categories WHERE slug = ? AND status = 'active'", [$v]);
    }

    // ---- products ---------------------------------------------------------------------------------

    public static function formatProduct(array $p, bool $detail = false): array
    {
        $imgs = json_decode((string) $p['images'], true) ?: [];
        $effective = $p['sale_price'] !== null ? $p['sale_price'] : $p['price'];
        $low = Settings::int('low_stock_threshold', 5);
        $out = [
            'id' => (int) $p['id'],
            'sku' => $p['sku'],
            'name' => $p['name'],
            'slug' => $p['slug'],
            'unit_label' => $p['unit_label'],
            'short_description' => $p['short_description'],
            'price' => $p['price'],
            'sale_price' => $p['sale_price'],
            'effective_price' => $effective,
            'discount_percent' => $p['sale_price'] !== null && Money::toPaise($p['price']) > 0
                ? (int) floor((Money::toPaise($p['price']) - Money::toPaise($p['sale_price'])) * 100 / Money::toPaise($p['price'])) : 0,
            'in_stock' => (int) $p['stock'] > 0,
            'low_stock' => (int) $p['stock'] > 0 && (int) $p['stock'] <= $low,
            'stock' => (int) $p['stock'] <= $low ? (int) $p['stock'] : null,
            'max_quantity' => max(0, min((int) $p['stock'], Cart::MAX_QTY)),
            'image' => Url::upload('products', $imgs[0] ?? null),
            'category_id' => $p['category_id'] !== null ? (int) $p['category_id'] : null,
            'is_featured' => (bool) $p['is_featured'],
            'url' => Url::to('product.php', ['slug' => $p['slug']]),
        ];
        if ($detail) {
            $out['description'] = $p['description'];
            $out['images'] = array_map(static fn($i) => Url::upload('products', $i), $imgs);
            $out['gst_percent'] = $p['gst_percent'];
            $out['hsn_code'] = $p['hsn_code'];
            $out['weight_kg'] = $p['weight'];
            $out['category'] = isset($p['category_name']) ? ['name' => $p['category_name'], 'slug' => $p['category_slug']] : null;
        }
        return $out;
    }

    /** Validate public list query. Throws 422 for unknown params and bad values. */
    public static function parseListQuery(array $q): array
    {
        Validator::assertAllowedKeys($q, self::LIST_PARAMS);
        $v = new Validator($q);
        $f = [];
        $f['q'] = $v->text('q', 100);
        $f['category'] = null;
        if (isset($q['category']) && $q['category'] !== '') {
            $c = is_string($q['category']) ? self::categoryBySlugOrId($q['category']) : null;
            if (!$c) {
                $v->error('category', 'Unknown category.');
            } else {
                $f['category'] = $c;
            }
        }
        $f['min_price'] = isset($q['min_price']) && $q['min_price'] !== '' ? $v->money('min_price', true, true) : null;
        $f['max_price'] = isset($q['max_price']) && $q['max_price'] !== '' ? $v->money('max_price', true, true) : null;
        if ($f['min_price'] !== null && $f['max_price'] !== null && $f['min_price'] > $f['max_price']) {
            $v->error('max_price', 'Maximum price must be greater than the minimum price.');
        }
        $f['in_stock'] = $v->bool('in_stock');
        $f['featured'] = $v->bool('featured');
        $f['sort'] = $v->enum('sort', self::SORTS, false) ?? 'newest';
        $f['page'] = $v->int('page', 1, 100000, false) ?? 1;
        $f['page_size'] = $v->int('page_size', 1, 100, false) ?? 20;
        $v->throwIfErrors('Some filters are not valid.');
        return $f;
    }

    public static function listProducts(array $f): array
    {
        $where = ["p.status = 'active'"];
        $params = [];
        if ($f['q']) {
            $terms = preg_split('/\s+/', preg_replace('/[+\-<>()~*"@]+/', ' ', $f['q']));
            $bool = implode(' ', array_map(static fn($t) => '+' . $t . '*', array_filter($terms, static fn($t) => mb_strlen($t) >= 2)));
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            if ($bool !== '') {
                $where[] = '(MATCH(p.name, p.short_description) AGAINST (? IN BOOLEAN MODE) OR p.name LIKE ? OR p.sku LIKE ? OR p.short_description LIKE ?)';
                array_push($params, $bool, $like, $like, $like);
            } else {
                $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR p.short_description LIKE ?)';
                array_push($params, $like, $like, $like);
            }
        }
        if ($f['category']) {
            $ids = array_map('intval', Database::fetchColumn("SELECT id FROM categories WHERE (id = ? OR parent_id = ?) AND status = 'active'", [(int) $f['category']['id'], (int) $f['category']['id']]));
            $where[] = 'p.category_id IN (' . Database::placeholders(count($ids)) . ')';
            array_push($params, ...$ids);
        }
        if ($f['min_price'] !== null) {
            $where[] = 'COALESCE(p.sale_price, p.price) >= ?';
            $params[] = Money::toDecimal($f['min_price']);
        }
        if ($f['max_price'] !== null) {
            $where[] = 'COALESCE(p.sale_price, p.price) <= ?';
            $params[] = Money::toDecimal($f['max_price']);
        }
        if ($f['in_stock']) {
            $where[] = 'p.stock > 0';
        }
        if (!empty($f['featured'])) {
            $where[] = 'p.is_featured = 1';
        }
        $order = match ($f['sort']) {
            'price_asc' => 'COALESCE(p.sale_price, p.price) ASC, p.id ASC',
            'price_desc' => 'COALESCE(p.sale_price, p.price) DESC, p.id DESC',
            'name_asc' => 'p.name ASC, p.id ASC',
            'popular' => 'p.sold_count DESC, p.views DESC, p.id DESC',
            default => 'p.created_at DESC, p.id DESC',
        };
        $sqlWhere = implode(' AND ', $where);
        $total = (int) Database::fetchValue("SELECT COUNT(*) FROM products p WHERE {$sqlWhere}", $params);
        $size = (int) $f['page_size'];
        $page = (int) $f['page'];
        $rows = Database::fetchAll("SELECT p.* FROM products p WHERE {$sqlWhere} ORDER BY {$order} LIMIT {$size} OFFSET " . (($page - 1) * $size), $params);
        return [
            'items' => array_map([self::class, 'formatProduct'], $rows),
            'page' => $page,
            'page_size' => $size,
            'total' => $total,
            'total_pages' => (int) ceil($total / max(1, $size)),
        ];
    }

    public static function product(int|string $idOrSlug): ?array
    {
        $col = is_int($idOrSlug) ? 'p.id' : 'p.slug';
        return Database::fetch(
            "SELECT p.*, c.name AS category_name, c.slug AS category_slug FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE {$col} = ? AND p.status = 'active'",
            [$idOrSlug]
        );
    }

    /** +1 view once per session, ignoring bots. */
    public static function countView(int $productId): void
    {
        if (Request::isBot()) {
            return;
        }
        $seen = Session::get('viewed', []);
        if (!is_array($seen)) {
            $seen = [];
        }
        if (in_array($productId, $seen, true)) {
            return;
        }
        $seen[] = $productId;
        Session::set('viewed', array_slice($seen, -200));
        Database::execute('UPDATE products SET views = views + 1 WHERE id = ?', [$productId]);
    }

    public static function related(array $p, int $limit = 4): array
    {
        if ($p['category_id'] === null) {
            return [];
        }
        $rows = Database::fetchAll("SELECT * FROM products WHERE status = 'active' AND category_id = ? AND id <> ? ORDER BY sold_count DESC, id DESC LIMIT " . $limit, [(int) $p['category_id'], (int) $p['id']]);
        return array_map([self::class, 'formatProduct'], $rows);
    }

    // ---- admin --------------------------------------------------------------------------------------

    public static function slugify(string $s): string
    {
        $s = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-'));
        return $s !== '' ? substr($s, 0, 180) : 'item-' . bin2hex(random_bytes(3));
    }

    /** Validate admin product data. Returns normalised row values. */
    public static function validateProduct(array $d, ?int $id = null): array
    {
        $v = new Validator($d);
        $out = [];
        $out['name'] = $v->text('name', 190, true);
        $sku = strtoupper(trim((string) ($d['sku'] ?? '')));
        if (!preg_match('/^[A-Z0-9._\-]{1,80}$/', $sku)) {
            $v->error('sku', 'SKU: 1-80 characters (A-Z, 0-9, . _ -).');
        } elseif (Database::fetchValue('SELECT id FROM products WHERE sku = ? AND id <> ?', [$sku, $id ?? 0])) {
            $v->error('sku', 'This SKU is already used.');
        }
        $out['sku'] = $sku;
        $slug = trim((string) ($d['slug'] ?? '')) ?: self::slugify((string) $out['name']);
        if (!Validator::isSlug($slug)) {
            $v->error('slug', 'Slug: lowercase letters, digits and dashes.');
        } elseif (Database::fetchValue('SELECT id FROM products WHERE slug = ? AND id <> ?', [$slug, $id ?? 0])) {
            $v->error('slug', 'This slug is already used.');
        }
        $out['slug'] = $slug;
        $cat = $d['category_id'] ?? '';
        $out['category_id'] = $cat === '' || $cat === null ? null : (int) $cat;
        if ($out['category_id'] !== null && !Database::fetchValue('SELECT id FROM categories WHERE id = ?', [$out['category_id']])) {
            $v->error('category_id', 'Unknown category.');
        }
        $out['unit_label'] = $v->text('unit_label', 40);
        $out['short_description'] = $v->text('short_description', 500);
        $out['description'] = HtmlSanitizer::clean((string) ($d['description'] ?? ''));
        $price = $v->money('price', true, true);
        $sale = isset($d['sale_price']) && trim((string) $d['sale_price']) !== '' ? $v->money('sale_price', true, true) : null;
        if ($price !== null && $sale !== null) {
            if ($sale === $price) {
                $sale = null;
            } elseif ($sale <= 0 || $sale > $price) {
                $v->error('sale_price', 'Sale price must be above 0 and below the price.');
            }
        }
        $out['price'] = $price !== null ? Money::toDecimal($price) : '0.00';
        $out['sale_price'] = $sale !== null ? Money::toDecimal($sale) : null;
        $out['stock'] = $v->int('stock', 0, 1000000) ?? 0;
        $out['status'] = $v->enum('status', ['active', 'inactive', 'draft']) ?? 'draft';
        $out['is_featured'] = $v->bool('is_featured') ? 1 : 0;
        foreach (['weight' => [3, 'kg'], 'length' => [2, 'cm'], 'width' => [2, 'cm'], 'height' => [2, 'cm']] as $f => [$dec, $unit]) {
            $raw = trim((string) ($d[$f] ?? '0'));
            if ($raw === '') {
                $raw = '0';
            }
            if (!preg_match('/^\d{1,7}(\.\d{1,' . $dec . '})?$/', $raw)) {
                $v->error($f, "Enter a number in {$unit} (up to {$dec} decimals).");
                $out[$f] = '0';
                continue;
            }
            $out[$f] = $raw;
            $isZero = (float) $raw <= 0;
            if ($f !== 'weight' && (float) $raw > 1000) {
                $v->error($f, 'Maximum 1000 cm.');
            }
            if ($f === 'weight' && (float) $raw > 1000) {
                $v->error($f, 'Maximum 1000 kg.');
            }
            if ($out['status'] === 'active' && $isZero) {
                $v->error($f, 'Required (> 0) for an active product.');
            }
        }
        $hsn = trim((string) ($d['hsn_code'] ?? ''));
        if ($hsn !== '' && !Validator::isHsn($hsn)) {
            $v->error('hsn_code', 'HSN must be 4, 6 or 8 digits.');
        }
        $out['hsn_code'] = $hsn !== '' ? $hsn : null;
        $gst = Validator::gstPercent((string) ($d['gst_percent'] ?? '0'));
        if ($gst === null) {
            $v->error('gst_percent', 'GST must be one of 0, 0.25, 3, 5, 12, 18, 28, 40.');
        }
        $out['gst_percent'] = $gst ?? '0.00';
        $v->throwIfErrors();
        return $out;
    }

    public static function saveProduct(array $admin, ?int $id, array $data, array $images): int
    {
        $vals = self::validateProduct($data, $id);
        if (count($images) > 8) {
            throw ApiException::validation(['images' => 'At most 8 images.']);
        }
        $vals['images'] = json_encode(array_values($images));
        if ($id !== null) {
            unset($vals['stock']); // stock changes only through adjustStock() (audited) and orders
        }
        return Database::transaction(static function () use ($admin, $id, $vals): int {
            $cols = array_keys($vals);
            if ($id === null) {
                $newId = Database::insert('INSERT INTO products (' . implode(', ', $cols) . ') VALUES (' . Database::placeholders(count($cols)) . ')', array_values($vals));
                Audit::log($admin, 'product.created', 'product', $newId, null, $vals);
                return $newId;
            }
            $before = Database::fetch('SELECT * FROM products WHERE id = ? FOR UPDATE', [$id]);
            if (!$before) {
                throw ApiException::notFound('Product not found.');
            }
            Database::execute('UPDATE products SET ' . implode(', ', array_map(static fn($c) => "{$c} = ?", $cols)) . ' WHERE id = ?', [...array_values($vals), $id]);
            Audit::log($admin, 'product.updated', 'product', $id, array_intersect_key($before, $vals), $vals);
            return $id;
        });
    }

    public static function deleteProduct(array $admin, int $id): void
    {
        Database::transaction(static function () use ($admin, $id): void {
            $p = Database::fetch('SELECT * FROM products WHERE id = ? FOR UPDATE', [$id]);
            if (!$p) {
                throw ApiException::notFound('Product not found.');
            }
            if (Database::fetchValue('SELECT 1 FROM order_items WHERE product_id = ? LIMIT 1', [$id])) {
                throw ApiException::conflict('PRODUCT_HAS_ORDERS', 'This product has been ordered and cannot be deleted. Mark it inactive instead.');
            }
            Database::execute('DELETE FROM products WHERE id = ?', [$id]);
            Audit::log($admin, 'product.deleted', 'product', $id, $p, null);
            Database::afterCommit(static function () use ($p): void {
                foreach (json_decode((string) $p['images'], true) ?: [] as $img) {
                    Upload::deletePublic('products', $img);
                }
            });
        });
    }

    public static function adjustStock(array $admin, int $id, int $delta, string $reason): int
    {
        $reason = Validator::cleanText($reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 255) {
            throw ApiException::validation(['reason' => 'Enter a reason (3 to 255 characters).']);
        }
        return Database::transaction(static function () use ($admin, $id, $delta, $reason): int {
            $p = Database::fetch('SELECT id, stock FROM products WHERE id = ? FOR UPDATE', [$id]);
            if (!$p) {
                throw ApiException::notFound('Product not found.');
            }
            $new = (int) $p['stock'] + $delta;
            if ($new < 0 || $new > 1000000) {
                throw ApiException::validation(['delta' => 'Stock cannot go below 0.']);
            }
            Database::execute('UPDATE products SET stock = ? WHERE id = ?', [$new, $id]);
            Audit::log($admin, 'product.stock_adjusted', 'product', $id, ['stock' => (int) $p['stock']], ['stock' => $new, 'delta' => $delta, 'reason' => $reason]);
            return $new;
        });
    }

    public static function saveCategory(array $admin, ?int $id, array $d, ?string $image): int
    {
        $v = new Validator($d);
        $name = $v->text('name', 150, true);
        $slug = trim((string) ($d['slug'] ?? '')) ?: self::slugify((string) $name);
        if (!Validator::isSlug($slug)) {
            $v->error('slug', 'Slug: lowercase letters, digits and dashes.');
        } elseif (Database::fetchValue('SELECT id FROM categories WHERE slug = ? AND id <> ?', [$slug, $id ?? 0])) {
            $v->error('slug', 'This slug is already used.');
        }
        $parent = ($d['parent_id'] ?? '') === '' ? null : (int) $d['parent_id'];
        if ($parent !== null) {
            $pr = Database::fetch('SELECT id, parent_id FROM categories WHERE id = ?', [$parent]);
            if (!$pr || $pr['parent_id'] !== null || $parent === $id) {
                $v->error('parent_id', 'Parent must be a top-level category (one level only).');
            } elseif ($id !== null && Database::fetchValue('SELECT 1 FROM categories WHERE parent_id = ? LIMIT 1', [$id])) {
                $v->error('parent_id', 'This category has sub-categories, so it must stay top-level.');
            }
        }
        $desc = $v->text('description', 2000, false, true);
        $order = $v->int('display_order', 0, 100000, false) ?? 0;
        $status = $v->enum('status', ['active', 'inactive']) ?? 'active';
        $v->throwIfErrors();
        $vals = ['parent_id' => $parent, 'name' => $name, 'slug' => $slug, 'description' => $desc, 'display_order' => $order, 'status' => $status];
        if ($image !== null) {
            $vals['image'] = $image;
        }
        return Database::transaction(static function () use ($admin, $id, $vals): int {
            $cols = array_keys($vals);
            if ($id === null) {
                $nid = Database::insert('INSERT INTO categories (' . implode(', ', $cols) . ') VALUES (' . Database::placeholders(count($cols)) . ')', array_values($vals));
                Audit::log($admin, 'category.created', 'category', $nid, null, $vals);
                return $nid;
            }
            $before = Database::fetch('SELECT * FROM categories WHERE id = ?', [$id]);
            Database::execute('UPDATE categories SET ' . implode(', ', array_map(static fn($c) => "{$c} = ?", $cols)) . ' WHERE id = ?', [...array_values($vals), $id]);
            Audit::log($admin, 'category.updated', 'category', $id, $before, $vals);
            return $id;
        });
    }

    public static function deleteCategory(array $admin, int $id): void
    {
        Database::transaction(static function () use ($admin, $id): void {
            $c = Database::fetch('SELECT * FROM categories WHERE id = ? FOR UPDATE', [$id]);
            if (!$c) {
                throw ApiException::notFound('Category not found.');
            }
            if (Database::fetchValue('SELECT 1 FROM products WHERE category_id = ? LIMIT 1', [$id])) {
                throw ApiException::conflict('CATEGORY_HAS_PRODUCTS', 'This category has products. Move them first.');
            }
            if (Database::fetchValue('SELECT 1 FROM categories WHERE parent_id = ? LIMIT 1', [$id])) {
                throw ApiException::conflict('CATEGORY_HAS_CHILDREN', 'This category has sub-categories. Move them first.');
            }
            Database::execute('DELETE FROM categories WHERE id = ?', [$id]);
            Audit::log($admin, 'category.deleted', 'category', $id, $c, null);
        });
    }

    public static function lowStock(int $limit = 20): array
    {
        return Database::fetchAll("SELECT id, name, sku, stock FROM products WHERE status = 'active' AND stock <= ? ORDER BY stock, id LIMIT " . $limit, [Settings::int('low_stock_threshold', 5)]);
    }
}
