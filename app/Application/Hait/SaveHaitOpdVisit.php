<?php

namespace App\Application\Hait;

use App\Application\Shared\NotFoundException;
use App\Domain\Hait\HaitOpdRepository;
use App\Domain\Hait\HaitOpdVisit;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\HaitTopicScore;
use App\Domain\Hait\IcdAudit;
use App\Domain\Hait\IcdHinter;
use App\Domain\Hait\IcdRow;
use App\Domain\Hait\RecordQuality;
use App\Domain\Mra\AuditLog;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\Transaction;

/**
 * Creates or updates a HAIT OPD visit with its A1 form, its A2 ICD form, or both: checks the header,
 * scores what was sent (a form left out keeps what is saved), and logs each form's score change.
 */
final class SaveHaitOpdVisit
{
    public function __construct(
        private HaitOpdRepository $visits,
        private HaitHeaderCheck $header,
        private IcdHinter $hinter,
        private AuditLog $log,
        private Transaction $transaction,
        private Clock $clock,
    ) {}

    /**
     * @param  list<HaitTopicScore>|null  $a1  null leaves the saved A1 form as it is
     * @param  list<IcdRow>|null  $icd  null leaves the saved ICD form as it is
     */
    public function execute(?int $id, HaitOpdVisit $visit, ?array $a1, ?array $icd, int $actorId): HaitOpdVisit
    {
        $existing = $id !== null ? ($this->visits->find($id) ?? throw new NotFoundException) : null;
        if ($a1 === null && $icd === null && $existing === null) {
            throw new DomainException('กรุณาบันทึกแบบ A1 หรือแบบ A2 อย่างน้อยหนึ่งแบบ', 'a1');
        }
        $visit->id = $id;
        $visit->recorderId = $existing?->recorderId ?? $actorId;
        $visit->updatedBy = $existing !== null ? $actorId : null;
        $visit->a1Id = $existing?->a1Id;
        $visit->icdId = $existing?->icdId;
        if ($a1 !== null) {
            $visit->auditDate ??= $this->clock->now()->format('Y-m-d');
            $visit->auditTime ??= $this->clock->now()->format('H:i');
        } else {
            $visit->auditDate = $existing?->auditDate;
            $visit->auditTime = $existing?->auditTime;
        }

        $this->check($visit, $existing);
        $visit->a1 = $a1 !== null ? RecordQuality::score($this->visits->topics(HaitScope::Opd), $a1) : null;
        $visit->icd = $icd !== null ? $this->icd($icd) : null;

        $savedId = $this->transaction->run(function () use ($visit, $existing, $actorId) {
            $savedId = $this->visits->save($visit);
            $action = $existing === null ? 'create' : 'update';
            if ($visit->a1 !== null) {
                $before = $existing?->a1?->totalPercent;
                $this->log->record(HaitScope::Opd->recordModule(), (int) $visit->a1Id, $actorId, $before === null ? 'create' : $action, $before, $visit->a1->totalPercent);
            }
            if ($visit->icd !== null) {
                $before = $existing?->icd?->accuracy;
                $this->log->record(HaitScope::Opd->icdModule(), (int) $visit->icdId, $actorId, $before === null ? 'create' : $action, $before, $visit->icd->accuracy);
            }

            return $savedId;
        });

        return $this->visits->find($savedId);
    }

    private function check(HaitOpdVisit $visit, ?HaitOpdVisit $existing): void
    {
        $this->header->auditor($visit->auditorId);
        $this->header->doctor($visit->doctorId);
        $this->header->coder($visit->coderId);
        $this->header->round($visit->roundId, HaitScope::Opd, $existing?->roundId);
        if ($visit->vn !== null && $this->visits->vnTaken($visit->vn, $visit->id)) {
            throw new DomainException("เลข VN {$visit->vn} มีการบันทึกแล้ว", 'vn');
        }
        if ($this->visits->visitTaken($visit->hn, $visit->visitDate, $visit->id)) {
            throw new DomainException("HN {$visit->hn} ในวันที่ {$visit->visitDate} มีการบันทึกแล้ว", 'visit_date');
        }
    }

    /** @param  list<IcdRow>  $rows */
    private function icd(array $rows): IcdAudit
    {
        return IcdAudit::check(HaitScope::Opd, $rows, $this->header->reasonCodes(), fn (IcdRow $row) => $this->hinter->hint((string) $row->docCode, $row->type)->hint);
    }
}
