<?php

namespace App\Application\Report;

use App\Domain\Report\FiscalYear;
use App\Domain\Report\PsychCase;
use App\Domain\Report\PsychDashboardSource;
use App\Domain\Report\ReportDetail;
use App\Domain\Report\ReportRules;
use App\Domain\Report\ReportTopic;

/**
 * The legacy psych/psych_dashboard.php: every Psych audit, IPD and OPD, with no date filter.
 *
 * Where the legacy page went wrong this one does not: the grades count cases as the stat cards do
 * (legacy counted rows), "no issue" is not a defect (legacy counted it as "other"), and the
 * fiscal-year comparison reads Psych IPD (legacy read MRA IPD, for four fixed years).
 */
final class PsychDashboard
{
    /** The overall findings the defects chart counts by name; any other finding but "no issue" counts as other. */
    public const DEFECTS = ['sort_error', 'no_identifier', 'result_inadequate'];

    public const NO_ISSUE = 'result_no_issue';

    /** Months shown on the trend: the latest that have an audit of either kind. */
    public const TREND_MONTHS = 6;

    public const TOP_WARDS = 8;

    /** Topics the fiscal-year comparison shows, as legacy did. */
    public const COMPARISON_TOPICS = 12;

    public const COMPARISON_YEARS = 3;

    public function __construct(private PsychDashboardSource $source) {}

    /** @return array<string, mixed> */
    public function run(int $fiscalYear): array
    {
        $ipd = $this->source->ipdCases();
        $opd = $this->source->opdCases();
        $details = $this->source->ipdDetails();
        $topics = $this->source->ipdTopics();

        return [
            'ipd' => $this->stats($ipd),
            'opd' => $this->stats($opd),
            'trend' => $this->trend($ipd, $opd),
            'topics' => $this->topicScores($topics, $details),
            'wards' => $this->wards($ipd),
            'defects' => $this->defects($ipd),
            'comparison' => $this->comparison($fiscalYear, $topics, $ipd, $details),
        ];
    }

    /**
     * Counted per case (AN or VN), each case scoring the mean of its audits, as the legacy cards did.
     *
     * @param  list<PsychCase>  $cases
     * @return array<string, mixed>
     */
    private function stats(array $cases): array
    {
        $byKey = [];
        foreach ($cases as $case) {
            $byKey[$case->key][] = $case->percent;
        }
        $scores = array_map(fn (array $p) => array_sum($p) / count($p), array_values($byKey));
        $total = count($scores);
        $passed = count(array_filter($scores, fn (float $s) => $s >= ReportRules::PASS_PERCENT));
        $rate = fn (int $n) => $total > 0 ? round($n / $total * 100, 2) : 0.0;

        return [
            'total' => $total,
            'average' => $total > 0 ? round(array_sum($scores) / $total, 2) : 0.0,
            'passed' => $passed,
            'improve' => $total - $passed,
            'pass_rate' => $rate($passed),
            'improve_rate' => $rate($total - $passed),
            'grades' => [
                count(array_filter($scores, fn (float $s) => $s >= 80)),
                count(array_filter($scores, fn (float $s) => $s >= 70 && $s < 80)),
                count(array_filter($scores, fn (float $s) => $s >= 60 && $s < 70)),
                count(array_filter($scores, fn (float $s) => $s < 60)),
            ],
        ];
    }

    /**
     * The mean percent per month (Y-m) of IPD (discharge) and OPD (visit); null for a month without audits.
     *
     * @param  list<PsychCase>  $ipd
     * @param  list<PsychCase>  $opd
     * @return array{months: list<string>, ipd: list<?float>, opd: list<?float>}
     */
    private function trend(array $ipd, array $opd): array
    {
        $group = function (array $cases): array {
            $months = [];
            foreach ($cases as $case) {
                if ($case->date !== null) {
                    $months[substr($case->date, 0, 7)][] = $case->percent;
                }
            }

            return array_map(fn (array $p) => round(array_sum($p) / count($p), 2), $months);
        };
        $ipdMonths = $group($ipd);
        $opdMonths = $group($opd);
        $months = array_unique([...array_keys($ipdMonths), ...array_keys($opdMonths)]);
        sort($months);
        $months = array_slice($months, -self::TREND_MONTHS);

        return [
            'months' => $months,
            'ipd' => array_map(fn (string $m) => $ipdMonths[$m] ?? null, $months),
            'opd' => array_map(fn (string $m) => $opdMonths[$m] ?? null, $months),
        ];
    }

