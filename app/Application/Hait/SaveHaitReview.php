<?php

namespace App\Application\Hait;

use App\Application\Shared\NotFoundException;
use App\Domain\Hait\IcdCode;
use App\Domain\Hait\Review\HaitReviewCase;
use App\Domain\Hait\Review\HaitReviewRepository;
use App\Domain\Mra\AuditLog;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\Transaction;

/**
 * Saving a blind second review (legacy hait_review_entry.php): every code needs an assessment its type allows,
 * the person saving confirms they are the assigned reviewer, and a finished case stays locked except for admins.
 */
final class SaveHaitReview
{
    public function __construct(
        private HaitReviewRepository $reviews,
        private AuditLog $log,
        private Transaction $transaction,
        private Clock $clock,
    ) {}

    /** @param  array<int, array{assessment: ?string, audit_code: ?string}>  $answers  detail id => answer */
    public function save(int $id, int $reviewerId, array $answers, bool $isAdmin, int $actorId): HaitReviewCase
    {
        $case = $this->reviews->find($id) ?? throw new NotFoundException('ไม่พบเคสตรวจซ้ำที่ต้องการ');
        if ($case->isDone() && ! $isAdmin) {
            throw new DomainException('เคสนี้ตรวจซ้ำเสร็จแล้ว');
        }
        if ($reviewerId !== $case->reviewerId) {
            throw new DomainException('กรุณายืนยันตัวตนผู้ตรวจ ("ฉันคือผู้ตรวจ") ให้ตรงกับผู้ที่ได้รับมอบหมาย', 'reviewer_id');
        }
        $rows = $this->reviews->rows($case);
        if ($rows === []) {
            throw new DomainException('เวชระเบียนนี้ไม่มีรายการรหัส');
        }
        $save = [];
        foreach ($rows as $row) {
            $answer = $answers[$row->detailId] ?? [];
            $assessment = strtoupper(trim((string) ($answer['assessment'] ?? '')));
            if (! isset($row->type->assessments()[$assessment])) {
                throw new DomainException('กรุณาเลือกผลการประเมินให้ครบทุกรายการ (รายการ '.$row->seq.' '.$row->docCode.')', 'answers');
            }
            $code = IcdCode::normalize(mb_substr((string) ($answer['audit_code'] ?? ''), 0, 20));
            if ($code !== '' && ! preg_match('/^[A-Z0-9]{1,20}$/', $code)) {
                throw new DomainException('รูปแบบรหัสที่ผู้ตรวจให้ไม่ถูกต้อง: '.$code, 'answers');
            }
            $save[$row->detailId] = [$assessment, $code === '' ? null : $code];
        }
        $at = $this->clock->now()->format('Y-m-d H:i:s');
        $this->transaction->run(fn () => $this->reviews->saveAnswers($id, $save, $at));
        $this->log->record(BrowseHaitReviews::MODULE, $id, $actorId, 'review', null, null);

        return $case;
    }
}
