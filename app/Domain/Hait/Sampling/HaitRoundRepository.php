<?php

namespace App\Domain\Hait\Sampling;

use App\Domain\Hait\HaitScope;
use App\Domain\Mra\AuditListPage;

/** The HAIT rounds and their strata, quotas, population and sample (hait_rounds, hait_strata, hait_round_*). */
interface HaitRoundRepository
{
    /** Newest first, with the drawn and audited counts. @return list<HaitSamplingRound> */
    public function list(?HaitScope $scope): array;

    public function find(int $id): ?HaitSamplingRound;

    /** @return list<int> */
    public function openIds(): array;

    /** The active strata of a scope, in display order. @return list<HaitStratum> */
    public function strata(HaitScope $scope): array;

    public function create(HaitSamplingRound $round, int $createdBy): int;

    public function updateTarget(int $id, int $population, float $percent, int $target): void;

    /**
     * @param  list<HaitStratum>  $strata
     * @param  array<string, int>  $quotas  stratum code => quota
     */
    public function replaceQuotas(int $id, array $strata, array $quotas): void;

    /** @return array<string, int> stratum code => quota, by code */
    public function quotas(int $id): array;

    /** @param  array<string, int>  $quotas */
    public function updateQuotas(int $id, array $quotas): void;

    /** @param  list<array{hn: string, vn: ?string, an: ?string, visit_date: ?string, pdx_code: ?string, stratum_code: ?string, eligible: bool}>  $rows */
    public function replacePopulation(int $id, array $rows): void;

    public function deletePopulation(int $id): int;

    public function populationStats(int $id): HaitPopulationStats;

    /** The ids that can be drawn, by stratum. @return array<string, list<int>> */
    public function eligiblePopulation(int $id): array;

    /** @return array<string, int> status => count */
    public function sampleCounts(int $id): array;

    /** @param  array<string, list<int>>  $ids  stratum code => population ids */
    public function replaceSample(int $id, array $ids, string $seed, string $drawnAt): void;

    public function clearSample(int $id): void;

    public function setStatus(int $id, string $status, ?string $closedAt): void;

    public function delete(int $id): void;

    /** Skips or restores a record that is not audited; false when there is none such. */
    public function setSampleStatus(int $id, int $sampleId, string $status, ?string $reason): bool;

    /** Marks as audited the drawn records an audit of the round matches; the number newly marked. */
    public function syncAudited(HaitSamplingRound $round): int;

    /** @return list<HaitQuotaProgress> */
    public function progress(HaitSamplingRound $round): array;

    /** @return AuditListPage<HaitRoundSample> */
    public function samples(int $id, ?string $stratum, ?string $status, int $page, int $perPage): AuditListPage;

    /** @return list<HaitRoundSample> */
    public function allSamples(int $id): array;
}
