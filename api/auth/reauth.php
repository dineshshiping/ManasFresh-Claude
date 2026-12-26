<?php
declare(strict_types=1);

/**
 * POST {challenge_id, otp} or {firebase_id_token}: re-verify the current number.
 * Returns a single-use 10-minute grant {reauth_challenge_id, expires_at}.
 */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\ApiException;
use ManasFresh\Core\RateLimiter;
use ManasFresh\Core\Time;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Firebase;
use ManasFresh\Services\Otp;

Api::run(['methods' => ['POST'], 'auth' => true], static function (ApiContext $c): array {
    $b = $c->body(['challenge_id', 'otp', 'firebase_id_token']);
    RateLimiter::hit('auth.reauth', 30, 600);
    $user = $c->user();
    if (isset($b['firebase_id_token'])) {
        $fb = Firebase::verify((string) $b['firebase_id_token'], 300);
        if ($fb['phone'] !== $user['phone']) {
            throw ApiException::unprocessable('INVALID_OTP', 'Verify your current mobile number.');
        }
        return Otp::firebaseReauthGrant((int) $user['id'], $fb['phone']);
    }
    $row = Otp::verify((string) ($b['challenge_id'] ?? ''), (string) $user['phone'], (string) ($b['otp'] ?? ''), 'reauth', (int) $user['id']);
    $c->message = 'Verified.';
    return ['reauth_challenge_id' => $row['challenge_id'], 'expires_at' => Time::iso($row['expires_at'])];
});
