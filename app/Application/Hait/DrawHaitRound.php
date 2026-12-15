<?php

namespace App\Application\Hait;

use App\Application\Shared\NotFoundException;
use App\Domain\Hait\Sampling\HaitRoundRepository;
use App\Domain\Hait\Sampling\HaitSampling;
use App\Domain\Hait\Sampling\HaitSamplingRound;
use App\Domain\Mra\AuditLog;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\Transaction;

/** The seeded draw of a round, its undoing, the round's status, and skipping a drawn record (legacy hait_round_*). */
final class DrawHaitRound
{
    public function __construct(
        private HaitRoundRepository $rounds,
        private AuditLog $log,
        private Transaction $transaction,
        private Clock $clock,
    ) {}

    /**
     * Draws each stratum's quota; a short stratum gives what it has and is not made up elsewhere.
     *
     * @return array{seed: string, total: int, strata: array<string, array{quota: int, available: int, drawn: int, shortage: int}>}
     */
    public function draw(int $id, ?string $seed, int $actorId): array
    {
        $round = $this->round($id);
        if ($round->isClosed()) {
            throw new DomainException('รอบปิดแล้ว สุ่มไม่ได้');
        }
        $seed = trim((string) $seed);
        if ($seed === '') {
            $seed = bin2hex(random_bytes(6));
        }
        if (mb_strlen($seed) > 40) {
            throw new DomainException('seed ยาวเกิน 40 ตัวอักษร', 'seed');
        }
        $counts = $this->rounds->sampleCounts($id);
        if (($counts['audited'] ?? 0) + ($counts['skipped'] ?? 0) > 0) {
            throw new DomainException('มีรายการที่ตรวจแล้วหรือข้ามแล้ว สุ่มใหม่ไม่ได้ (ล้างผลการสุ่มไม่ได้เมื่อมีรายการตรวจแล้ว)');
        }
        $population = $this->rounds->eligiblePopulation($id);
        if ($population === []) {
            throw new DomainException('ยังไม่มีรายชื่อประชากร — นำเข้าไฟล์ CSV ก่อนสุ่ม');
        }
        $quotas = $this->rounds->quotas($id);
        ksort($quotas);
        $picked = [];
        $strata = [];
        foreach ($quotas as $code => $n) {
            $ids = HaitSampling::draw($population[$code] ?? [], $n, $seed, (string) $code);
            $picked[$code] = $ids;
            $strata[$code] = ['quota' => $n, 'available' => count($population[$code] ?? []), 'drawn' => count($ids), 'shortage' => max(0, $n - count($ids))];
        }
        $total = array_sum(array_map('count', $picked));
        $now = $this->clock->now()->format('Y-m-d H:i:s');
        $this->transaction->run(fn () => $this->rounds->replaceSample($id, $picked, $seed, $now));
        $this->log->record(BrowseHaitRounds::MODULE, $id, $actorId, 'draw', null, (float) $total);

        return ['seed' => $seed, 'total' => $total, 'strata' => $strata];
    }

    /** Only while nothing is audited; the round goes back to draft. */
    public function clear(int $id, int $actorId): void
    {
        $round = $this->round($id);
        if ($round->isClosed()) {
            throw new DomainException('ล้างผลการสุ่มไม่ได้ (รอบปิดแล้ว)');
        }
        if (($this->rounds->sampleCounts($id)['audited'] ?? 0) > 0) {
            throw new DomainException('มีรายการที่ตรวจแล้ว ล้างผลการสุ่มไม่ได้');
        }
        $this->transaction->run(fn () => $this->rounds->clearSample($id));
        $this->log->record(BrowseHaitRounds::MODULE, $id, $actorId, 'clear_draw', null, null);
    }

    /** draft → open (once drawn), open → closed, closed → open. Only open rounds show in the audit forms. */
    public function setStatus(int $id, string $to, int $actorId): void
    {
        $round = $this->round($id);
        $from = $round->status;
        $allowed = ($from === 'draft' && $to === 'open') || ($from === 'open' && $to === 'closed') || ($from === 'closed' && $to === 'open');
        if (! $allowed) {
            throw new DomainException('เปลี่ยนสถานะจาก '.$from.' เป็น '.$to.' ไม่ได้', 'status');
        }
        if ($to === 'open' && ! $round->isDrawn()) {
            throw new DomainException('ต้องสุ่มรายชื่อก่อนจึงจะเปิดรอบได้', 'status');
        }
        $this->rounds->setStatus($id, $to, $to === 'closed' ? $this->clock->now()->format('Y-m-d H:i:s') : null);
        $this->log->record(BrowseHaitRounds::MODULE, $id, $actorId, 'status_'.$to, null, null);
    }

    /** Skips a drawn record with a reason, or puts it back; an audited record is derived and stays. */
    public function setSampleStatus(int $id, int $sampleId, string $status, string $reason, int $actorId): void
    {
        $round = $this->round($id);
        if ($round->isClosed()) {
            throw new DomainException('รอบปิดแล้ว แก้ไขไม่ได้ (เปิดรอบใหม่ก่อน)');
        }
        $reason = trim($reason);
        if (! in_array($status, ['drawn', 'skipped'], true)) {
            throw new DomainException('สถานะไม่ถูกต้อง', 'status');
        }
        if ($status === 'skipped' && ($reason === '' || mb_strlen($reason) > 255)) {
            throw new DomainException('กรุณาระบุเหตุผลที่ข้าม (ไม่เกิน 255 ตัวอักษร)', 'skip_reason');
        }
        if (! $this->rounds->setSampleStatus($id, $sampleId, $status, $status === 'skipped' ? $reason : null)) {
            throw new DomainException('ไม่พบรายการ หรือรายการนี้ตรวจแล้ว');
        }
        $this->log->record(BrowseHaitRounds::MODULE, $id, $actorId, 'sample_'.$status, null, (float) $sampleId);
    }

    private function round(int $id): HaitSamplingRound
    {
        return $this->rounds->find($id) ?? throw new NotFoundException;
    }
}
