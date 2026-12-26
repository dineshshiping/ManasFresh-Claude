<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use ManasFresh\Core\ApiException;
use ManasFresh\Core\Logger;
use ManasFresh\Core\Phone;
use ManasFresh\Core\Settings;

/**
 * Firebase phone-auth ID token verification (RS256 only, Google public certs cached until max-age).
 * Only public web keys exist in settings; no Firebase API key is used server-side.
 */
final class Firebase
{
    public const CERT_URL = 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com';
    public const LEEWAY = 60;

    /** @var array<string,string>|null kid => PEM certificate (tests) */
    private static ?array $certsOverride = null;

    public static function setCertsOverride(?array $certs): void
    {
        self::$certsOverride = $certs;
    }

    public static function cacheFile(): string
    {
        return MF_ROOT . '/storage/cache/firebase-certs.json';
    }

    /** @return array<string,string> */
    public static function certs(): array
    {
        if (self::$certsOverride !== null) {
            return self::$certsOverride;
        }
        $file = self::cacheFile();
        if (is_file($file)) {
            $c = json_decode((string) file_get_contents($file), true);
            if (is_array($c) && ($c['expires'] ?? 0) > time() && is_array($c['keys'] ?? null)) {
                return $c['keys'];
            }
        }
        $ch = curl_init(self::CERT_URL);
        $maxAge = 3600;
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $h) use (&$maxAge): int {
                if (stripos($h, 'cache-control:') === 0 && preg_match('/max-age=(\d+)/i', $h, $m)) {
                    $maxAge = (int) $m[1];
                }
                return strlen($h);
            },
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $keys = is_string($body) ? json_decode($body, true) : null;
        if ($status !== 200 || !is_array($keys) || $keys === []) {
            Logger::error('firebase certs fetch failed', ['status' => $status]);
            throw new ApiException(503, 'FIREBASE_UNAVAILABLE', 'Sign-in is temporarily unavailable. Please try again.');
        }
        @file_put_contents($file, json_encode(['expires' => time() + max(60, $maxAge), 'keys' => $keys]), LOCK_EX);
        return $keys;
    }

    /**
     * Verify an ID token. Returns ['uid','phone','auth_time','claims'].
     *
     * @param int|null $maxAuthAge seconds; enforce a recent sign-in (re-verification, phone change)
     */
    public static function verify(string $idToken, ?int $maxAuthAge = null): array
    {
        if (Otp::mode() !== 'firebase') {
            throw ApiException::unprocessable('OTP_MODE_MISMATCH', 'Firebase sign-in is not enabled for this store.');
        }
        $invalid = ApiException::unprocessable('INVALID_OTP', 'Phone verification failed. Please try again.', ['id_token' => 'Invalid token.']);
        $project = Settings::str('firebase_project_id');
        if ($project === '' || strlen($idToken) > 4096 || substr_count($idToken, '.') !== 2) {
            throw $invalid;
        }
        $header = json_decode((string) JWT::urlsafeB64Decode(explode('.', $idToken)[0]), true);
        if (!is_array($header) || ($header['alg'] ?? '') !== 'RS256' || !isset($header['kid']) || !is_string($header['kid'])) {
            throw $invalid;
        }
        $certs = self::certs();
        $keys = [];
        foreach ($certs as $kid => $pem) {
            $pub = @openssl_pkey_get_public($pem);
            if ($pub !== false) {
                $keys[(string) $kid] = new Key($pub, 'RS256');
            }
        }
        $prevLeeway = JWT::$leeway;
        JWT::$leeway = self::LEEWAY;
        try {
            $claims = (array) JWT::decode($idToken, $keys);
        } catch (\Throwable $e) {
            Logger::info('firebase token rejected', ['reason' => $e::class]);
            throw $invalid;
        } finally {
            JWT::$leeway = $prevLeeway;
        }
        $now = time();
        if (($claims['aud'] ?? null) !== $project || ($claims['iss'] ?? null) !== 'https://securetoken.google.com/' . $project
            || !is_string($claims['sub'] ?? null) || $claims['sub'] === '' || strlen($claims['sub']) > 128
            || !isset($claims['exp']) || (int) $claims['exp'] + self::LEEWAY < $now
            || !isset($claims['auth_time']) || (int) $claims['auth_time'] > $now + self::LEEWAY) {
            throw $invalid;
        }
        $phone = Phone::normalize((string) ($claims['phone_number'] ?? ''));
        if ($phone === null) {
            throw ApiException::unprocessable('INVALID_OTP', 'Only Indian (+91) mobile numbers can sign in.', ['id_token' => 'Unsupported phone number.']);
        }
        if ($maxAuthAge !== null && (int) $claims['auth_time'] < $now - $maxAuthAge) {
            throw ApiException::unprocessable('REAUTH_REQUIRED', 'Please verify your mobile number again.');
        }
        return ['uid' => $claims['sub'], 'phone' => $phone, 'auth_time' => (int) $claims['auth_time'], 'claims' => $claims];
    }
}
