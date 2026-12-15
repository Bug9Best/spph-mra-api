<?php

namespace App\Application\Hait;

use App\Application\Shared\NotFoundException;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\HaitSettings;
use App\Domain\Hait\Sampling\HaitPopulationStats;
use App\Domain\Hait\Sampling\HaitQuotaProgress;
use App\Domain\Hait\Sampling\HaitRoundRepository;
use App\Domain\Hait\Sampling\HaitRoundSample;
use App\Domain\Hait\Sampling\HaitSamplingRound;
use App\Domain\Mra\AuditListPage;
use App\Domain\Mra\AuditLog;

/**
 * The HAIT rounds (the legacy hait_rounds.php / hait_round.php). As legacy, reading a round first marks as audited the
 * drawn records an audit of the round now matches, so the counts are current.
 */
final class BrowseHaitRounds
{
    public const MODULE = 'HAIT_ROUND';

    public function __construct(
        private HaitRoundRepository $rounds,
        private HaitSettings $settings,
        private AuditLog $log,
    ) {}

    /** @return list<HaitSamplingRound> */
    public function list(?HaitScope $scope): array
    {
        foreach ($this->rounds->openIds() as $id) {
            $round = $this->rounds->find($id);
            if ($round !== null) {
                $this->rounds->syncAudited($round);
            }
        }

        return $this->rounds->list($scope);
    }

    /** @return array{round: HaitSamplingRound, progress: list<HaitQuotaProgress>, population: HaitPopulationStats} */
    public function show(int $id): array
    {
        $round = $this->round($id);
        $this->rounds->syncAudited($round);
        $round = $this->round($id);

        return [
            'round' => $round,
            'progress' => $this->rounds->progress($round),
            'population' => $this->rounds->populationStats($id),
        ];
    }

    /** @return AuditListPage<HaitRoundSample> */
    public function samples(int $id, ?string $stratum, ?string $status, int $page, int $perPage): AuditListPage
    {
        $this->rounds->syncAudited($this->round($id));

        return $this->rounds->samples($id, $stratum, $status, $page, $perPage);
    }

    /** The records to pull, for the file the staff search with; logged, as it holds HN / AN. @return list<HaitRoundSample> */
    public function export(int $id, int $actorId): array
    {
        $this->round($id);
        $samples = $this->rounds->allSamples($id);
        $this->log->record(self::MODULE, $id, $actorId, 'export_samples', null, (float) count($samples));

        return $samples;
    }

    /** @return array{percents: array{0: float, 1: float}, minimum: int} */
    public function settings(): array
    {
        return ['percents' => $this->settings->samplePercents(), 'minimum' => $this->settings->sampleMinimum()];
    }

    private function round(int $id): HaitSamplingRound
    {
        return $this->rounds->find($id) ?? throw new NotFoundException;
    }
}
