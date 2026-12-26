<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

use ManasFresh\Core\Request;
use ManasFresh\Core\Url;
use ManasFresh\Http\Page;
use ManasFresh\Services\Content;

Page::start();
$page = max(1, min(10000, Request::getInt('page', 1)));
Page::render('store/blogs', ['list' => Content::posts($page, 12)], [
    'title' => 'Blog', 'canonical' => Url::absolute('blogs.php', ['page' => $page > 1 ? $page : null]), 'page' => 'blogs',
]);
