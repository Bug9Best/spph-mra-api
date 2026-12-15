<?php

namespace App\Domain\Hait\Sampling;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Stratified random sampling of a HAIT round (manual pp.7, 16), as the legacy includes/hait_sampling.php:
 * the target size, its split over the strata, the stratum of a diagnosis and the seeded draw.
 * The draw uses the same engine and seed as legacy, so a seed drawn there gives the same records here.
 */
final class HaitSampling
{
    /** max(min, ceil(population × percent / 100)), never more than the population itself. */
    public static function targetSize(int $population, float $percent, int $minimum): int
    {
        if ($population <= 0) {
            return 0;
        }
        // round(…, 6) guards against float noise such as 1000 × 3 / 100 = 30.000000000000004.
        $n = max($minimum, (int) ceil(round($population * $percent / 100, 6)));

        return min($n, $population);
    }

    /**
     * Splits $target over the strata by the largest remainder, so the quotas add up to $target exactly.
     *
     * @param  list<HaitStratum>  $strata  in display order, which breaks ties
     * @return array<string, int> stratum code => quota
     */
    public static function quotas(int $target, array $strata): array
    {
        $out = [];
        $weights = [];
        foreach ($strata as $s) {
            $out[$s->code] = 0;
            $weights[$s->code] = max(0.0, $s->quotaPercent);
        }
        $sum = array_sum($weights);
        if ($target <= 0 || $sum <= 0) {
            return $out;
        }
        $remainders = [];
        $given = 0;
        $position = 0;
        foreach ($weights as $code => $weight) {
            $ideal = $target * $weight / $sum;
            $floor = (int) floor($ideal + 1e-9);
            $out[$code] = $floor;
            $given += $floor;
            if ($weight > 0) {
                $remainders[] = [$code, round($ideal - $floor, 9), $position, $weight];
            }
            $position++;
        }
        // Largest remainder first; ties go to the larger weight, then to the list order.
        usort($remainders, fn (array $a, array $b) => ($b[1] <=> $a[1]) ?: (($b[3] <=> $a[3]) ?: ($a[2] <=> $b[2])));
        for ($i = 0; $i < $target - $given && $i < count($remainders); $i++) {
            $out[$remainders[$i][0]]++;
        }

        return $out;
    }

    /** A diagnosis code without dots, spaces or hyphens, in upper case. */
    public static function normalizeCode(?string $code): string
    {
        return strtoupper((string) preg_replace('/[\s.\-]/u', '', trim((string) $code)));
    }

    /**
     * The stratum of a principal diagnosis: the first stratum one of whose tokens matches, else the OTHER stratum.
     * An excluded code keeps its stratum but cannot be drawn; an empty code, or one no stratum takes, has none.
     *
     * @param  list<HaitStratum>  $strata
     * @return array{stratum: ?string, eligible: bool}
     */
    public static function assign(?string $code, array $strata): array
    {
        $code = self::normalizeCode($code);
        if ($code === '') {
            return ['stratum' => null, 'eligible' => false];
        }
        $hit = null;
        $other = null;
        foreach ($strata as $s) {
            $pattern = self::parsePattern($s->pattern);
            if ($pattern['other']) {
                $other ??= [$s->code, $pattern['exclude']];
            }
            if ($hit === null && self::matchesAny($pattern['include'], $code)) {
                $hit = [$s->code, $pattern['exclude']];
            }
        }
        $hit ??= $other;
        if ($hit === null) {
            return ['stratum' => null, 'eligible' => false];
        }

        return ['stratum' => $hit[0], 'eligible' => ! self::matchesAny($hit[1], $code)];
    }

    /**
     * Draws $n ids without replacement, the same way every time for ($seed, $salt); all of them when $n covers them.
     *
     * @param  list<int>  $ids
     * @return list<int> ascending
     */
    public static function draw(array $ids, int $n, string $seed, string $salt = ''): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        if ($n <= 0) {
            return [];
        }
        if ($n >= count($ids)) {
            return $ids;
        }
        $randomizer = new Randomizer(new Mt19937(crc32($seed.'|'.$salt)));
        $picked = array_slice($randomizer->shuffleArray($ids), 0, $n);
        sort($picked);

        return $picked;
    }

    /**
     * @return array{include: list<array<string, mixed>>, exclude: list<array<string, mixed>>, other: bool}
     */
    private static function parsePattern(string $pattern): array
    {
        $parts = explode('!', $pattern, 2);
        $out = ['include' => [], 'exclude' => [], 'other' => false];
        foreach (['include' => $parts[0], 'exclude' => $parts[1] ?? ''] as $key => $text) {
            foreach (explode(',', $text) as $raw) {
                $token = strtoupper((string) preg_replace('/[\s.]/', '', $raw));
                if ($token === '') {
                    continue;
                }
                if ($token === 'OTHER') {
                    $out['other'] = $out['other'] || $key === 'include';

                    continue;
                }
                if (preg_match('/^([A-Z0-9]+)-([A-Z0-9]+)$/', $token, $m) && strlen($m[1]) === strlen($m[2])) {
                    $out[$key][] = ['range', $m[1], $m[2]];
                } elseif (preg_match('/^[A-Z0-9]+$/', $token)) {
                    $out[$key][] = ['prefix', $token];
                }
            }
        }

        return $out;
    }

    /** @param  list<array<int, string>>  $tokens */
    private static function matchesAny(array $tokens, string $code): bool
    {
        foreach ($tokens as $t) {
            if ($t[0] === 'prefix' && str_starts_with($code, $t[1])) {
                return true;
            }
            if ($t[0] === 'range' && strlen($code) >= strlen($t[1])) {
                $head = substr($code, 0, strlen($t[1]));
                if ($head >= $t[1] && $head <= $t[2]) {
                    return true;
                }
            }
        }

        return false;
    }
}
