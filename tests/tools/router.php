<?php
declare(strict_types=1);

/**
 * Router for PHP's built-in server that mirrors the .htaccess rules (local development and the HTTP
 * test suite when Apache is not available):
 *   php -S 127.0.0.1:8080 tests/tools/router.php
 * Production must use Apache with the real .htaccess files.
 */

$root = dirname(__DIR__, 2);
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
$base = getenv('MF_ROUTER_BASE') ?: '/';
if ($base !== '/' && str_starts_with($path, rtrim($base, '/'))) {
    $path = substr($path, strlen(rtrim($base, '/')));
}
$rel = ltrim($path, '/');

$deny = static function (int $code = 403): bool {
    http_response_code($code);
    header('Content-Type: text/plain');
    echo $code === 403 ? 'Forbidden' : 'Not Found';
    return true;
};

if (preg_match('#(^|/)\.(?!well-known(/|$))#', $rel)
    || preg_match('#^(includes|database|storage|bin|tests|config|vendor|node_modules)(/|$)#', $rel)
    || preg_match('#^(composer\.(json|lock)|phpunit\.xml(\.dist)?|[^/]+\.md|\.env(\..*)?)$#', $rel)
    || preg_match('#\.(sql|log|lock|sh|dist|example|ini|bak|swp)$#i', $rel)) {
    return $deny();
}
if (str_starts_with($rel, 'uploads/')) {
    if (!preg_match('#^uploads/images/(products|categories|blog|slides)/[a-z0-9_-]+\.(jpe?g|png|webp)$#i', $rel)) {
        return $deny();
    }
    header('X-Content-Type-Options: nosniff');
    return false;
}
if ($rel === 'sitemap.xml') {
    $rel = 'sitemap.php';
}
if ($rel === 'robots.txt') {
    $rel = 'robots.php';
}
$file = $root . '/' . $rel;
if (is_dir($file)) {
    $file = rtrim($file, '/') . '/index.php';
}
if (!is_file($file)) {
    return $deny(404);
}
if (!str_ends_with($file, '.php')) {
    return false; // static asset
}
$_SERVER['SCRIPT_NAME'] = rtrim($base, '/') . '/' . ltrim(substr($file, strlen($root)), '/');
$_SERVER['SCRIPT_FILENAME'] = $file;
$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'];
chdir(dirname($file));
require $file;
return true;
