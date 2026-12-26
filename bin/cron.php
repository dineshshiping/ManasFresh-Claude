<?php
declare(strict_types=1);

/**
 * Run every 15 minutes:  /usr/bin/php /path/to/bin/cron.php
 * Auto-expiry of unpaid orders, balance reminders, email outbox. Uses a lock file.
 */

use ManasFresh\Core\Config;
use ManasFresh\Services\Cron;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/includes/bootstrap.php';

if (!Config::isInstalled()) {
    fwrite(STDERR, "Not installed.\n");
    exit(1);
}
$res = Cron::run();
if ($res === null) {
    echo "Another cron run is in progress; skipped.\n";
    exit(0);
}
echo json_encode($res, JSON_PRETTY_PRINT) . PHP_EOL;
