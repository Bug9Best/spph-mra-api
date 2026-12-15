<?php

namespace App\Domain\Hait;

/** One row of the ICD audit list (the legacy hait_icd_list.php). */
final class HaitIcdSummary
{
    public function __construct(
        public int $id,
        public HaitScope $scope,
        public ?int $sessionUid,
        public ?int $a3Id,
        public string $hn,
        public ?string $vn,
        public ?string $an,
        public ?string $patientName,
        public ?string $visitDate,
        public ?string $department,
        public ?string $doctor,
        public ?string $round,
        public ?string $recorder,
        public ?string $updatedAt,
        public int $totalCodes,
        public int $correctCodes,
        public float $accuracy,
        public ?string $principalCode,
        public ?string $principalAssessment,
    ) {}
}
