<?php

namespace App\Domain\Mra;

/** A row of audit_logs: who created or changed an audit and its score before and after, in percent. */
final class AuditLogEntry
{
    public function __construct(
        public string $timestamp,
        public ?string $userName,
        public string $action,
        public ?float $scoreBefore,
        public ?float $scoreAfter,
    ) {}
}
