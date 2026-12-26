<?php
declare(strict_types=1);

/** GET ?slug=privacy|terms|refund|shipping|grievance|account-deletion. Works in maintenance mode. */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\ApiException;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Content;

Api::run(['methods' => ['GET'], 'maintenance_exempt' => true], static function (ApiContext $c): array {
    $q = $c->query(['slug']);
    $p = Content::page((string) ($q['slug'] ?? ''));
    if (!$p) {
        throw ApiException::notFound('Page not found.');
    }
    return $p;
});
