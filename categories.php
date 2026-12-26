<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

use ManasFresh\Core\Url;
use ManasFresh\Http\Page;
use ManasFresh\Services\Catalog;

Page::start();
Page::render('store/categories', ['categories' => array_map([Catalog::class, 'formatCategory'], Catalog::categories())], [
    'title' => 'Categories', 'canonical' => Url::absolute('categories.php'), 'page' => 'categories',
]);
