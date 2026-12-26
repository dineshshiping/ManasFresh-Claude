<?php
declare(strict_types=1);

/** GET: active categories (one level of parents). */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Catalog;

Api::run(['methods' => ['GET']], static function (ApiContext $c): array {
    $c->query([]);
    return ['items' => array_map([Catalog::class, 'formatCategory'], Catalog::categories())];
});
