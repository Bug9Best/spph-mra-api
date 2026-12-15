<?php

namespace App\Application\Mra;

use App\Application\Shared\NotFoundException;
use App\Domain\Master\StaffRepository;
use App\Domain\Mra\AuditLog;
use App\Domain\Mra\IpdAudit;
use App\Domain\Mra\IpdAuditRepository;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\Transaction;

/** Creates or updates an IPD audit: checks it, scores it, and records the change in the score history. */
final class SaveIpdAudit
{
    public const MODULE = 'IPD';

    public function __construct(
        private IpdAuditRepository $audits,
        private AuditLog $log,
        private Transaction $transaction,
        private Clock $clock,
        private StaffRepository $staff,
    ) {}

    public function execute(?int $id, IpdAudit $audit, int $actorId): IpdAudit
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

        if ($audit->auditorId !== null && $this->staff->listsHolding($audit->auditorId) > 1) {
            throw new DomainException('รหัสผู้ตรวจนี้ซ้ำกันระหว่างรายชื่อแพทย์ / พยาบาล / เวชสถิติ จึงระบุตัวผู้ตรวจไม่ได้ กรุณาติดต่อผู้ดูแลระบบ', 'auditor_id');
        }

        if ($audit->admitDate !== null && $audit->dischargeDate < $audit->admitDate) {
            throw new DomainException('วันที่จำหน่าย (D/C) ต้องไม่อยู่ก่อน วันที่รับเข้า (Admit)', 'discharge_date');
        }
        if ($this->audits->anTaken($audit->an, $id)) {
            throw new DomainException("เลข AN: {$audit->an} นี้มีการบันทึกในระบบเรียบร้อยแล้ว", 'an');
        }
        $audit->score($this->audits->topics());

        $savedId = $this->transaction->run(function () use ($audit, $id, $actorId, $before) {
            $savedId = $this->audits->save($audit);
            $this->log->record(self::MODULE, $savedId, $actorId, $id === null ? 'create' : 'update', $before, $audit->totalPercent);

            return $savedId;
        });

        return $this->audits->find($savedId);
    }
}
