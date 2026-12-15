<?php

namespace App\Domain\Hait\Review;

use App\Domain\Hait\HaitScope;

/** The second reviews of ICD audits (hait_review_case, hait_icd_review) and the reviewer list (master_auditors). */
interface HaitReviewRepository
{
    /** Active reviewers, by id. @return array<int, string> */
    public function reviewers(): array;

    /** @return list<array{id: int, name: string}> newest first */
    public function rounds(HaitScope $scope): array;

    /** The newest round of the scope that has review cases, else the newest round; null when there is none. */
    public function defaultRound(HaitScope $scope): ?int;

    public function roundScope(int $roundId): ?HaitScope;

    /** The round's ICD audits that have codes: head id => first auditor id. @return array<int, int> */
    public function auditedHeads(int $roundId, HaitScope $scope): array;

    /** @return list<HaitReviewCase> */
    public function casesOfRound(int $roundId): array;

    /** Every case still waiting, oldest first. @return list<HaitReviewCase> */
    public function waiting(): array;

    public function find(int $id): ?HaitReviewCase;

    /** @param  list<array{0: int, 1: int}>  $assignments  [head id, reviewer id] */
    public function addCases(int $roundId, array $assignments, int $assignedBy, string $assignedAt): void;

    /** Deletes the round's waiting cases. */
    public function clearWaiting(int $roundId): void;

    /** Whether the reviewer already has another case on the same record (the table allows one per pair). */
    public function hasCase(int $icdHeadId, int $reviewerId, int $exceptId): bool;

    public function reassign(int $id, int $reviewerId, int $assignedBy): void;

    /** The record's codes with the reviewer's saved answers. @return list<HaitReviewRow> */
    public function rows(HaitReviewCase $case): array;

    /** @param  array<int, array{0: string, 1: ?string}>  $answers  detail id => [assessment, code] */
    public function saveAnswers(int $id, array $answers, string $reviewedAt): void;

    /** The draw's seed, percentage, record count and time, as legacy keeps them in hait_settings. @return array{seed: string, pct: string, n: string, at: string}|null */
    public function drawInfo(int $roundId): ?array;

    public function saveDrawInfo(int $roundId, string $value, int $userId): void;

    public function clearDrawInfo(int $roundId): void;
}
