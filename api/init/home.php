<?php
declare(strict_types=1);

/** GET: hero slides, featured products, categories, latest blog posts. */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Catalog;
use ManasFresh\Services\Content;

Api::run(['methods' => ['GET']], static function (ApiContext $c): array {
    $c->query([]);
    $featured = Catalog::listProducts(Catalog::parseListQuery(['featured' => '1', 'page_size' => '8']));
    return [
        'slides' => Content::slides(),
        'featured_products' => $featured['items'],
        'categories' => array_map([Catalog::class, 'formatCategory'], Catalog::categories()),
        'latest_posts' => Content::posts(1, 3)['items'],
    ];
});
