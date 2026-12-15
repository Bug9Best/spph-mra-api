<?php

namespace App\Domain\Hait;

/**
 * One audited outpatient visit (audit_hait_session) with its two optional forms, linked by session_uid:
 * A1 record quality (audit_hait_opd_head / _detail) and A2 ICD audit (audit_hait_icd_head / _detail, scope OPD).
 * The legacy app saved A1 alone, A2 alone or both from one page; here every visit has a session.
 */
final class HaitOpdVisit
{
    public function __construct(
        public ?int $id,
        public string $hn,
        public ?string $vn,
        public string $patientName,
        public string $visitDate,
        public ?string $visitTime,
        public int $auditorId,
        public ?int $departmentId,
        public ?int $doctorId,
        public ?int $coderId,
        public ?int $roundId,
        public ?string $auditDate,
        public ?string $auditTime,
        public ?RecordQuality $a1 = null,
        public ?IcdAudit $icd = null,
        public ?int $a1Id = null,
        public ?int $icdId = null,
        public ?int $recorderId = null,
        public ?int $updatedBy = null,
        public ?string $createdAt = null,
        public ?string $updatedAt = null,
        public ?HaitOpdNames $names = null,
    ) {}
}
