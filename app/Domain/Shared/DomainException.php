<?php

namespace App\Domain\Shared;

/**
 * Raised when a business rule or value-object invariant is violated.
 * The message is user-facing Thai text; $field names the offending input when known.
 */
class DomainException extends \DomainException
{
    public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
