<?php
declare(strict_types=1);

/**
 * GET ?pincode=: {serviceable, estimated_delivery_days, prepaid_available, cod_policy, reason}.
 * cod_policy already reflects cod_enabled, partial advance settings and partial_advance_required_for_cod.
 */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\ApiException;
use ManasFresh\Core\RateLimiter;
use ManasFresh\Core\Validator;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\PartialAdvance;
use ManasFresh\Services\Shipping;

Api::run(['methods' => ['GET']], static function (ApiContext $c): array {
    $q = $c->query(['pincode']);
    RateLimiter::hit('init.pincode', 60, 60);
    $pin = trim((string) ($q['pincode'] ?? ''));
    if (!Validator::isPincode($pin)) {
        throw ApiException::validation(['pincode' => 'Enter a valid 6-digit pincode.']);
    }
    $r = Shipping::resolve($pin);
    $cod = $r['serviceable'] ? PartialAdvance::customerCodPolicy($r['cod_policy']) : 'none';
    $prepaid = $r['serviceable'] && $r['prepaid'] && PartialAdvance::enabledPrepaidMethods() !== [];
    $serviceable = $r['serviceable'] && ($prepaid || $cod !== 'none');
    $reason = $r['reason'];
    if ($r['serviceable'] && !$serviceable) {
        $reason = 'Delivery is not available to this pincode right now.';
    }
    return [
        'pincode' => $pin,
        'serviceable' => $serviceable,
        'estimated_delivery_days' => $serviceable ? $r['estimated_delivery_days'] : null,
        'prepaid_available' => $serviceable && $prepaid,
        'cod_policy' => $serviceable ? $cod : 'none',
        'reason' => $serviceable ? null : $reason,
    ];
});
