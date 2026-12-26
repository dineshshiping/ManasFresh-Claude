<?php
declare(strict_types=1);

/** sitemap.xml (rewritten from /sitemap.xml): home, about, policy pages, categories, active products, published blogs. */

require __DIR__ . '/includes/bootstrap.php';

use ManasFresh\Core\Config;
use ManasFresh\Core\Database;
use ManasFresh\Core\Settings;
use ManasFresh\Core\Url;
use ManasFresh\Services\Content;

if (!Config::isInstalled()) {
    http_response_code(404);
    exit;
}
if (Settings::bool('maintenance_mode')) {
    http_response_code(503);
    header('Retry-After: 600');
    exit;
}
header('Content-Type: application/xml; charset=utf-8');
$urls = [[Url::absolute(''), null], [Url::absolute('about.php'), null], [Url::absolute('products.php'), null], [Url::absolute('categories.php'), null], [Url::absolute('blogs.php'), null], [Url::absolute('contact.php'), null]];
foreach (array_keys(Content::PAGES) as $slug) {
    $urls[] = [Url::absolute('page.php', ['slug' => $slug]), null];
}
foreach (Database::fetchAll("SELECT slug, updated_at FROM categories WHERE status = 'active' ORDER BY id") as $c) {
    $urls[] = [Url::absolute('products.php', ['category' => $c['slug']]), $c['updated_at']];
}
foreach (Database::fetchAll("SELECT slug, updated_at FROM products WHERE status = 'active' ORDER BY id LIMIT 45000") as $p) {
    $urls[] = [Url::absolute('product.php', ['slug' => $p['slug']]), $p['updated_at']];
}
foreach (Database::fetchAll("SELECT slug, updated_at FROM blog_posts WHERE status = 'published' AND published_at <= UTC_TIMESTAMP() ORDER BY id LIMIT 4000") as $b) {
    $urls[] = [Url::absolute('blog.php', ['slug' => $b['slug']]), $b['updated_at']];
}
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as [$loc, $mod]) {
    echo '  <url><loc>' . htmlspecialchars($loc, ENT_XML1) . '</loc>' . ($mod ? '<lastmod>' . substr((string) $mod, 0, 10) . '</lastmod>' : '') . "</url>\n";
}
echo "</urlset>\n";
