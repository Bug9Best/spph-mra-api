<?php

namespace App\Application\Mra;

use App\Application\Shared\NotFoundException;
use App\Domain\Master\AuditorRepository;
use App\Domain\Master\StaffRepository;
use App\Domain\Mra\AuditLog;
use App\Domain\Mra\PsychAudit;
use App\Domain\Mra\PsychAuditRepository;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\Transaction;

/** Creates or updates a Psych IPD audit: checks it, scores it, and records the change in the score history. */
final class SavePsychAudit
{
    public const MODULE = 'PSYCH';

    public function __construct(
        private PsychAuditRepository $audits,
        private AuditLog $log,
        private Transaction $transaction,
        private Clock $clock,
        private StaffRepository $staff,
        private AuditorRepository $auditors,
    ) {}

    public function execute(?int $id, PsychAudit $audit, int $actorId): PsychAudit
    {
        $before = 0.0;
        if ($id !== null) {
            $existing = $this->audits->find($id) ?? throw new NotFoundException;
            $before = $existing->totalPercent;
            $audit->recorderId = $existing->recorderId;
            $audit->updatedBy = $actorId;
        } else {
            $audit->recorderId = $actorId;
        }
        $audit->id = $id;
        $audit->auditDate ??= $this->clock->now()->format('Y-m-d');

        $this->check($audit, $id);
        $audit->score($this->audits->topics());

        $savedId = $this->transaction->run(function () use ($audit, $id, $actorId, $before) {
            $savedId = $this->audits->save($audit);
            $this->log->record(self::MODULE, $savedId, $actorId, $id === null ? 'create' : 'update', $before, $audit->totalPercent);

            return $savedId;
        });

        return $this->audits->find($savedId);
    }

    private function check(PsychAudit $audit, ?int $id): void
    {
        if ($audit->docAuditorId !== null && $this->staff->listsHolding($audit->docAuditorId) > 1) {
            throw new DomainException('รหัสผู้ตรวจนี้ซ้ำกันระหว่างรายชื่อแพทย์ / พยาบาล / เวชสถิติ จึงระบุตัวผู้ตรวจไม่ได้ กรุณาติดต่อผู้ดูแลระบบ', 'doc_auditor_id');
        }
        if (! $this->auditors->professionExists($audit->professionId)) {
            throw new DomainException('ไม่พบวิชาชีพที่เลือก', 'profession_id');
        }
        if ($audit->admitDate !== null && $audit->dischargeDate < $audit->admitDate) {
            throw new DomainException('วันที่จำหน่าย (D/C) ต้องไม่อยู่ก่อน วันที่รับเข้า (Admit)', 'discharge_date');
        }
        if ($this->audits->anTaken($audit->an, $id)) {
            throw new DomainException("เลข AN {$audit->an} มีการบันทึกการตรวจสอบไปแล้ว (ห้ามซ้ำ)", 'an');
        }
        $keys = [];
        foreach ($audit->rehab as $row) {
            if (isset($keys[$row->key()])) {
                throw new DomainException('มีรายการ Rehab ของวิชาชีพ ผู้ตรวจ และรอบเดียวกันซ้ำ', 'rehab');
            }
            $keys[$row->key()] = true;
        }
    }
}
