<?php

namespace App\Domain\Hait\Sampling;

/** One stratum of a round: its quota, the eligible population, and how many were drawn, audited and skipped. Counts only. */
final class HaitQuotaProgress
{
    public function __construct(
        public string $code,
        public string $label,
        public float $quotaPercent,
        public int $quota,
        public int $population,
        public int $drawn,
        public int $audited,
        public int $skipped,
    ) {}

    public function remaining(): int
    {
        return max(0, $this->quota - $this->audited);
    }

    public function shortage(): int
    {
        return max(0, $this->quota - $this->drawn);
    }
}
