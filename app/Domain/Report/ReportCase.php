<?php

namespace App\Domain\Report;

/** One audited case (a head row) as the reports read it. */
final class ReportCase
{
    /** @param  list<string>  $findings */
    public function __construct(
        public int $id,
        public string $key,
        public ?string $hn,
        public string $date,
        public ?string $auditDate,
        public ?string $createdAt,
        public int $unitId,
        public ?string $unitName,
        public int $doctorId,
        public ?string $doctorName,
        public int $auditorId,
        public ?string $auditorName,
        public float $score,
        public float $fullScore,
        public float $percent,
        public array $findings = [],
        public ?int $batchId = null,
        public ?string $patientName = null,
        public ?string $deptName = null,
    ) {}

    public function passed(): bool
    {
        return $this->percent >= ReportRules::PASS_PERCENT;
    }

    /** Imported, not audited yet (OPD only). */
    public function isDraft(): bool
    {
        return $this->fullScore <= 0;
    }
}
