<?php

namespace App\Exceptions\Domain;

use RuntimeException;

/**
 * Base for business-rule failures. Carries the HTTP status and the stable error code
 * rendered as {message, code} by the single API error format (see bootstrap/app.php).
 */
abstract class DomainException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $status,
        private readonly string $errorCode,
    ) {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
