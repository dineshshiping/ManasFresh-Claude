<?php
declare(strict_types=1);

/** GET ?id= or ?slug=: one published blog post. */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\ApiException;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Content;

Api::run(['methods' => ['GET']], static function (ApiContext $c): array {
    $q = $c->query(['id', 'slug']);
    $p = isset($q['id']) && ctype_digit($q['id']) ? Content::post((int) $q['id']) : (isset($q['slug']) ? Content::post($q['slug']) : null);
    if (!$p) {
        throw ApiException::notFound('Post not found.');
    }
    return Content::formatPost($p, true);
});
