<?php

namespace App\Domain\Mra;

/** An audit list's filters: a date range (both ends or none), the auditor, and the case key / HN / name text. */
final class AuditListFilter
{
    public function __construct(
        public ?string $search = null,
        public ?string $from = null,
        public ?string $to = null,
        public ?int $auditorId = null,
    ) {}
}
