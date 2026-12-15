<?php

namespace App\Domain\Mra;

/** One row of the IPD audit list and its export. */
final class IpdAuditSummary
{
    public function __construct(
        public int $id,
        public string $an,
        public ?string $hn,
        public ?string $patientName,
        public ?string $dischargeDate,
        public float $totalPercent,
        public ?string $createdAt,
        public ?string $wardName,
        public ?string $doctorName,
        public ?string $auditorName,
        public ?string $recorderName,
    ) {}
}
