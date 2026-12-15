<?php

namespace App\Domain\Hait;

/**
 * One ICD audit head (audit_hait_icd_head) with its rows: A2 for an outpatient visit, A4 for an admission.
 * A2 saved from the A1+A2 page belongs to a visit session (sessionUid); the standalone A2 page saved it alone,
 * and an A4 is tied to its A3 form by the AN (a3Id). For A4 the legacy app copied the AN into vn as well.
 */
final class HaitIcdAudit
{
    public function __construct(
        public ?int $id,
        public HaitScope $scope,
        public string $hn,
        public ?string $vn,
        public ?string $an,
        public string $patientName,
        public string $visitDate,
        public int $auditorId,
        public ?int $departmentId,
        public ?int $doctorId,
        public ?int $coderId,
        public ?int $wardId,
        public ?int $roundId,
        public ?IcdAudit $icd = null,
        public ?int $sessionUid = null,
        public ?int $a3Id = null,
        public ?int $recorderId = null,
        public ?string $createdAt = null,
        public ?string $updatedAt = null,
        public ?HaitIcdNames $names = null,
    ) {}
}
