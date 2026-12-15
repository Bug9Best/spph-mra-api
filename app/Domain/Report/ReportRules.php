<?php

namespace App\Domain\Report;

/** The thresholds every MRA report shares. */
final class ReportRules
{
    /** A case passes at this percent or more. */
    public const PASS_PERCENT = 80.0;

    /** Person-level figures are shown only for people with at least this many cases. */
    public const MIN_CASES = 5;

    public static function percent(float|int $part, float|int $whole, int $decimals = 2): ?float
    {
        return $whole > 0 ? round($part / $whole * 100, $decimals) : null;
    }

    /** Topic names on the OPD master carry their number ("1. Patient's Profile"); reports show the name alone. */
    public static function topicName(string $name): string
    {
        return trim((string) preg_replace('/^\d+\.\s*/u', '', $name));
    }

    /**
     * The mean of percents stored to 2 decimals, worked out in whole cents so it rounds as MySQL's
     * ROUND(AVG(decimal), 2) did for legacy; 0 when there are none.
     *
     * @param  list<float>  $percents
     */
    public static function storedMean(array $percents): float
    {
        if ($percents === []) {
            return 0.0;
        }
        $cents = array_sum(array_map(fn (float $p) => (int) round($p * 100), $percents));

        return round(round($cents / count($percents) / 100, 6), 2);
    }
}