    /**
     * The mean of each topic's score as a percent of its full score, over the rows that have a full score.
     *
     * @param  list<ReportTopic>  $topics
     * @param  list<ReportDetail>  $details
     * @return list<array{id: int, name: string, percent: float}>
     */
    private function topicScores(array $topics, array $details): array
    {
        $ratios = [];
        foreach ($details as $d) {
            if ($d->maxScore > 0) {
                $ratios[$d->topicId][] = $d->rawScore / $d->maxScore * 100;
            }
        }
        $rows = [];
        foreach ($topics as $topic) {
            if (isset($ratios[$topic->id])) {
                $rows[] = ['id' => $topic->id, 'name' => $topic->name, 'percent' => round(array_sum($ratios[$topic->id]) / count($ratios[$topic->id]), 2)];
            }
        }

        return $rows;
    }

    /**
     * The wards with the most IPD audits.
     *
     * @param  list<PsychCase>  $ipd
     * @return list<array{name: string, cases: int}>
     */
    private function wards(array $ipd): array
    {
        $counts = [];
        foreach ($ipd as $case) {
            if ($case->wardName !== null) {
                $counts[$case->wardName] = ($counts[$case->wardName] ?? 0) + 1;
            }
        }
        arsort($counts);

        return array_map(
            fn (string $name, int $cases) => ['name' => $name, 'cases' => $cases],
            array_keys(array_slice($counts, 0, self::TOP_WARDS, true)),
            array_slice($counts, 0, self::TOP_WARDS, true),
        );
    }

    /**
     * @param  list<PsychCase>  $ipd
     * @return array<string, int>
     */
    private function defects(array $ipd): array
    {
        $counts = [...array_fill_keys(self::DEFECTS, 0), 'other' => 0];
        foreach ($ipd as $case) {
            foreach ($case->findings as $finding) {
                if ($finding === self::NO_ISSUE) {
                    continue;
                }
                $key = in_array($finding, self::DEFECTS, true) ? $finding : 'other';
                $counts[$key]++;
            }
        }

        return $counts;
    }

    /**
     * Each topic's pooled percent (sum of scores over sum of full scores) in this fiscal year and the two before.
     *
     * @param  list<ReportTopic>  $topics
     * @param  list<PsychCase>  $ipd
     * @param  list<ReportDetail>  $details
     * @return array{fiscal_years: list<int>, topics: list<array{id: int, name: string, percents: list<?float>}>}
     */
    private function comparison(int $fiscalYear, array $topics, array $ipd, array $details): array
    {
        $years = range($fiscalYear - self::COMPARISON_YEARS + 1, $fiscalYear);
        $yearOf = [];
        foreach ($ipd as $case) {
            if ($case->date !== null) {
                $yearOf[$case->id] = FiscalYear::of($case->date);
            }
        }
        $sums = [];
        foreach ($details as $d) {
            $fy = $yearOf[$d->caseId] ?? null;
            if ($fy === null) {
                continue;
            }
            $sums[$d->topicId][$fy]['raw'] = ($sums[$d->topicId][$fy]['raw'] ?? 0) + $d->rawScore;
            $sums[$d->topicId][$fy]['max'] = ($sums[$d->topicId][$fy]['max'] ?? 0) + $d->maxScore;
        }
        $shown = array_filter($topics, fn ($t) => $t->id >= 1 && $t->id <= self::COMPARISON_TOPICS);

        return [
            'fiscal_years' => $years,
            'topics' => array_values(array_map(fn ($t) => [
                'id' => $t->id,
                'name' => $t->name,
                'percents' => array_map(function (int $fy) use ($sums, $t) {
                    $sum = $sums[$t->id][$fy] ?? null;

                    return $sum && $sum['max'] > 0 ? round($sum['raw'] / $sum['max'] * 100, 2) : null;
                }, $years),
            ], $shown)),
        ];
    }
}
