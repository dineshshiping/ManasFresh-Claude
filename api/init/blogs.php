<?php
declare(strict_types=1);

/** GET ?page=&page_size=: published blog posts. */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Content;

Api::run(['methods' => ['GET']], static function (ApiContext $c): array {
    [$page, $size] = $c->page($c->query(['page', 'page_size']), 10, 50);
    return Content::posts($page, $size);
});
