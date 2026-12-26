<?php
declare(strict_types=1);

/** GET ?id= or ?slug=: active product detail. */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\ApiException;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Catalog;

Api::run(['methods' => ['GET']], static function (ApiContext $c): array {
    $q = $c->query(['id', 'slug']);
    $p = isset($q['id']) && ctype_digit($q['id']) ? Catalog::product((int) $q['id']) : (isset($q['slug']) && $q['slug'] !== '' ? Catalog::product($q['slug']) : null);
    if (!$p) {
        throw ApiException::notFound('Product not found.', 'PRODUCT_NOT_FOUND');
    }
    return Catalog::formatProduct($p, true) + ['related' => Catalog::related($p)];
});
