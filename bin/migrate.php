<?php
declare(strict_types=1);

/** Apply unapplied database/migrations/NNNN_*.sql (additive only). Usage: php bin/migrate.php [--status] */

use ManasFresh\Core\Config;
use ManasFresh\Core\Database;
use ManasFresh\Install\InstallException;
use ManasFresh\Install\Migrator;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/includes/bootstrap.php';

if (!Config::exists()) {
    fwrite(STDERR, "Not configured. Run the installer first.\n");
    exit(1);
}
$m = new Migrator(Database::pdo());
if (in_array('--status', $argv, true)) {
    foreach ($m->migrationFiles() as $f) {
        echo str_pad($f['id'], 50) . ($m->isApplied($f['id']) ? 'applied' : 'pending') . PHP_EOL;
    }
    exit(0);
}
try {
    $applied = $m->applyPending();
    echo $applied ? 'Applied: ' . implode(', ', $applied) . PHP_EOL : 'Nothing to apply.' . PHP_EOL;
} catch (InstallException $e) {
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
