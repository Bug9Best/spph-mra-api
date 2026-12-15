<?php

namespace App\Domain\Hait\Sampling;

/** The imported population of a round: every row, those that can be drawn, those excluded, those without a stratum. */
final class HaitPopulationStats
{
    public function __construct(
        public int $total,
        public int $eligible,
        public int $ineligible,
        public int $noStratum,
    ) {}
}
