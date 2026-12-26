<?php
declare(strict_types=1);

/** GET: about page (sanitized HTML). */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Content;

Api::run(['methods' => ['GET']], static function (ApiContext $c): array {
    $c->query([]);
    return Content::about();
});
