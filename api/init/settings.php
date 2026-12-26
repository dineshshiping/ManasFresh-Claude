<?php
declare(strict_types=1);

/** GET: public settings (PUBLIC_ALLOWLIST only) + Indian states list. Works in maintenance mode. */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\IndianStates;
use ManasFresh\Core\Settings;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;

Api::run(['methods' => ['GET'], 'maintenance_exempt' => true], static function (ApiContext $c): array {
    $c->query([]);
    return Settings::publicSettings() + ['states' => IndianStates::asList()];
});
