<?php

namespace App\Domain\Hait\Report;

use App\Domain\Hait\HaitScope;

/** The reads behind the HAIT quality reports (accuracy, clinic compare, summary, executive summary) and the summary's notes. */
interface HaitQualityRepository
{
    /**
     * One row per audited ICD record (records without a code row are left out); dated in the range when one is given,
     * of one round when $roundId is given.
     *
     * @return list<array{ym: string, dept_id: int|null, ward_id: int|null, coder_id: int|null, doctor_id: int|null, round_id: int|null, n: int, y: int, np: int, yp: int, e: array<string, int>}>
     */
    public function icdHeads(HaitScope $scope, ?string $start, ?string $end, ?int $roundId): array;

    /** Scored A1 (OPD) / A3 (IPD) records: how many and their mean %. @return array{n: int, mean: float|null} */
    public function recordSummary(HaitScope $scope, ?string $start, ?string $end, ?int $roundId): array;

    /** The same per clinic, ward or doctor ('0' = none given). @param 'dept_id'|'ward_id'|'doctor_id' $column @return array<string, array{n: int, mean: float}> */
    public function recordByUnit(HaitScope $scope, string $start, string $end, ?int $roundId, string $column): array;

    /** The same per round. @param list<int> $ids @return array<int, array{n: int, mean: float}> */
    public function recordByRound(HaitScope $scope, array $ids): array;

    /** Per topic: rows not marked NA and their summed score. @return array<int, array{n: int, score: float}> */
    public function topicScores(HaitScope $scope, ?string $start, ?string $end, ?int $roundId): array;

    /**
     * Per clinic, ward or doctor ('0' = none given) and topic: rows not marked NA and their summed score.
     *
     * @param  'dept_id'|'ward_id'|'doctor_id'  $column
     * @return list<array{group: string, topic_id: int, n: int, score: float}>
     */
    public function topicScoresByUnit(HaitScope $scope, string $start, string $end, ?int $roundId, string $column): array;

    /** The % of every A1 (OPD) / A3 (IPD) record, with its month and round. @return list<array{ym: string, round_id: int|null, pct: float}> */
    public function recordPercents(HaitScope $scope, ?string $start, ?string $end, ?int $roundId): array;

    /**
     * ICD codes the auditor judged wrong (not Y) and gave both the chart's code and the right one for.
     *
     * @return list<array{session_id: int, doc_code: string, audit_code: string, letter: string, procedure: bool}>
     */
    public function correctedCodes(HaitScope $scope, string $start, string $end, ?int $roundId): array;

    /** Titles of codes, ICD-10 first then ICD-9. @param list<string> $codes @return array<string, string> */
    public function codeTitles(array $codes): array;

    /** @param 'dept'|'ward'|'doctor'|'coder' $unit @return array<int, string> id => name */
    public function unitNames(string $unit): array;

    /**
     * The latest rule-check run of every batch of the scope that overlaps the range, summed per clinic name.
     *
     * @return array{runs: int, depts: array<string, array{found: int, total: int}>}
     */
    public function ruleTotalsByDept(HaitScope $scope, string $start, string $end): array;

    /** Of the given rounds, those with an A1/A3 or ICD record of the scope. @param list<int> $ids @return list<int> */
    public function roundsWithAudits(HaitScope $scope, array $ids): array;

    /** Plans of the scope still open or in progress, and how many of them are past due. @return array{open: int, doing: int, overdue: int} */
    public function openActions(HaitScope $scope, string $today): array;

    /**
     * The summary's problem / cause / solution: one per round, or per period when there is no round.
     *
     * @return array{problem: string, cause: string, solution: string, updated_at: string|null, updated_by: string|null}|null
     */
    public function note(HaitScope $scope, ?int $roundId, string $start, string $end): ?array;

    /** The newest round of the scope that has a note; null with none. */
    public function latestNotedRound(HaitScope $scope): ?int;

    public function saveNote(HaitScope $scope, ?int $roundId, string $start, string $end, string $problem, string $cause, string $solution, ?int $userId): void;
}
