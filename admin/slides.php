<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Database;
use ManasFresh\Core\Request;
use ManasFresh\Http\AdminPage;
use ManasFresh\Services\Content;
use ManasFresh\Services\Upload;

$admin = AdminPage::start();
if (Request::isPost()) {
    $id = Request::postInt('id') ?: null;
    if (Request::post('action') === 'delete') {
        AdminPage::action(static fn() => Content::deleteSlide($admin, (int) $id), 'Slide deleted.');
    }
    AdminPage::action(static function () use ($admin, $id) {
        $f = Upload::fromRequest('image', false);
        $img = $f ? Upload::storeImage($f, 'slides') : null;
        try {
            Content::saveSlide($admin, $id, $_POST, $img);
        } catch (\Throwable $e) {
            if ($img) {
                Upload::deletePublic('slides', $img);
            }
            throw $e;
        }
    }, 'Slide saved.');
}
$edit = Request::getInt('edit') ? Database::fetch('SELECT * FROM hero_slides WHERE id = ?', [Request::getInt('edit')]) : null;
AdminPage::render('slides', ['rows' => Database::fetchAll('SELECT * FROM hero_slides ORDER BY display_order, id'), 'edit' => $edit], ['title' => 'Hero slides', 'active' => 'slides']);
