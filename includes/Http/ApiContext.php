<?php
declare(strict_types=1);

namespace ManasFresh\Http;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Auth;
use ManasFresh\Core\Request;
use ManasFresh\Core\Validator;
use ManasFresh\Services\Idempotency;

/** Per-request helpers passed to API handlers. */
final class ApiContext
{
    public int $status = 200;
    public string $message = 'OK';

    public function __construct(public readonly string $method)
    {
    }

    public function user(): array
    {
        return Auth::requireCustomer();
    }

    public function optionalUser(): ?array
    {
        return Auth::customer();
    }

    /** Validated query string. Unknown params -> 422. */
    public function query(array $allowed): array
    {
        $q = $_GET;
        foreach ($q as $k => $v) {
            if (!is_string($v)) {
                throw ApiException::validation([(string) $k => 'Invalid value.']);
            }
        }
        Validator::assertAllowedKeys($q, $allowed);
        return $q;
    }

    /** JSON body restricted to $allowed keys (unknown or server-computed fields -> 422). */
    public function body(array $allowed): array
    {
        $b = Request::json();
        Validator::assertAllowedKeys($b, $allowed);
        return $b;
    }

    /** Multipart text fields restricted to $allowed (+ the file field names). */
    public function form(array $allowed, array $fileFields = []): array
    {
        if (!str_starts_with(Request::contentType(), 'multipart/form-data')) {
            throw new ApiException(415, 'UNSUPPORTED_MEDIA_TYPE', 'Send this request as multipart/form-data.');
        }
        $data = [];
        foreach ($_POST as $k => $v) {
            if ($k === '_csrf') {
                continue;
            }
            if (!is_string($v)) {
                throw ApiException::validation([(string) $k => 'Invalid value.']);
            }
            $data[$k] = $v;
        }
        Validator::assertAllowedKeys($data, $allowed);
        foreach (array_keys($_FILES) as $f) {
            if (!in_array($f, $fileFields, true)) {
                throw ApiException::validation([(string) $f => 'Unknown file field.']);
            }
        }
        return $data;
    }

    public function page(array $q, int $default = 20, int $max = 100): array
    {
        $v = new Validator($q);
        $page = $v->int('page', 1, 100000, false) ?? 1;
        $size = $v->int('page_size', 1, $max, false) ?? $default;
        $v->throwIfErrors();
        return [$page, $size];
    }

    public function idempotencyKey(): string
    {
        return Idempotency::validateKey(Request::header('Idempotency-Key'));
    }

    /**
     * Run $fn exactly once per Idempotency-Key. $fn returns the response data. On replay the stored
     * response is sent with Idempotent-Replayed: true.
     */
    public function idempotent(string $operation, string $requestHash, callable $fn): mixed
    {
        $user = $this->user();
        $key = $this->idempotencyKey();
        $ctx = $this;
        $res = Idempotency::run((int) $user['id'], $operation, $key, $requestHash, static function () use ($fn, $ctx, $key): array {
            $data = $fn(Idempotency::hashKey($key));
            return ['status' => $ctx->status, 'body' => Api::envelope(true, $ctx->message, $data, null)];
        });
        if ($res['replayed']) {
            throw new ReplayResponse($res['status'], $res['body']);
        }
        return $res['body']['data'];
    }
}
