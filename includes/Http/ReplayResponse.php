<?php
declare(strict_types=1);

namespace ManasFresh\Http;

/** Thrown to short-circuit an idempotent replay with the stored response. */
final class ReplayResponse extends \RuntimeException
{
    public function __construct(public readonly int $status, public readonly array $body)
    {
        parent::__construct('replay');
    }
}
