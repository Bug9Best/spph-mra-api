<?php

namespace App\Domain\Mra;

/** The names an OPD audit's ids point to, for showing and printing it. */
final class OpdAuditNames
{
    public function __construct(
        public ?string $department = null,
        public ?string $doctor = null,
        public ?string $auditor = null,
        public ?string $recorder = null,
        public ?string $updater = null,
    ) {}
}
