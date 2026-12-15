<?php

namespace App\Application\Hait;

use App\Application\Shared\NotFoundException;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\HaitSettings;
use App\Domain\Hait\Review\HaitReviewCase;
use App\Domain\Hait\Review\HaitReviewRepository;
use App\Domain\Hait\Review\HaitReviewRow;

/**
 * The second-review lists (legacy hait_reviews.php): admins see a round's cases with HN / AN and the first auditor;
 * everyone else sees only the waiting cases. The blind form shows a record's codes without the first auditor's results.
 */
final class BrowseHaitReviews
{
    public const MODULE = 'HAIT_REVIEW';

    public function __construct(
        private HaitReviewRepository $reviews,
        private HaitSettings $settings,
    ) {}

    /**
     * A scope's rounds and, for the chosen round (or the default one when none is asked for), its cases and draw.
     *
     * @return array{scope: HaitScope, rounds: list<array{id: int, name: string}>, round_id: ?int, cases: list<HaitReviewCase>, heads: int, draw: array{seed: string, pct: string, n: string, at: string}|null, review_pct: float, reviewers: array<int, string>}
     */
    public function round(HaitScope $scope, ?int $roundId): array
    {
        $rounds = $this->reviews->rounds($scope);
        $ids = array_column($rounds, 'id');
        if ($roundId === null) {
            $roundId = $this->reviews->defaultRound($scope);
        }
        if ($roundId !== null && ! in_array($roundId, $ids, true)) {
            $roundId = null;
        }

        return [
            'scope' => $scope,
            'rounds' => $rounds,
            'round_id' => $roundId,
            'cases' => $roundId !== null ? $this->reviews->casesOfRound($roundId) : [],
            'heads' => $roundId !== null ? count($this->reviews->auditedHeads($roundId, $scope)) : 0,
            'draw' => $roundId !== null ? $this->reviews->drawInfo($roundId) : null,
            'review_pct' => $this->settings->reviewPercent(),
            'reviewers' => $this->reviews->reviewers(),
        ];
    }

    /** @return list<HaitReviewCase> */
    public function waiting(): array
    {
        return $this->reviews->waiting();
    }

    /**
     * The blind form: the case, its codes with the reviewer's saved answers, and whether this user may still change it.
     *
     * @return array{case: HaitReviewCase, rows: list<HaitReviewRow>, locked: bool}
     */
    public function show(int $id, bool $isAdmin): array
    {
        $case = $this->reviews->find($id) ?? throw new NotFoundException('ไม่พบเคสตรวจซ้ำที่ต้องการ');

        return ['case' => $case, 'rows' => $this->reviews->rows($case), 'locked' => $case->isDone() && ! $isAdmin];
    }
}
