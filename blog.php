<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

use ManasFresh\Core\Request;
use ManasFresh\Core\Url;
use ManasFresh\Http\Page;
use ManasFresh\Services\Content;

Page::start();
$slug = Request::get('slug');
$id = Request::getInt('id');
$row = $slug !== '' ? Content::post($slug) : ($id > 0 ? Content::post($id) : null);
if (!$row) {
    Page::notFound('This post does not exist.');
}
Content::countPostView((int) $row['id']);
$post = Content::formatPost($row, true);
Page::render('store/blog', ['post' => $post], [
    'title' => $post['title'], 'description' => $post['excerpt'], 'canonical' => Url::absolute('blog.php', ['slug' => $post['slug']]), 'page' => 'blog',
    'jsonld' => ['@context' => 'https://schema.org', '@type' => 'BlogPosting', 'headline' => $post['title'], 'datePublished' => $post['published_at']],
]);
