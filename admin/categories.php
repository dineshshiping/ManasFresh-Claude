<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Database;
use ManasFresh\Core\Request;
use ManasFresh\Http\AdminPage;
use ManasFresh\Services\Catalog;
use ManasFresh\Services\Upload;

$admin = AdminPage::start();
if (Request::isPost()) {
    $id = Request::postInt('id') ?: null;
    if (Request::post('action') === 'delete') {
        AdminPage::action(static fn() => Catalog::deleteCategory($admin, (int) $id), 'Category deleted.');
    }
    AdminPage::action(static function () use ($admin, $id) {
        $img = null;
        $f = Upload::fromRequest('image', false);
        if ($f) {
            $img = Upload::storeImage($f, 'categories');
        }
        $old = $id ? Database::fetchValue('SELECT image FROM categories WHERE id = ?', [$id]) : null;
        try {
            Catalog::saveCategory($admin, $id, $_POST, $img);
        } catch (\Throwable $e) {
            if ($img) {
                Upload::deletePublic('categories', $img);
            }
            throw $e;
        }
        if ($img && $old) {
            Upload::deletePublic('categories', (string) $old);
        }
    }, 'Category saved.');
}
$edit = Request::getInt('edit') ? Database::fetch('SELECT * FROM categories WHERE id = ?', [Request::getInt('edit')]) : null;
AdminPage::render('categories', ['rows' => Catalog::categories(false), 'edit' => $edit], ['title' => 'Categories', 'active' => 'categories']);
