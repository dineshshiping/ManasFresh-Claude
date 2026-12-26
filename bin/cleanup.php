<?php
declare(strict_types=1);

/** Run daily:  /usr/bin/php /path/to/bin/cleanup.php   (retention clean-up) */

use ManasFresh\Core\Config;
use ManasFresh\Services\Cleanup;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/includes/bootstrap.php';

if (!Config::isInstalled()) {
    fwrite(STDERR, "Not installed.\n");
    exit(1);
}
echo json_encode(Cleanup::run(), JSON_PRETTY_PRINT) . PHP_EOL;
