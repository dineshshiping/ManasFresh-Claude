<?php
declare(strict_types=1);

namespace ManasFresh\Core;

/**
 * Expected, user-facing failure with an HTTP status and a stable error code. Services throw it; the API
 * layer turns it into the JSON envelope, and admin/storefront pages show the message.
 */
class ApiException extends \RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $errors = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($message, $status);
    }

    public static function validation(array $errors, string $message = 'Please correct the highlighted fields.', string $code = 'VALIDATION_ERROR'): self
    {
        return new self(422, $code, $message, $errors);
    }

    public static function unprocessable(string $code, string $message, array $errors = []): self
    {
        return new self(422, $code, $message, $errors);
    }

    public static function notFound(string $message = 'Not found.', string $code = 'NOT_FOUND'): self
    {
        return new self(404, $code, $message);
    }

    public static function conflict(string $code, string $message): self
    {
        return new self(409, $code, $message);
    }

    public static function forbidden(string $message = 'Forbidden.', string $code = 'FORBIDDEN'): self
    {
        return new self(403, $code, $message);
    }

    public static function unauthenticated(string $message = 'Please sign in.'): self
    {
        return new self(401, 'UNAUTHENTICATED', $message);
    }

    public static function rateLimited(int $retryAfter, string $message = 'Too many requests. Please try again later.'): self
    {
        return new self(429, 'RATE_LIMITED', $message, [], ['Retry-After' => (string) max(1, $retryAfter)]);
    }
}
