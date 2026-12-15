<?php

namespace App\Domain\Hait;

/** One row of the IPD list (the legacy hait_ipd_list.php): the A3 score and, when there is one, the A4 accuracy. */
final class HaitIpdSummary
{
    public function __construct(
        public int $id,
        public string $an,
        public string $hn,
        public ?string $patientName,
        public ?string $admitDate,
        public ?string $dischargeDate,
        public ?string $ward,
        public ?string $doctor,
        public ?string $round,
        public ?string $recorder,
        public ?string $updatedAt,
        public float $totalScore,
        public int $totalFullScore,
        public float $totalPercent,
        public ?int $icdId,
        public ?float $accuracy,
    ) {}
}
