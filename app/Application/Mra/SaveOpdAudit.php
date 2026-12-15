<?php

namespace App\Application\Mra;

use App\Application\Shared\NotFoundException;
use App\Domain\Master\StaffRepository;
use App\Domain\Mra\AuditLog;
use App\Domain\Mra\OpdAudit;
use App\Domain\Mra\OpdAuditRepository;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\Transaction;

/**
 * Creates or updates an OPD audit: scores it and records the change in the score history.
 * A VN saved before is only warned about while typing, as the legacy form did; it does not stop the save.
 */
final class SaveOpdAudit
{
    public const MODULE = 'OPD';

    public function __construct(
        private OpdAuditRepository $audits,
        private AuditLog $log,
        private Transaction $transaction,
        private Clock $clock,
        private StaffRepository $staff,
    ) {}

    public function execute(?int $id, OpdAudit $audit, int $actorId): OpdAudit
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
        $audit->score($this->audits->topics());

        $savedId = $this->transaction->run(function () use ($audit, $id, $actorId, $before) {
            $savedId = $this->audits->save($audit);
            $this->log->record(self::MODULE, $savedId, $actorId, $id === null ? 'create' : 'update', $before, $audit->totalPercent);

            return $savedId;
        });

        return $this->audits->find($savedId);
    }
}
