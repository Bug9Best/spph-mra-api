<?php

namespace App\Application\Hait;

use App\Application\Shared\NotFoundException;
use App\Domain\Hait\HaitIcdAudit;
use App\Domain\Hait\HaitIcdRepository;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\IcdAudit;
use App\Domain\Hait\IcdHinter;
use App\Domain\Hait\IcdRow;
use App\Domain\Mra\AuditLog;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\Transaction;

/**
 * Creates or updates a standalone ICD audit (A2 OPD / A4 IPD), as the legacy api/save_hait_icd.php: a saved audit
 * keeps its scope, an A4 needs its AN and no other A4 may have it, an A2's VN and HN + date are its own,
 * the rows are checked and scored, and the accuracy change is logged. An A2 that belongs to an A1+A2 visit
 * is edited from that visit, and an A4 whose AN has an A3 from that A3, so the header stays the same as the other form's.
 */
final class SaveHaitIcdAudit
{
    public function __construct(
        private HaitIcdRepository $audits,
        private HaitHeaderCheck $header,
        private IcdHinter $hinter,
        private AuditLog $log,
        private Transaction $transaction,
    ) {}

    /** @param  list<IcdRow>  $rows */
    public function execute(?int $id, HaitIcdAudit $audit, array $rows, int $actorId): HaitIcdAudit
    {
        $existing = $id !== null ? ($this->audits->find($id) ?? throw new NotFoundException) : null;
        if ($existing?->sessionUid !== null) {
            throw new DomainException('รายการนี้ผูกกับการตรวจ A1+A2 กรุณาแก้ไขจากหน้ารายการ HAIT (OPD + ICD)');
        }
        if ($existing?->a3Id !== null) {
            throw new DomainException('รายการนี้ผูกกับการตรวจ A3 กรุณาแก้ไขจากหน้ารายการ HAIT IPD');
        }
        if ($existing !== null && $existing->scope !== $audit->scope) {
            throw new DomainException('ไม่สามารถเปลี่ยนประเภท OPD/IPD ของรายการเดิมได้', 'scope');
        }
        $audit->id = $id;
        $audit->recorderId = $existing?->recorderId ?? $actorId;
        if ($audit->scope === HaitScope::Ipd) {
            $audit->vn = null;
        } else {
            $audit->an = null;
            $audit->wardId = null;
        }

        $this->check($audit, $existing);
        $audit->icd = IcdAudit::check($audit->scope, $rows, $this->header->reasonCodes(),
            fn (IcdRow $row) => $this->hinter->hint((string) $row->docCode, $row->type)->hint);

        $savedId = $this->transaction->run(function () use ($audit, $existing, $actorId) {
            $savedId = $this->audits->save($audit);
            $this->log->record($audit->scope->icdModule(), $savedId, $actorId, $existing === null ? 'create' : 'update',
                $existing?->icd?->accuracy, $audit->icd->accuracy);

            return $savedId;
        });

        return $this->audits->find($savedId);
    }

    private function check(HaitIcdAudit $audit, ?HaitIcdAudit $existing): void
    {
        $this->header->auditor($audit->auditorId);
        $this->header->doctor($audit->doctorId);
        $this->header->coder($audit->coderId);
        $this->header->ward($audit->wardId);
        $this->header->round($audit->roundId, $audit->scope, $existing?->roundId);
        if ($audit->scope === HaitScope::Ipd) {
            if ($audit->an === null) {
                throw new DomainException('กรุณาระบุ AN', 'an');
            }
            if ($this->audits->anTaken($audit->an, $audit->id)) {
                throw new DomainException("AN {$audit->an} มีการบันทึกแล้ว", 'an');
            }

            return;
        }
        if ($audit->vn !== null && $this->audits->vnTaken($audit->vn, $audit->id)) {
            throw new DomainException("เลข VN {$audit->vn} มีการบันทึกแล้ว", 'vn');
        }
        if ($this->audits->visitTaken($audit->hn, $audit->visitDate, $audit->id)) {
            throw new DomainException("HN {$audit->hn} ในวันที่ {$audit->visitDate} มีการบันทึกแล้ว", 'visit_date');
        }
    }
}
