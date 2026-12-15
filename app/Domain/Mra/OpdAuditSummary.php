<?php

namespace App\Domain\Mra;

/** One row of the OPD audit list and its export. */
final class OpdAuditSummary
{
    public function __construct(
        public int $id,
        public string $vn,
        public ?string $hn,
        public ?string $patientName,
        public ?string $visitDate,
        public float $totalPercent,
        public ?string $createdAt,
        public ?string $departmentName,
        public ?string $doctorName,
        public ?string $auditorName,
        public ?string $recorderName,
    ) {}
}
