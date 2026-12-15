<?php

namespace App\Application\Hait;

use App\Application\Shared\NotFoundException;
use App\Domain\Hait\HaitIcdRepository;
use App\Domain\Hait\HaitIpdCase;
use App\Domain\Hait\HaitIpdRepository;
use App\Domain\Hait\HaitOpdRepository;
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
 * Creates or updates an IPD case with its A3 form, its A4 ICD form, or both, as the legacy save_combined_ipd.php /
 * save_hait_ipd.php: one A3 per AN, the admit date not after the discharge, the A4 found by the AN (an A4 saved
 * alone before the A3 is taken in), a form left out keeps what is saved while its header follows the case,
 * and each form's score change is logged.
 */
final class SaveHaitIpdCase
{
    public function __construct(
        private HaitIpdRepository $cases,
        private HaitIcdRepository $icdAudits,
        private HaitOpdRepository $hait,
        private HaitHeaderCheck $header,
        private IcdHinter $hinter,
        private AuditLog $log,
        private Transaction $transaction,
        private Clock $clock,
    ) {}

    /**
     * @param  list<HaitTopicScore>|null  $a3  null leaves the saved A3 form as it is (required on a new case)
     * @param  list<IcdRow>|null  $icd  null leaves the saved A4 form as it is
     */
    public function execute(?int $id, HaitIpdCase $case, ?array $a3, ?array $icd, int $actorId): HaitIpdCase
    {
        $existing = $id !== null ? ($this->cases->find($id) ?? throw new NotFoundException) : null;
        if ($existing === null && $a3 === null) {
            throw new DomainException('กรุณาบันทึกแบบ A3', 'a3');
        }
        $case->id = $id;
        $case->recorderId = $existing?->recorderId ?? $actorId;
        $case->updatedBy = $existing !== null ? $actorId : null;
        $case->auditDate ??= $existing?->auditDate ?? $this->clock->now()->format('Y-m-d');

        $this->check($case, $existing);
        $case->icdId = $this->icdId($case, $existing);
        $case->a3 = $a3 !== null ? RecordQuality::score($this->hait->topics(HaitScope::Ipd), $a3) : null;
        $case->icd = $icd !== null
            ? IcdAudit::check(HaitScope::Ipd, $icd, $this->header->reasonCodes(), fn (IcdRow $row) => $this->hinter->hint((string) $row->docCode, $row->type)->hint)
            : null;
        $icdBefore = $case->icdId !== null && $case->icd !== null ? $this->icdAccuracy($case->icdId, $existing) : null;

        $savedId = $this->transaction->run(function () use ($case, $existing, $actorId, $icdBefore) {
            $hadIcd = $case->icdId !== null;
            $savedId = $this->cases->save($case);
            if ($case->a3 !== null) {
                $this->log->record(HaitScope::Ipd->recordModule(), $savedId, $actorId, $existing === null ? 'create' : 'update',
                    $existing?->a3?->totalPercent, $case->a3->totalPercent);
            }
            if ($case->icd !== null) {
                $this->log->record(HaitScope::Ipd->icdModule(), (int) $case->icdId, $actorId, $hadIcd ? 'update' : 'create',
                    $icdBefore, $case->icd->accuracy);
            }

            return $savedId;
        });

        return $this->cases->find($savedId);
    }

    private function check(HaitIpdCase $case, ?HaitIpdCase $existing): void
    {
        $this->header->auditor($case->auditorId);
        $this->header->doctor($case->doctorId);
        $this->header->coder($case->coderId);
        $this->header->ward($case->wardId);
        $this->header->round($case->roundId, HaitScope::Ipd, $existing?->roundId);
        if ($case->admitDate !== null && $case->admitDate > $case->dischargeDate) {
            throw new DomainException('วันที่ Admit ต้องไม่หลังวันที่จำหน่าย', 'admit_date');
        }
        if ($this->cases->anTaken($case->an, $case->id)) {
            throw new DomainException("AN {$case->an} มีการบันทึกการตรวจแล้ว ไม่สามารถบันทึกซ้ำได้", 'an');
        }
    }

    /** The case's A4: its own, else one saved alone under the AN; two different ones cannot be merged. */
    private function icdId(HaitIpdCase $case, ?HaitIpdCase $existing): ?int
    {
        $own = $existing?->icdId;
        $underAn = $existing?->an === $case->an ? $own : $this->cases->icdIdForAn($case->an);
        if ($own !== null && $underAn !== null && $own !== $underAn) {
            throw new DomainException("AN {$case->an} มีผลตรวจรหัส ICD (A4) บันทึกไว้แล้ว กรุณาเปิดรายการเดิมแก้ไข หรือใช้ AN อื่น", 'an');
        }

        return $own ?? $underAn;
    }

    /** The A4's accuracy before this save: from the case, or from the A4 saved alone that the case takes in. */
    private function icdAccuracy(int $icdId, ?HaitIpdCase $existing): ?float
    {
        if ($existing?->icdId === $icdId) {
            return $existing->icd?->accuracy;
        }

        return $this->icdAudits->find($icdId)?->icd?->accuracy;
    }
}
