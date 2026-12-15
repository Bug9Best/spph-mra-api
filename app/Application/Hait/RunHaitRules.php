<?php

namespace App\Application\Hait;

use App\Application\Shared\NotFoundException;
use App\Domain\Hait\Rules\CompiledRule;
use App\Domain\Hait\Rules\HaitRuleRepository;
use App\Domain\Hait\Rules\RuleTally;
use App\Domain\Mra\AuditLog;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\Transaction;

/**
 * Runs every active and watch rule of the batch's scope over the batch (legacy hr_run_batch, admins only): visits are read in
 * chunks, the run and its results are written in one transaction at the end. A rule whose parameters no longer check is skipped.
 */
final class RunHaitRules
{
    private const CHUNK = 5000;

    public function __construct(
        private HaitRuleRepository $rules,
        private AuditLog $log,
        private Transaction $transaction,
        private Clock $clock,
    ) {}

    /** @return array{run_id: int, cases_total: int, rules: int, skipped: list<array{code: string, reason: string}>, seconds: float} */
    public function run(int $batchId, ?string $note, int $userId): array
    {
        $started = microtime(true);
        $batch = $this->rules->findBatch($batchId) ?? throw new NotFoundException('ไม่พบชุดข้อมูล');
        $compiled = [];
        $skipped = [];
        foreach ($this->rules->rules() as $rule) {
            if (! $rule->appliesTo($batch->scope)) {
                continue;
            }
            $c = CompiledRule::compile($rule);
            if (is_string($c)) {
                $skipped[] = ['code' => $rule->code, 'reason' => $c];
            } else {
                $compiled[] = $c;
            }
        }
        if ($compiled === []) {
            throw new DomainException('ไม่มีกฎที่ใช้งานหรือเฝ้าดูสำหรับชุดข้อมูลประเภท '.$batch->scope);
        }
        $tally = new RuleTally($compiled);
        $last = 0;
        while (($visits = $this->rules->visits($batchId, $last, self::CHUNK)) !== []) {
            foreach ($visits as $v) {
                $tally->add($v);
            }
            $last = end($visits)->id;
        }
        $note = $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 255) : null;
        $runAt = $this->clock->now()->format('Y-m-d H:i:s');
        $runId = $this->transaction->run(fn () => $this->rules->saveRun($batchId, $userId, $note, $runAt, $tally));
        $this->log->record(ManageHaitRules::MODULE, $runId, $userId, 'run', null, (float) $tally->total);

        return ['run_id' => $runId, 'cases_total' => $tally->total, 'rules' => count($compiled), 'skipped' => $skipped,
            'seconds' => round(microtime(true) - $started, 2)];
    }

    public function deleteRun(int $id, int $actorId): void
    {
        if (! $this->transaction->run(fn () => $this->rules->deleteRun($id))) {
            throw new NotFoundException('ไม่พบผลการประมวลผล');
        }
        $this->log->record(ManageHaitRules::MODULE, $id, $actorId, 'delete_run', null, null);
    }
}
