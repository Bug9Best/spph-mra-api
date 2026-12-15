<?php

namespace App\Domain\Mra;

/** The names a Psych audit's ids point to, for showing and printing it. */
final class PsychAuditNames
{
    public function __construct(
        public ?string $department = null,
        public ?string $ward = null,
        public ?string $doctor = null,
        public ?string $docAuditor = null,
        public ?string $profession = null,
        public ?string $coAuditor = null,
        public ?string $recorder = null,
        public ?string $updater = null,
    ) {}
}
