<?php

namespace App\Domain\Hait\Report;

use App\Domain\Hait\HaitScope;

/** The reads behind the HAIT reports: counts and averages only, except the agreement rows (admins). */
interface HaitReportRepository
{
    /** The latest visit / discharge date of any HAIT audit; null with none. */
    public function latestAuditDate(): ?string;

    /** HAIT audits (A1, A3 and ICD) dated in the range. */
    public function auditCount(string $start, string $end): int;

    /**
     * Rounds whose period overlaps the range (plus $alsoId), in the given order.
     *
     * @return list<array{id: int, name: string, scope: string, status: string, period_start: string, period_end: string, target_n: int}>
     */
    public function roundsOverlapping(string $start, string $end, ?HaitScope $scope, ?int $alsoId, bool $newestFirst): array;

    /** @return array<int, string> id => name, every round */
    public function roundNames(): array;

    /** @param list<int> $ids @return array<int, array{drawn: int, audited: int}> */
    public function sampleCounts(array $ids): array;

    /** Mean A1 (OPD rounds) / A3 (IPD rounds) % of the scored records of each round. @param list<int> $ids @return array<int, array{n: int, mean: float}> */
    public function recordQuality(array $ids): array;

    /** @param list<int> $ids @return array<int, array{n: int, mean: float, codes: int, correct: int}> */
    public function icdAccuracy(array $ids): array;

    /** Assessment letters given in each round (Y included). @param list<int> $ids @return array<int, array<string, int>> */
    public function letters(array $ids): array;

    /**
     * Plans created in the range, plus every plan still open or in progress.
     *
     * @return list<array{id: int, scope: string, source: string, status: string, problem: string, owner_name: string|null, due_date: string|null, round_id: int|null, reaudit_round_id: int|null, created_at: string, closed_at: string|null}>
     */
    public function actions(string $start, string $end, ?HaitScope $scope): array;

    /** A round's mean A1/A3 % and its % of correct ICD codes; null parts when it has none. @return array{record: float|null, icd: float|null} */
    public function roundMetrics(HaitScope $scope, int $roundId): array;

    /**
     * Every code a reviewer finished, with both letters; by round, else by visit date.
     *
     * @return list<array{case_id: int, hn: string, an: string|null, visit_date: string|null, doc_code: string|null, a: string, a_code: string|null, b: string, b_code: string|null, first_name: string|null, reviewer_name: string|null}>
     */
    public function reviewedCodes(HaitScope $scope, ?string $start, ?string $end, ?int $roundId): array;
}
