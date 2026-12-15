<?php

namespace App\Domain\Hait;

/** An audit round (hait_rounds): a sampled period of one scope; entries may pick an open one. */
final class HaitRound
{
    public function __construct(
        public int $id,
        public string $name,
        public HaitScope $scope,
        public string $periodStart,
        public string $periodEnd,
        public string $status,
    ) {}
}
