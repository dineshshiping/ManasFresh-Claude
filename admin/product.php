<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Database;
use ManasFresh\Core\Request;
use ManasFresh\Core\Url;
use ManasFresh\Http\AdminPage;
use ManasFresh\Services\Catalog;
use ManasFresh\Services\Upload;

$admin = AdminPage::start();
$id = Request::getInt('id') ?: null;
$p = $id ? Database::fetch('SELECT * FROM products WHERE id = ?', [$id]) : null;
if ($id && !$p) {
    AdminPage::notFound('Product not found.');
}
if (Request::isPost()) {
    $action = Request::post('action', 'save');
    if ($action === 'delete') {
        AdminPage::action(static fn() => Catalog::deleteProduct($admin, (int) $id), 'Product deleted.', Url::to('admin/products.php'));
    }
    if ($action === 'stock') {
        AdminPage::action(static fn() => 'Stock is now ' . Catalog::adjustStock($admin, (int) $id, (int) Request::post('delta'), Request::post('reason')) . '.', 'Stock updated.');
    }
    $newId = null;
    AdminPage::action(static function () use ($admin, $id, $p, &$newId) {
        $images = $p ? (json_decode((string) $p['images'], true) ?: []) : [];
        $remove = array_filter((array) ($_POST['remove_images'] ?? []), 'is_string');
        $images = array_values(array_diff($images, $remove));
        $main = Request::post('main_image');
        if ($main !== '' && in_array($main, $images, true)) {
            $images = array_values(array_merge([$main], array_diff($images, [$main])));
        }
        $stored = [];
        try {
            $files = $_FILES['images'] ?? null;
            if (is_array($files) && is_array($files['name'] ?? null)) {
                foreach ($files['name'] as $i => $n) {
                    if ((int) $files['error'][$i] === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }
                    $_FILES['__img'] = ['name' => $n, 'type' => $files['type'][$i], 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]];
                    $f = Upload::fromRequest('__img');
                    $f['field'] = 'images';
                    $stored[] = Upload::storeImage($f, 'products');
                }
            }
            $all = array_merge($images, $stored);
            if (count($all) > 8) {
                throw ApiException::validation(['images' => 'A product can have at most 8 images.']);
            }
            $newId = Catalog::saveProduct($admin, $id, $_POST, $all);
        } catch (\Throwable $e) {
            foreach ($stored as $s) {
                Upload::deletePublic('products', $s);
            }
            throw $e;
        }
        foreach ($remove as $r) {
            Upload::deletePublic('products', $r);
        }
        if ($id === null) {
            \ManasFresh\Core\Session::flash('success', 'Product created.');
            AdminPage::redirect(Url::to('admin/product.php', ['id' => $newId]));
        }
        return 'Product saved.';
    }, 'Saved.', $id ? Url::to('admin/product.php', ['id' => $id]) : null);
}
AdminPage::render('product', [
    'p' => $p,
    'categories' => Catalog::categories(false),
    'ordered' => $id ? (bool) Database::fetchValue('SELECT 1 FROM order_items WHERE product_id = ? LIMIT 1', [$id]) : false,
], ['title' => $p ? 'Edit ' . $p['name'] : 'New product', 'active' => 'products']);
