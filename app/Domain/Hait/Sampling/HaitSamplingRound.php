<?php

namespace App\Domain\Hait\Sampling;

use App\Domain\Hait\HaitScope;

/** A HAIT audit round with its sampling settings and counts (hait_rounds). Status: draft → open ⇄ closed. */
final class HaitSamplingRound
{
    public function __construct(
        public int $id,
        public string $name,
        public HaitScope $scope,
        public string $periodStart,
        public string $periodEnd,
        public int $populationVisits,
        public float $samplePercent,
        public int $targetSize,
        public string $status,
        public ?string $seed,
        public ?string $drawnAt,
        public ?string $createdAt,
        public ?string $closedAt,
        public int $drawn = 0,
        public int $audited = 0,
    ) {}

    public function isDrawn(): bool
    {
        return $this->drawnAt !== null;
    }

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }
}
