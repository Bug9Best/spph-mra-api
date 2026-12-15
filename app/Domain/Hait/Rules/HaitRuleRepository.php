<?php

namespace App\Domain\Hait\Rules;

/** The rules, the imported code batches and the runs with their results. */
interface HaitRuleRepository
{
    /** @return list<HaitRule> in display order */
    public function rules(): array;

    public function findRule(int $id): ?HaitRule;

    public function saveRule(int $id, string $mode, string $severity, string $paramsJson): void;

    /** @return list<HaitDxBatch> newest first, with their run counts */
    public function batches(): array;

    public function findBatch(int $id): ?HaitDxBatch;

    public function createBatch(string $name, string $scope, ?string $note, int $userId, string $createdAt): int;

    /**
     * @param  list<array{hn: string, vn: ?string, an: ?string, date: ?string, sex: ?int, age: ?int, dept: ?string}>  $visits
     * @return list<int> the new ids, in the same order
     */
    public function addVisits(int $batchId, array $visits): array;

    /** @param  list<array{visit_id: int, kind: string, code: string, dx_type: ?string, seq: ?int}>  $codes */
    public function addCodes(int $batchId, array $codes): void;

    public function finishBatch(int $id, int $visits, int $codes, ?string $periodStart, ?string $periodEnd): void;

    /** Deletes the batch with its visits, codes, runs, results and stored cases. */
    public function deleteBatch(int $id): bool;

    /** @return list<RuleVisit> the next visits after the id, with their codes */
    public function visits(int $batchId, int $afterId, int $limit): array;

    public function saveRun(int $batchId, int $userId, ?string $note, string $runAt, RuleTally $tally): int;

    /** @return list<HaitRuleRun> newest first */
    public function runs(int $limit): array;

    public function findRun(int $id): ?HaitRuleRun;

    /** @return list<HaitRuleResult> in the rules' display order */
    public function results(int $runId): array;

    /** @return array<string, array{total: int, found: array<int, int>}> clinic => counts */
    public function deptResults(int $runId): array;

    /** @param  list<int>  $runIds @return array<int, array<int, array{found: int, total: int, mode: string}>> rule id => run id => result */
    public function resultsOfRuns(array $runIds): array;

    /** @return list<array{hn: string, vn: ?string, an: ?string, visit_date: ?string, sex: ?int, age: ?int, dept: ?string, detail: ?string}> */
    public function violations(int $runId, int $ruleId, int $limit): array;

    public function deleteRun(int $id): bool;
}
