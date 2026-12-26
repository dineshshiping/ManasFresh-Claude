<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Database;
use ManasFresh\Core\Time;

/**
 * Idempotency-Key handling (section 20.1). The key row is written in the same transaction as the
 * operation: on failure everything rolls back and the client may retry with the same key.
 *   same key + same body  -> stored response (Idempotent-Replayed: true)
 *   same key + other body -> 409 IDEMPOTENCY_KEY_REUSED
 */
final class Idempotency
{
    public const TTL_HOURS = 48;

    public static function validateKey(?string $key): string
    {
        if ($key === null || $key === '') {
            throw ApiException::unprocessable('IDEMPOTENCY_KEY_REQUIRED', 'An Idempotency-Key header is required for this request.', ['Idempotency-Key' => 'Required (8-128 characters).']);
        }
        if (strlen($key) < 8 || strlen($key) > 128 || !preg_match('/^[\x21-\x7E]+$/', $key)) {
            throw ApiException::unprocessable('IDEMPOTENCY_KEY_INVALID', 'The Idempotency-Key must be 8 to 128 visible ASCII characters.', ['Idempotency-Key' => 'Invalid.']);
        }
        return $key;
    }

    public static function hashKey(string $key): string
    {
        return hash('sha256', $key);
    }

    private static function canonical(mixed $v): mixed
    {
        if (is_array($v)) {
            if (!array_is_list($v)) {
                ksort($v, SORT_STRING);
            }
            return array_map([self::class, 'canonical'], $v);
        }
        return $v;
    }

    public static function requestHashJson(array $body): string
    {
        return hash('sha256', (string) json_encode(self::canonical($body), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Multipart: never the raw body (the boundary changes on retry). Sorted text fields plus the
     * SHA-256 of each uploaded file.
     */
    public static function requestHashMultipart(array $fields, array $files): string
    {
        $parts = ['fields' => self::canonical($fields), 'files' => []];
        ksort($files, SORT_STRING);
        foreach ($files as $name => $f) {
            if (is_array($f) && isset($f['tmp_name']) && is_string($f['tmp_name']) && is_file($f['tmp_name'])) {
                $parts['files'][$name] = hash_file('sha256', $f['tmp_name']);
            } else {
                $parts['files'][$name] = null;
            }
        }
        return hash('sha256', (string) json_encode($parts, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param callable():array{status:int,body:array,resource_type?:string,resource_id?:string|int} $fn
     * @return array{replayed:bool,status:int,body:array}
     */
    public static function run(int $actorId, string $operation, string $rawKey, string $requestHash, callable $fn): array
    {
        $keyHash = self::hashKey($rawKey);
        return Database::transaction(static function () use ($actorId, $operation, $keyHash, $requestHash, $fn): array {
            $now = Time::nowDb();
            $expires = Time::dbPlus('PT' . self::TTL_HOURS . 'H');
            $fresh = false;
            try {
                Database::execute(
                    "INSERT INTO idempotency_keys (actor_id, operation, idempotency_key, request_hash, status, expires_at) VALUES (?, ?, ?, ?, 'processing', ?)",
                    [$actorId, $operation, $keyHash, $requestHash, $expires]
                );
                $fresh = true;
            } catch (\PDOException $e) {
                if (!Database::isDuplicateKey($e)) {
                    throw $e;
                }
            }
            if (!$fresh) {
                $row = Database::fetch(
                    'SELECT * FROM idempotency_keys WHERE actor_id = ? AND operation = ? AND idempotency_key = ? FOR UPDATE',
                    [$actorId, $operation, $keyHash]
                );
                if (!$row) {
                    throw ApiException::conflict('IDEMPOTENCY_IN_PROGRESS', 'This request is already being processed. Please wait.');
                }
                $expired = $row['expires_at'] < $now;
                if (!$expired && $row['status'] === 'completed') {
                    if (!hash_equals($row['request_hash'], $requestHash)) {
                        throw ApiException::conflict('IDEMPOTENCY_KEY_REUSED', 'This Idempotency-Key was already used for a different request.');
                    }
                    $body = json_decode((string) $row['response_body'], true);
                    return ['replayed' => true, 'status' => (int) $row['response_code'], 'body' => is_array($body) ? $body : []];
                }
                if (!$expired && $row['status'] === 'processing') {
                    throw ApiException::conflict('IDEMPOTENCY_IN_PROGRESS', 'This request is already being processed. Please wait.');
                }
                // expired or failed: reuse the row for this new attempt
                Database::execute(
                    "UPDATE idempotency_keys SET request_hash = ?, status = 'processing', response_code = NULL, response_body = NULL, resource_type = NULL, resource_id = NULL, expires_at = ? WHERE id = ?",
                    [$requestHash, $expires, (int) $row['id']]
                );
            }
            $result = $fn();
            Database::execute(
                "UPDATE idempotency_keys SET status = 'completed', response_code = ?, response_body = ?, resource_type = ?, resource_id = ?
                 WHERE actor_id = ? AND operation = ? AND idempotency_key = ?",
                [
                    $result['status'],
                    json_encode($result['body'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    $result['resource_type'] ?? null,
                    isset($result['resource_id']) ? (string) $result['resource_id'] : null,
                    $actorId, $operation, $keyHash,
                ]
            );
            return ['replayed' => false, 'status' => $result['status'], 'body' => $result['body']];
        });
    }
}
