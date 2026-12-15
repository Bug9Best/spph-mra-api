<?php

namespace App\Application\Report;

use App\Domain\Report\DashboardCase;
use App\Domain\Report\FiscalYear;
use App\Domain\Report\MraDashboardSource;
use App\Domain\Report\ReportDetail;
use App\Domain\Report\ReportRules;
use App\Domain\Report\ReportTopic;

/**
 * The legacy home page (index.php, with api/get_dashboard_stats.php and api/get_criteria_comparison.php):
 * MRA IPD and OPD audits of one fiscal year, or of every year.
 *
 * As legacy, audits count one per row and the overall average is the mean of the IPD and OPD averages. Unlike
 * legacy: rows never scored are left out (see the source), a trend month with no OPD audit is empty (legacy
 * drew 0%), and the fiscal-year comparison ends at the current year (legacy: 2567-2570, fixed).
 */
final class MraDashboard
{
    /** The overall findings the defects chart counts by name; other findings count as "other" unless they are a result_* flag. */
    public const DEFECTS = ['sort_error', 'no_identifier', 'result_inadequate'];

    /** Months on the trend: the latest with an IPD audit. */
    public const TREND_MONTHS = 6;

    public const TOP_WARDS = 8;

    /** Topics the fiscal-year comparison shows, as legacy did. */
    public const COMPARISON_TOPICS = 12;

    public const COMPARISON_YEARS = 4;

    public function __construct(private MraDashboardSource $source) {}

    /**
     * @param  int|null  $fiscalYear  null for every year
     * @return array<string, mixed>
     */
    public function run(?int $fiscalYear, int $currentYear): array
    {
        $allIpd = $this->source->ipdCases();
        $details = $this->source->ipdDetails();
        $topics = $this->source->ipdTopics();
        $ipd = $this->within($allIpd, $fiscalYear);
        $opd = $this->within($this->source->opdCases(), $fiscalYear);
        $ipdIds = array_flip(array_map(fn (DashboardCase $c) => $c->id, $ipd));
        $ipdStats = $this->stats($ipd);
        $opdStats = $this->stats($opd);

        return [
            'ipd' => $ipdStats,
            'opd' => $opdStats,
            'average' => $this->overall($ipdStats, $opdStats),
            'trend' => $this->trend($ipd, $opd),
            'topics' => $this->topicScores($topics, array_values(array_filter($details, fn (ReportDetail $d) => isset($ipdIds[$d->caseId])))),
            'wards' => $this->wards($ipd),
            'defects' => $this->defects($ipd),
            'comparison' => $this->comparison($currentYear, $topics, $allIpd, $details),
        ];
    }

    /**
     * @param  list<DashboardCase>  $cases
     * @return list<DashboardCase>
     */
    private function within(array $cases, ?int $fiscalYear): array
    {
        if ($fiscalYear === null) {
            return $cases;
        }

        return array_values(array_filter($cases, fn (DashboardCase $c) => $c->date !== null && FiscalYear::of($c->date) === $fiscalYear));
    }

    /**
     * @param  list<DashboardCase>  $cases
     * @return array<string, mixed>
     */
    private function stats(array $cases): array
    {
        $scores = array_map(fn (DashboardCase $c) => $c->percent, $cases);
        $total = count($scores);
        $passed = count(array_filter($scores, fn (float $s) => $s >= ReportRules::PASS_PERCENT));
        $rate = fn (int $n) => $total > 0 ? round($n / $total * 100, 2) : 0.0;

        return [
            'total' => $total,
            'average' => ReportRules::storedMean($scores),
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
     * @param  array<string, mixed>  $ipd
     * @param  array<string, mixed>  $opd
     */
    private function overall(array $ipd, array $opd): float
    {
        if ($ipd['total'] > 0 && $opd['total'] > 0) {
            return round(($ipd['average'] + $opd['average']) / 2, 2);
        }

        return $ipd['total'] > 0 ? $ipd['average'] : $opd['average'];
    }

    /**
     * The latest months (Y-m) with an IPD audit, with the mean percent of IPD (discharge) and OPD (visit).
     *
     * @param  list<DashboardCase>  $ipd
     * @param  list<DashboardCase>  $opd
     * @return array{months: list<string>, ipd: list<float>, opd: list<?float>}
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

            return array_map(fn (array $p) => ReportRules::storedMean($p), $months);
        };
        $ipdMonths = $group($ipd);
        $opdMonths = $group($opd);
        ksort($ipdMonths);
        $months = array_slice(array_keys($ipdMonths), -self::TREND_MONTHS);

        return [
            'months' => $months,
            'ipd' => array_map(fn (string $m) => $ipdMonths[$m], $months),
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
                // As MySQL divided them for legacy: to 4 decimals (div_precision_increment), before the mean.
                $ratios[$d->topicId][] = round($d->rawScore / $d->maxScore, 4) * 100;
            }
        }
        $rows = [];
        foreach ($topics as $topic) {
            if (isset($ratios[$topic->id])) {
                $rows[] = ['id' => $topic->id, 'name' => $topic->name, 'percent' => ReportRules::storedMean($ratios[$topic->id])];
            }
        }

        return $rows;
    }

    /**
     * The wards with the most IPD audits.
     *
     * @param  list<DashboardCase>  $ipd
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
        $top = array_slice($counts, 0, self::TOP_WARDS, true);

        return array_map(fn (string $name, int $cases) => ['name' => $name, 'cases' => $cases], array_keys($top), $top);
    }

    /**
     * @param  list<DashboardCase>  $ipd
     * @return array<string, int>
     */
    private function defects(array $ipd): array
    {
        $counts = [...array_fill_keys(self::DEFECTS, 0), 'other' => 0];
        foreach ($ipd as $case) {
            foreach ($case->findings as $finding) {
                if (in_array($finding, self::DEFECTS, true)) {
                    $counts[$finding]++;
                } elseif (! str_contains($finding, 'result_')) {
                    $counts['other']++;
                }
            }
        }

        return $counts;
    }

    /**
     * Each topic's pooled percent (sum of scores over sum of full scores) in the current fiscal year and the three before.
     *
     * @param  list<ReportTopic>  $topics
     * @param  list<DashboardCase>  $ipd
     * @param  list<ReportDetail>  $details
     * @return array{fiscal_years: list<int>, topics: list<array{id: int, name: string, percents: list<?float>}>}
     */
    private function comparison(int $currentYear, array $topics, array $ipd, array $details): array
    {
        $years = range($currentYear - self::COMPARISON_YEARS + 1, $currentYear);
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
        $shown = array_filter($topics, fn (ReportTopic $t) => $t->id >= 1 && $t->id <= self::COMPARISON_TOPICS);

        return [
            'fiscal_years' => $years,
            'topics' => array_values(array_map(fn (ReportTopic $t) => [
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
