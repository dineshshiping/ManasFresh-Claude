<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

use ManasFresh\Core\Url;
use ManasFresh\Http\Page;
use ManasFresh\Services\Content;

Page::start();
$about = Content::about();
Page::render('store/about', ['about' => $about], ['title' => $about['title'], 'canonical' => Url::absolute('about.php'), 'page' => 'about']);
