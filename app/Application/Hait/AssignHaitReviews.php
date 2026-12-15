<?php

namespace App\Application\Hait;

use App\Application\Shared\NotFoundException;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\HaitSettings;
use App\Domain\Hait\Review\HaitReviewAssignment;
use App\Domain\Hait\Review\HaitReviewRepository;
use App\Domain\Hait\Sampling\HaitSampling;
use App\Domain\Mra\AuditLog;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\Transaction;

/** Drawing a round's records for a second review and handing them to reviewers (legacy hait_reviews.php, admins only). */
final class AssignHaitReviews
{
    public function __construct(
        private HaitReviewRepository $reviews,
        private HaitSettings $settings,
        private AuditLog $log,
        private Transaction $transaction,
        private Clock $clock,
    ) {}

    /**
     * Draws review_pct % of the round's ICD audits (at least one) with the seed, then deals them round-robin to the pool,
     * never to the record's first auditor; a record no one in the pool may take is left out and counted.
     *
     * @param  list<int>  $pool
     * @return array{drawn: int, candidates: int, unassigned: int, seed: string, target: int}
     */
    public function draw(int $roundId, HaitScope $scope, ?string $seed, array $pool, int $actorId): array
    {
        if ($this->reviews->roundScope($roundId) !== $scope) {
            throw new DomainException('รอบที่เลือกไม่ตรงกับประเภทผู้ป่วย', 'round_id');
        }
        if ($this->reviews->casesOfRound($roundId) !== []) {
            throw new DomainException('รอบนี้มีการสุ่มตรวจซ้ำแล้ว — ล้างรายการที่ยังไม่ตรวจก่อนหากต้องการสุ่มใหม่');
        }
        $now = $this->clock->now();
        $seed = trim((string) $seed);
        if ($seed === '') {
            $seed = 'RV'.$now->format('ymdHis').bin2hex(random_bytes(2));
        }
        $seed = mb_substr((string) preg_replace('/[^\w\-]/u', '', $seed), 0, 40);
        if ($seed === '') {
            throw new DomainException('seed ต้องเป็นตัวอักษร ตัวเลข _ หรือ - เท่านั้น', 'seed');
        }
        $reviewers = $this->reviews->reviewers();
        $pool = array_values(array_filter(array_map('intval', $pool), fn (int $id) => isset($reviewers[$id])));
        if ($pool === []) {
            throw new DomainException('กรุณาเลือกผู้ตรวจซ้ำอย่างน้อย 1 คน', 'pool');
        }
        $heads = $this->reviews->auditedHeads($roundId, $scope);
        if ($heads === []) {
            throw new DomainException('รอบนี้ยังไม่มีเวชระเบียนที่ตรวจรหัส ICD แล้ว');
        }
        $pct = $this->settings->reviewPercent();
        $target = max(1, (int) ceil(round(count($heads) * $pct / 100, 6)));
        $picked = HaitSampling::draw(array_keys($heads), $target, $seed, 'review|'.$roundId);
        $assigned = [];
        $unassigned = 0;
        foreach (HaitReviewAssignment::assign(array_map(fn (int $id) => [$id, $heads[$id]], $picked), $pool) as [$headId, $reviewerId]) {
            if ($reviewerId === null) {
                $unassigned++;
            } else {
                $assigned[] = [$headId, $reviewerId];
            }
        }
        $at = $now->format('Y-m-d H:i:s');
        $info = $seed.'|'.$pct.'|'.count($heads).'|'.$at;
        $this->transaction->run(function () use ($roundId, $assigned, $actorId, $at, $info) {
            $this->reviews->addCases($roundId, $assigned, $actorId, $at);
            $this->reviews->saveDrawInfo($roundId, $info, $actorId);
        });
        $this->log->record(BrowseHaitReviews::MODULE, $roundId, $actorId, 'draw', null, null);

        return ['drawn' => count($assigned), 'candidates' => count($heads), 'unassigned' => $unassigned, 'seed' => $seed, 'target' => $target];
    }

    /** Only while no case of the round is done. */
    public function clear(int $roundId, int $actorId): void
    {
        foreach ($this->reviews->casesOfRound($roundId) as $case) {
            if ($case->isDone()) {
                throw new DomainException('มีเคสที่ตรวจซ้ำเสร็จแล้ว ไม่สามารถล้างได้');
            }
        }
        $this->transaction->run(function () use ($roundId) {
            $this->reviews->clearWaiting($roundId);
            $this->reviews->clearDrawInfo($roundId);
        });
        $this->log->record(BrowseHaitReviews::MODULE, $roundId, $actorId, 'clear', null, null);
    }

    public function reassign(int $id, int $reviewerId, int $actorId): void
    {
        $case = $this->reviews->find($id) ?? throw new NotFoundException('ไม่พบเคส');
        if ($case->isDone()) {
            throw new DomainException('เคสที่ตรวจเสร็จแล้วเปลี่ยนผู้ตรวจไม่ได้');
        }
        if (! isset($this->reviews->reviewers()[$reviewerId])) {
            throw new DomainException('ผู้ตรวจที่เลือกไม่ถูกต้อง', 'reviewer_id');
        }
        if ($reviewerId === $case->firstAuditorId) {
            throw new DomainException('ผู้ตรวจซ้ำต้องไม่ใช่ผู้ตรวจคนแรกของเวชระเบียนนี้', 'reviewer_id');
        }
        if ($this->reviews->hasCase($case->icdHeadId, $reviewerId, $id)) {
            throw new DomainException('ผู้ตรวจคนนี้ถูกมอบหมายเวชระเบียนนี้แล้ว', 'reviewer_id');
        }
        $this->reviews->reassign($id, $reviewerId, $actorId);
        $this->log->record(BrowseHaitReviews::MODULE, $id, $actorId, 'reassign', null, null);
    }
}
