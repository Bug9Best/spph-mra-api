<?php

namespace App\Domain\Mra;

/** The names an audit's ids point to, for showing and printing it. */
final class IpdAuditNames
{
    public function __construct(
        public ?string $department = null,
        public ?string $ward = null,
        public ?string $doctor = null,
        public ?string $auditor = null,
        public ?string $recorder = null,
        public ?string $updater = null,
    ) {}
}
