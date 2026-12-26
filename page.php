<?php
declare(strict_types=1);

/** Policy pages. Public and available during maintenance (privacy / account-deletion URLs). */

require __DIR__ . '/includes/bootstrap.php';

use ManasFresh\Core\Request;
use ManasFresh\Core\Url;
use ManasFresh\Http\Page;
use ManasFresh\Services\Content;

Page::start(['maintenance_exempt' => true]);
$page = Content::page(Request::get('slug'));
if (!$page) {
    Page::notFound();
}
Page::render('store/page', ['page' => $page], ['title' => $page['title'], 'canonical' => Url::absolute('page.php', ['slug' => $page['slug']]), 'page' => 'policy']);
