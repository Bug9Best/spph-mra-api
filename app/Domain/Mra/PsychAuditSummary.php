<?php

namespace App\Domain\Mra;

/** One row of the Psych IPD audit list and its export. */
final class PsychAuditSummary
{
    /** @param  list<string>  $rehabProfessions */
    public function __construct(
        public int $id,
        public string $an,
        public ?string $hn,
        public ?string $patientName,
        public ?string $dischargeDate,
        public float $totalPercent,
        public ?string $createdAt,
        public ?string $doctorName,
        public ?string $auditorName,
        public ?string $professionName,
        public ?string $coAuditorName,
        public array $rehabProfessions,
        public ?string $recorderName,
        public ?int $recorderId,
    ) {}
}
