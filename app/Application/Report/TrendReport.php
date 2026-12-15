<?php

namespace App\Application\Report;

use App\Domain\Report\AuditModule;
use App\Domain\Report\FiscalYear;
use App\Domain\Report\ReportSource;
use App\Domain\Report\Tally;

/** "แนวโน้มรายปีงบประมาณ": the pooled percent by month and quarter of the fiscal year and up to 3 years before it. */
final class TrendReport
{
    public function __construct(private ReportSource $source) {}

    /** @return array<string, mixed> */
    public function run(AuditModule $module, int $fiscalYear, int $compare): array
    {
        $compare = max(0, min(3, $compare));
        $years = range($fiscalYear - $compare, $fiscalYear);
        $from = FiscalYear::range($years[0])['start'];
        $to = FiscalYear::range($fiscalYear)['end'];

        $tallies = [];
        foreach ($years as $fy) {
            $tallies[$fy] = ['months' => array_map(fn () => new Tally, range(0, 11)), 'quarters' => array_map(fn () => new Tally, range(0, 3)), 'year' => new Tally];
        }
        foreach ($this->source->cases($module, $from, $to) as $case) {
            $fy = FiscalYear::of($case->date);
            if (! isset($tallies[$fy])) {
                continue;
            }
            $tallies[$fy]['months'][FiscalYear::monthIndex($case->date)]->add($case);
            $tallies[$fy]['quarters'][FiscalYear::quarter($case->date) - 1]->add($case);
            $tallies[$fy]['year']->add($case);
        }

        $line = fn (Tally $t) => ['cases' => $t->cases, 'percent' => $t->percent(), 'passed' => $t->passed, 'pass_rate' => $t->passRate()];
        $current = $tallies[$fiscalYear]['year']->percent();
        $previous = isset($tallies[$fiscalYear - 1]) ? $tallies[$fiscalYear - 1]['year']->percent() : null;

        return [
            'fiscal_year' => $fiscalYear,
            'years' => array_map(fn (int $fy) => [
                'fiscal_year' => $fy,
                'months' => array_map($line, $tallies[$fy]['months']),
                'quarters' => array_map($line, $tallies[$fy]['quarters']),
                'year' => $line($tallies[$fy]['year']),
            ], $years),
            'delta' => $current !== null && $previous !== null ? round($current - $previous, 2) : null,
        ];
    }
}
