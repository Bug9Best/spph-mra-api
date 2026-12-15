<?php

namespace App\Domain\Hait;

/**
 * One audited admission: the A3 record-quality form (audit_hait_ipd_head / _detail, one per AN) and, tied to it
 * by the AN, the A4 ICD audit (audit_hait_icd_head / _detail, scope IPD). The coder belongs to the A4 head.
 */
final class HaitIpdCase
{
    public function __construct(
        public ?int $id,
        public string $an,
        public string $hn,
        public string $patientName,
        public ?string $admitDate,
        public string $dischargeDate,
        public ?string $auditDate,
        public int $auditorId,
        public ?int $departmentId,
        public ?int $wardId,
        public ?int $doctorId,
        public ?int $coderId,
        public ?int $roundId,
        public ?RecordQuality $a3 = null,
        public ?IcdAudit $icd = null,
        public ?int $icdId = null,
        public ?int $recorderId = null,
        public ?int $updatedBy = null,
        public ?string $createdAt = null,
        public ?string $updatedAt = null,
        public ?HaitIpdNames $names = null,
    ) {}
}
