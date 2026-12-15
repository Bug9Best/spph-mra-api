<?php

namespace App\Domain\Report;

/** One Psych audit as the Psych reports read it: dated by its audit date. */
final class PsychAuditedCase
{
    public function __construct(
        public int $id,
        public string $key,
        public ?string $hn,
        public ?string $patientName,
        public ?string $auditDate,
        public ?int $auditorId,
        public ?string $auditorName,
        public float $percent,
    ) {}
}
