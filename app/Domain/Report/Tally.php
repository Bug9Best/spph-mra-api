<?php

namespace App\Domain\Report;

/** Running totals of a group of cases: count, pooled score, passes, the mean and range of case percents. */
final class Tally
{
    public int $cases = 0;

    public float $score = 0.0;

    public float $fullScore = 0.0;

    public int $passed = 0;

    public float $percentSum = 0.0;

    public ?float $min = null;

    public ?float $max = null;

    public function add(ReportCase $case): void
    {
        $this->cases++;
        $this->score += $case->score;
        $this->fullScore += $case->fullScore;
        $this->passed += $case->passed() ? 1 : 0;
        $this->percentSum += $case->percent;
        $this->min = $this->min === null ? $case->percent : min($this->min, $case->percent);
        $this->max = $this->max === null ? $case->percent : max($this->max, $case->percent);
    }

    /** Σ score ÷ Σ full score: the legacy reports' "ร้อยละรวม". */
    public function percent(int $decimals = 2): ?float
    {
        return ReportRules::percent($this->score, $this->fullScore, $decimals);
    }

    /** The mean of the case percents. */
    public function average(int $decimals = 2): ?float
    {
        return $this->cases > 0 ? round($this->percentSum / $this->cases, $decimals) : null;
    }

    public function passRate(int $decimals = 1): ?float
    {
        return ReportRules::percent($this->passed, $this->cases, $decimals);
    }

    /**
     * @return array{cases: int, score: float, full_score: float, percent: ?float, average: ?float,
     *     passed: int, pass_rate: ?float, failed: int, min: ?float, max: ?float}
     */
    public function toArray(): array
    {
        return [
            'cases' => $this->cases,
            'score' => $this->score,
            'full_score' => $this->fullScore,
            'percent' => $this->percent(),
            'average' => $this->average(),
            'passed' => $this->passed,
            'pass_rate' => $this->passRate(),
            'failed' => $this->cases - $this->passed,
            'min' => $this->min === null ? null : round($this->min, 2),
            'max' => $this->max === null ? null : round($this->max, 2),
        ];
    }
}
