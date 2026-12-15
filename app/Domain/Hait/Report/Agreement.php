<?php

namespace App\Domain\Hait\Report;

/**
 * Agreement between the first auditor and the second reviewer (the legacy hait_review_stats.php). A pair is
 * [first auditor's letter, reviewer's letter]; a confusion matrix is matrix[first][reviewer] = count.
 */
final class Agreement
{
    /**
     * @param  list<array{0: string, 1: string}>  $pairs
     * @return array{labels: list<string>, matrix: array<string, array<string, int>>, n: int}
     */
    public static function confusion(array $pairs): array
    {
        $labels = [];
        foreach ($pairs as [$a, $b]) {
            $labels[$a] = true;
            $labels[$b] = true;
        }
        $labels = array_map('strval', array_keys($labels));
        sort($labels, SORT_STRING);
        $matrix = [];
        foreach ($labels as $a) {
            foreach ($labels as $b) {
                $matrix[$a][$b] = 0;
            }
        }
        foreach ($pairs as [$a, $b]) {
            $matrix[$a][$b]++;
        }

        return ['labels' => $labels, 'matrix' => $matrix, 'n' => count($pairs)];
    }

    /** Percent of pairs with the same letter (0-100); null with no pairs. @param list<array{0: string, 1: string}> $pairs */
    public static function percent(array $pairs): ?float
    {
        if ($pairs === []) {
            return null;
        }
        $same = count(array_filter($pairs, fn (array $p) => $p[0] === $p[1]));

        return $same / count($pairs) * 100.0;
    }

    /**
     * Every letter as Y or N (anything not Y).
     *
     * @param  list<array{0: string, 1: string}>  $pairs
     * @return list<array{0: string, 1: string}>
     */
    public static function binary(array $pairs): array
    {
        return array_map(fn (array $p) => [$p[0] === 'Y' ? 'Y' : 'N', $p[1] === 'Y' ? 'Y' : 'N'], $pairs);
    }

    /**
     * Cohen's kappa: (po - pe) / (1 - pe). Null when undefined: no pairs, or both raters used one and the same letter.
     *
     * @param  list<array{0: string, 1: string}>  $pairs
     */
    public static function kappa(array $pairs): ?float
    {
        $c = self::confusion($pairs);
        $n = $c['n'];
        if ($n <= 0) {
            return null;
        }
        $diagonal = 0;
        $pe = 0.0;
        foreach ($c['labels'] as $k) {
            $diagonal += $c['matrix'][$k][$k];
            $row = array_sum($c['matrix'][$k]);
            $column = array_sum(array_column($c['matrix'], $k));
            $pe += ($row / $n) * ($column / $n);
        }
        if ($pe >= 1.0 - 1e-12) {
            return null;
        }

        return ($diagonal / $n - $pe) / (1.0 - $pe);
    }

    /**
     * Per letter: how often the first auditor gave it, the reviewer gave it, both did, and both as a % of the first.
     *
     * @param  list<array{0: string, 1: string}>  $pairs
     * @return array<string, array{first: int, reviewer: int, both: int, pct_of_first: float|null}>
     */
    public static function perLetter(array $pairs): array
    {
        $c = self::confusion($pairs);
        $out = [];
        foreach ($c['labels'] as $letter) {
            $first = array_sum($c['matrix'][$letter]);
            $both = $c['matrix'][$letter][$letter];
            $out[$letter] = [
                'first' => $first,
                'reviewer' => array_sum(array_column($c['matrix'], $letter)),
                'both' => $both,
                'pct_of_first' => $first > 0 ? $both / $first * 100.0 : null,
            ];
        }

        return $out;
    }

    /** The Landis and Koch reading of a kappa, in Thai. */
    public static function reading(?float $kappa): string
    {
        return match (true) {
            $kappa === null => 'คำนวณไม่ได้',
            $kappa < 0 => 'ต่ำกว่าการเดา',
            $kappa <= 0.20 => 'ต่ำมาก',
            $kappa <= 0.40 => 'พอใช้',
            $kappa <= 0.60 => 'ปานกลาง',
            $kappa <= 0.80 => 'ดี',
            default => 'ดีมาก',
        };
    }
}
