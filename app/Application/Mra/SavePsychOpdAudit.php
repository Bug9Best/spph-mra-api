<?php

namespace App\Application\Mra;

use App\Application\Shared\NotFoundException;
use App\Domain\Master\StaffRepository;
use App\Domain\Mra\AuditLog;
use App\Domain\Mra\PsychOpdAudit;
use App\Domain\Mra\PsychOpdAuditRepository;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\Transaction;

/** Creates or updates a Psych OPD audit: checks it, scores it, and records the change in the score history. */
final class SavePsychOpdAudit
{
    public const MODULE = 'PSYCH_OPD';

    public function __construct(
        private PsychOpdAuditRepository $audits,
        private AuditLog $log,
        private Transaction $transaction,
        private Clock $clock,
        private StaffRepository $staff,
    ) {}

    public function execute(?int $id, PsychOpdAudit $audit, int $actorId): PsychOpdAudit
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

    private function check(PsychOpdAudit $audit, ?int $id): void
    {
        if ($audit->auditorId !== null && $this->staff->listsHolding($audit->auditorId) > 1) {
            throw new DomainException('รหัสผู้ตรวจนี้ซ้ำกันระหว่างรายชื่อแพทย์ / พยาบาล / เวชสถิติ จึงระบุตัวผู้ตรวจไม่ได้ กรุณาติดต่อผู้ดูแลระบบ', 'auditor_id');
        }
        if ($this->audits->vnTaken($audit->vn, $id)) {
            throw new DomainException("เลข VN {$audit->vn} มีการบันทึกแล้ว (Duplicate)", 'vn');
        }
        if ($this->audits->visitTaken($audit->hn, $audit->visitDate, $id)) {
            throw new DomainException("มีรายการ HN {$audit->hn} ในวันที่ {$audit->visitDate} บันทึกแล้ว", 'visit_date');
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
