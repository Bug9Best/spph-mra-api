<?php

namespace App\Domain\Hait\Sampling;

/** A sampling stratum (hait_strata): a group of principal diagnoses and its share of a round's sample. */
final class HaitStratum
{
    public function __construct(
        public string $code,
        public string $label,
        /** "INCLUDE[,INCLUDE...][!EXCLUDE[,EXCLUDE...]]": a prefix (A, O80), a range (D50-D89) or OTHER. */
        public string $pattern,
        public float $quotaPercent,
    ) {}
}
