<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Url;
use ManasFresh\Http\Page;
use ManasFresh\Services\Catalog;

Page::start();
$filters = array_filter($_GET, 'is_string');
$list = null;
$error = null;
$category = null;
try {
    $f = Catalog::parseListQuery(array_filter($filters, static fn($v) => $v !== ''));
    $category = $f['category'];
    $list = Catalog::listProducts($f);
} catch (ApiException $e) {
    http_response_code(422);
    $error = ['message' => $e->getMessage(), 'errors' => $e->errors];
}
$canonicalQuery = array_filter(['category' => $category['slug'] ?? null, 'page' => isset($list['page']) && $list['page'] > 1 ? $list['page'] : null]);
Page::render('store/products', [
    'list' => $list, 'filters' => $filters, 'error' => $error, 'category' => $category,
    'categories' => array_map([Catalog::class, 'formatCategory'], Catalog::categories()),
], [
    'title' => $category['name'] ?? 'Shop organic products',
    'description' => $category['description'] ?? null,
    'canonical' => Url::absolute('products.php', $canonicalQuery),
    'noindex' => $error !== null || !empty($filters['q']),
    'page' => 'products',
]);
