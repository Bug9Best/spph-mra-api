<?php

namespace App\Application\Hait;

use App\Application\Shared\NotFoundException;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\HaitSettings;
use App\Domain\Hait\Sampling\HaitRoundRepository;
use App\Domain\Hait\Sampling\HaitSampling;
use App\Domain\Hait\Sampling\HaitSamplingRound;
use App\Domain\Mra\AuditLog;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\Transaction;

/** Creates a draft round with its quotas, changes its size or quotas before the draw, and deletes a draft (legacy hait_round_*). */
final class SetUpHaitRound
{
    public function __construct(
        private HaitRoundRepository $rounds,
        private HaitSettings $settings,
        private AuditLog $log,
        private Transaction $transaction,
        private Clock $clock,
    ) {}

    public function create(string $name, HaitScope $scope, string $periodStart, string $periodEnd, int $population, float $percent, int $actorId): int
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) {
            throw new DomainException('กรุณากรอกชื่อรอบ (ไม่เกิน 120 ตัวอักษร)', 'name');
        }
        if ($periodStart > $periodEnd) {
            throw new DomainException('ช่วงเวลาไม่ถูกต้อง', 'period_end');
        }
        $this->checkSize($population, $percent);
        $strata = $this->rounds->strata($scope);
        if ($strata === []) {
            throw new DomainException('ยังไม่มีชั้นการสุ่ม (hait_strata) ที่ใช้งานอยู่สำหรับ '.$scope->value, 'scope');
        }
        $target = HaitSampling::targetSize($population, $percent, $this->settings->sampleMinimum());
        $round = new HaitSamplingRound(0, $name, $scope, $periodStart, $periodEnd, $population, $percent, $target, 'draft', null, null,
            $this->clock->now()->format('Y-m-d H:i:s'), null);

        $id = $this->transaction->run(function () use ($round, $strata, $target, $actorId) {
            $id = $this->rounds->create($round, $actorId);
            $this->rounds->replaceQuotas($id, $strata, HaitSampling::quotas($target, $strata));

            return $id;
        });
        $this->log->record(BrowseHaitRounds::MODULE, $id, $actorId, 'create', null, (float) $target);

        return $id;
    }

    /** New population / percentage, so a new target and quotas; only before the draw. */
    public function resize(int $id, int $population, float $percent, int $actorId): void
    {
        $round = $this->undrawn($id, 'รอบที่สุ่มรายชื่อแล้วหรือปิดแล้วเปลี่ยนจำนวนไม่ได้ (ล้างผลการสุ่มก่อน)');
        $this->checkSize($population, $percent);
        $target = HaitSampling::targetSize($population, $percent, $this->settings->sampleMinimum());
        $strata = $this->rounds->strata($round->scope);
        $this->transaction->run(function () use ($id, $population, $percent, $target, $strata) {
            $this->rounds->updateTarget($id, $population, $percent, $target);
            $this->rounds->replaceQuotas($id, $strata, HaitSampling::quotas($target, $strata));
        });
        $this->log->record(BrowseHaitRounds::MODULE, $id, $actorId, 'recompute', null, (float) $target);
    }

    /** The imported row count as the population, at the round's percentage. */
    public function resizeToPopulation(int $id, int $actorId): void
    {
        $round = $this->rounds->find($id) ?? throw new NotFoundException;
        $this->resize($id, $this->rounds->populationStats($id)->total, $round->samplePercent, $actorId);
    }

    /** @param  array<string, mixed>  $quotas  stratum code => quota; they must add up to the target */
    public function saveQuotas(int $id, array $quotas, int $actorId): void
    {
        $round = $this->undrawn($id, 'แก้โควตาได้เฉพาะรอบที่ยังไม่ได้สุ่มรายชื่อ');
        $clean = [];
        foreach (array_keys($this->rounds->quotas($id)) as $code) {
            $n = $quotas[$code] ?? null;
            if (! is_int($n) && ! (is_string($n) && ctype_digit($n))) {
                throw new DomainException('โควตาของชั้น '.$code.' ต้องเป็นจำนวนเต็มตั้งแต่ 0', 'quotas');
            }
            $clean[$code] = (int) $n;
        }
        $sum = array_sum($clean);
        if ($sum !== $round->targetSize) {
            throw new DomainException('ผลรวมโควตา ('.$sum.') ต้องเท่ากับจำนวนตัวอย่างเป้าหมาย ('.$round->targetSize.')', 'quotas');
        }
        $this->transaction->run(fn () => $this->rounds->updateQuotas($id, $clean));
        $this->log->record(BrowseHaitRounds::MODULE, $id, $actorId, 'edit_quota', null, (float) $sum);
    }

    /** Only a draft goes, with its quotas, population and sample. */
    public function delete(int $id, int $actorId): void
    {
        $round = $this->rounds->find($id) ?? throw new NotFoundException;
        if ($round->status !== 'draft') {
            throw new DomainException('ลบได้เฉพาะรอบที่ยังเป็นฉบับร่าง');
        }
        $this->transaction->run(fn () => $this->rounds->delete($id));
        $this->log->record(BrowseHaitRounds::MODULE, $id, $actorId, 'delete', null, null);
    }

    private function undrawn(int $id, string $message): HaitSamplingRound
    {
        $round = $this->rounds->find($id) ?? throw new NotFoundException;
        if ($round->isClosed() || $round->isDrawn()) {
            throw new DomainException($message);
        }

        return $round;
    }

    private function checkSize(int $population, float $percent): void
    {
        if ($population < 0 || $population > 100000000) {
            throw new DomainException('จำนวนผู้รับบริการไม่ถูกต้อง', 'population_visits');
        }
        if (! in_array($percent, $this->settings->samplePercents(), true)) {
            throw new DomainException('สัดส่วนสุ่มต้องเป็นค่ามาตรฐานหรือค่าเมื่อปริมาณมากตามการตั้งค่า', 'sample_pct');
        }
    }
}
