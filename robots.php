<?php
declare(strict_types=1);

/** robots.txt (rewritten from /robots.txt). */

require __DIR__ . '/includes/bootstrap.php';

use ManasFresh\Core\Config;
use ManasFresh\Core\Url;

header('Content-Type: text/plain; charset=utf-8');
header('X-Content-Type-Options: nosniff');
$base = Config::isInstalled() ? Url::basePath() : '/';
echo "User-agent: *\n";
foreach (['admin/', 'user/', 'install/', 'api/', 'cart.php', 'checkout.php', 'login.php'] as $p) {
    echo 'Disallow: ' . $base . $p . "\n";
}
if (Config::isInstalled()) {
    echo "\nSitemap: " . Url::absolute('sitemap.xml') . "\n";
}
