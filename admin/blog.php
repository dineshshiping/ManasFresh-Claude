<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';

use ManasFresh\Core\Database;
use ManasFresh\Core\Request;
use ManasFresh\Core\Url;
use ManasFresh\Http\AdminPage;
use ManasFresh\Services\Content;
use ManasFresh\Services\Upload;

$admin = AdminPage::start();
if (Request::isPost()) {
    $id = Request::postInt('id') ?: null;
    if (Request::post('action') === 'delete') {
        AdminPage::action(static fn() => Content::deletePost($admin, (int) $id), 'Post deleted.', Url::to('admin/blog.php'));
    }
    AdminPage::action(static function () use ($admin, $id) {
        $f = Upload::fromRequest('image', false);
        $img = $f ? Upload::storeImage($f, 'blog') : null;
        try {
            $nid = Content::savePost($admin, $id, $_POST, $img);
        } catch (\Throwable $e) {
            if ($img) {
                Upload::deletePublic('blog', $img);
            }
            throw $e;
        }
        \ManasFresh\Core\Session::flash('success', 'Post saved.');
        AdminPage::redirect(Url::to('admin/blog.php', ['edit' => $nid]));
    }, 'Post saved.');
}
$edit = Request::getInt('edit') ? Database::fetch('SELECT * FROM blog_posts WHERE id = ?', [Request::getInt('edit')]) : null;
$new = Request::get('new') === '1';
AdminPage::render('blog', ['rows' => Database::fetchAll('SELECT id, title, slug, status, published_at, views FROM blog_posts ORDER BY id DESC LIMIT 200'), 'edit' => $edit, 'showForm' => $edit || $new], ['title' => 'Blog', 'active' => 'blog']);
