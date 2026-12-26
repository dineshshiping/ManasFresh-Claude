<?php
declare(strict_types=1);

namespace ManasFresh\Core;

/**
 * Secrets derived from `app_secret_key`.
 *  - payout details: AES-256-GCM, key = HKDF-SHA256(app_secret_key, info "payout-details"),
 *    random 12-byte nonce per record, stored as "enc1:" + base64(nonce || ciphertext || tag).
 *  - HMAC helpers for OTP hashes and fingerprints.
 * Never rotate app_secret_key: encrypted payout details cannot be recovered without it.
 */
final class Crypto
{
    private static ?string $secretOverride = null;

    public static function setSecret(?string $secret): void
    {
        self::$secretOverride = $secret;
    }

    public static function secret(): string
    {
        $s = self::$secretOverride ?? (string) Settings::get('app_secret_key', '');
        if (strlen($s) < 32) {
            throw new \RuntimeException('app_secret_key is not configured.');
        }
        return $s;
    }

    public static function hmac(string $data, string $purpose = 'generic'): string
    {
        return hash_hmac('sha256', $purpose . '|' . $data, self::secret());
    }

    public static function deriveKey(string $info): string
    {
        return hash_hkdf('sha256', self::secret(), 32, $info);
    }

    public static function encrypt(string $plaintext, string $info = 'payout-details'): string
    {
        $key = self::deriveKey($info);
        $nonce = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($ct === false) {
            throw new \RuntimeException('Encryption failed.');
        }
        return 'enc1:' . base64_encode($nonce . $ct . $tag);
    }

    public static function decrypt(string $stored, string $info = 'payout-details'): string
    {
        if (!str_starts_with($stored, 'enc1:')) {
            throw new \RuntimeException('Unknown ciphertext format.');
        }
        $raw = base64_decode(substr($stored, 5), true);
        if ($raw === false || strlen($raw) < 12 + 16 + 1) {
            throw new \RuntimeException('Corrupt ciphertext.');
        }
        $nonce = substr($raw, 0, 12);
        $tag = substr($raw, -16);
        $ct = substr($raw, 12, -16);
        $pt = openssl_decrypt($ct, 'aes-256-gcm', self::deriveKey($info), OPENSSL_RAW_DATA, $nonce, $tag);
        if ($pt === false) {
            throw new \RuntimeException('Decryption failed (wrong key or tampered data).');
        }
        return $pt;
    }

    /** 32 random bytes, base64url without padding. */
    public static function newSecret(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function randomHex(int $bytes = 32): string
    {
        return bin2hex(random_bytes($bytes));
    }
}
