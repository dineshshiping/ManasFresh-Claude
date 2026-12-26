<?php
declare(strict_types=1);

/**
 * ManasFresh bootstrap. Every entry point (page, API, admin, installer, CLI, tests) includes this file.
 */

if (!defined('MF_ROOT')) {
    define('MF_ROOT', dirname(__DIR__));
}
if (!defined('MF_START')) {
    define('MF_START', microtime(true));
}

if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    exit('ManasFresh needs PHP 8.1 or newer.');
}

mb_internal_encoding('UTF-8');
// All PHP-side date maths is explicit about time zones; UTC is the neutral default.
date_default_timezone_set('UTC');

$composer = MF_ROOT . '/vendor/autoload.php';
if (is_file($composer)) {
    require_once $composer;
}

// PSR-4 fallback autoloader so the site still loads classes when composer's autoloader is stale.
spl_autoload_register(static function (string $class): void {
    $prefix = 'ManasFresh\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    if (str_starts_with($relative, 'Tests\\')) {
        $file = MF_ROOT . '/tests/' . str_replace('\\', '/', substr($relative, 6)) . '.php';
    } else {
        $file = MF_ROOT . '/includes/' . str_replace('\\', '/', $relative) . '.php';
    }
    if (is_file($file)) {
        require_once $file;
    }
});

require_once MF_ROOT . '/includes/helpers.php';

ManasFresh\Core\ErrorHandler::register();
