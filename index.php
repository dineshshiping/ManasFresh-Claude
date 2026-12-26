<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

use ManasFresh\Core\Settings;
use ManasFresh\Core\Url;
use ManasFresh\Http\Page;
use ManasFresh\Services\Catalog;
use ManasFresh\Services\Content;

Page::start();
Page::render('store/home', [
    'slides' => Content::slides(),
    'featured' => Catalog::listProducts(Catalog::parseListQuery(['featured' => '1', 'page_size' => '8']))['items']
        ?: Catalog::listProducts(Catalog::parseListQuery(['sort' => 'popular', 'page_size' => '8']))['items'],
    'categories' => array_map([Catalog::class, 'formatCategory'], Catalog::categories()),
    'posts' => Content::posts(1, 3)['items'],
    'siteName' => Settings::str('site_name', 'ManasFresh'),
    'tagline' => Settings::str('site_tagline'),
], [
    'description' => Settings::str('site_tagline'),
    'canonical' => Url::absolute(''),
    'page' => 'home',
    'jsonld' => ['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => Settings::str('site_name'), 'url' => Url::absolute('')],
]);
