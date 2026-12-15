<?php

namespace App\Domain\Hait;

/** A row of the HAIT OPD lists: the visit, its A1 score and its ICD accuracy (null when that form is not done). */
final class HaitOpdVisitSummary
{
    public function __construct(
        public int $id,
        public string $hn,
        public ?string $vn,
        public ?string $patientName,
        public ?string $visitDate,
        public ?string $visitTime,
        public ?string $department,
        public ?string $doctor,
        public ?string $round,
        public ?string $recorder,
        public ?string $updatedAt,
        public ?int $a1Id,
        public ?float $a1Score,
        public ?int $a1FullScore,
        public ?float $a1Percent,
        public ?int $icdId,
        public ?int $totalCodes,
        public ?int $correctCodes,
        public ?float $accuracy,
        public ?string $principalCode,
        public ?string $principalAssessment,
    ) {}
}
