<?php
declare(strict_types=1);

namespace ManasFresh\Install;

/** Installer failure with a stable code and an optional failed statement number. */
final class InstallException extends \RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly ?int $step = null)
    {
        parent::__construct($message);
    }
}
