<?php
declare(strict_types=1);

/**
 * POST {reauth_challenge_id, challenge_id, new_phone, otp}  (OTP modes)
 *   or {reauth_challenge_id, firebase_id_token}              (Firebase mode; new number from the token)
 * Returns the new session's CSRF token.
 */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\Csrf;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\User;

Api::run(['methods' => ['POST'], 'auth' => true], static function (ApiContext $c): array {
    $b = $c->body(['reauth_challenge_id', 'challenge_id', 'new_phone', 'otp', 'firebase_id_token']);
    $u = User::changePhone(
        $c->user(),
        (string) ($b['reauth_challenge_id'] ?? ''),
        isset($b['challenge_id']) ? (string) $b['challenge_id'] : null,
        isset($b['new_phone']) ? (string) $b['new_phone'] : null,
        isset($b['otp']) ? (string) $b['otp'] : null,
        isset($b['firebase_id_token']) ? (string) $b['firebase_id_token'] : null,
    );
    $c->message = 'Mobile number changed. Other devices were signed out.';
    return ['user' => User::format($u), 'csrf_token' => Csrf::token()];
});
