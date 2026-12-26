<?php
declare(strict_types=1);

/** GET ?q=&category=&min_price=&max_price=&in_stock=&sort=&page=&page_size= */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Catalog;

Api::run(['methods' => ['GET']], static function (ApiContext $c): array {
    return Catalog::listProducts(Catalog::parseListQuery($c->query(Catalog::LIST_PARAMS)));
});
