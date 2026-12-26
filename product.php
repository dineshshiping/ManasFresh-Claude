<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

use ManasFresh\Core\Request;
use ManasFresh\Core\Settings;
use ManasFresh\Core\Url;
use ManasFresh\Http\Page;
use ManasFresh\Services\Catalog;

Page::start();
$slug = Request::get('slug');
$id = Request::getInt('id');
$row = $slug !== '' ? Catalog::product($slug) : ($id > 0 ? Catalog::product($id) : null);
if (!$row) {
    Page::notFound('This product is not available.');
}
Catalog::countView((int) $row['id']);
$p = Catalog::formatProduct($row, true);
$origin = (string) preg_replace('#^(https?://[^/]+).*$#', '$1', Url::base());
$abs = static fn(string $u) => preg_match('#^https?://#', $u) ? $u : $origin . $u;
$jsonld = [
    '@context' => 'https://schema.org/',
    '@type' => 'Product',
    'name' => $p['name'],
    'sku' => $p['sku'],
    'image' => array_map($abs, $p['images'] ?: [$p['image']]),
    'description' => $p['short_description'] ?: mb_substr(strip_tags((string) $p['description']), 0, 300),
    'brand' => ['@type' => 'Brand', 'name' => Settings::str('site_name', 'ManasFresh')],
    'offers' => [
        '@type' => 'Offer',
        'url' => Url::absolute('product.php', ['slug' => $p['slug']]),
        'priceCurrency' => 'INR',
        'price' => $p['effective_price'],
        'availability' => $p['in_stock'] ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
        'itemCondition' => 'https://schema.org/NewCondition',
    ],
];
Page::render('store/product', ['p' => $p, 'related' => Catalog::related($row)], [
    'title' => $p['name'],
    'description' => $p['short_description'],
    'canonical' => Url::absolute('product.php', ['slug' => $p['slug']]),
    'image' => $abs($p['image']),
    'jsonld' => $jsonld,
    'page' => 'product',
]);
