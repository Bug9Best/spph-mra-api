<?php

namespace App\Application\Report;

use App\Domain\Report\AuditModule;
use App\Domain\Report\FiscalYear;
use App\Domain\Report\ReportPeriod;
use App\Domain\Report\ReportRules;
use App\Domain\Report\ReportSource;
use App\Domain\Report\Tally;
use App\Domain\Report\TopicTally;

/** "สรุปรายไตรมาส / ปีงบ": the whole fiscal year by quarter, then each topic's percent by quarter. */
final class QuarterlySummary
{
    public function __construct(private ReportSource $source) {}

    /** @return array<string, mixed> */
    public function run(AuditModule $module, int $fiscalYear): array
    {
        $period = ReportPeriod::wholeYear($fiscalYear);
        $cases = $this->source->cases($module, $period->start, $period->end);
        $quarterOf = [];
        $quarters = array_fill(1, 4, null);
        $year = new Tally;
        foreach ($cases as $case) {
            $q = FiscalYear::quarter($case->date);
            $quarterOf[$case->id] = $q;
            ($quarters[$q] ??= new Tally)->add($case);
            $year->add($case);
        }

        $byTopic = [];
        $columnTotals = array_fill(1, 4, null);
        foreach ($this->source->details($module, $period->start, $period->end) as $detail) {
            $q = $quarterOf[$detail->caseId] ?? null;
            if ($q === null) {
                continue;
            }
            ($byTopic[$detail->topicId]['all'] ??= new TopicTally)->add($detail);
            ($byTopic[$detail->topicId][$q] ??= new TopicTally)->add($detail);
            ($columnTotals[$q] ??= new TopicTally)->add($detail);
        }

        $topics = [];
        $all = new TopicTally;
        foreach ($this->source->topics($module) as $topic) {
            $t = $byTopic[$topic->id]['all'] ?? new TopicTally;
            foreach (['rows', 'score', 'fullScore', 'missing', 'noRecord', 'na'] as $field) {
                $all->{$field} += $t->{$field};
            }
            $percent = $t->percent();
            $topics[] = [
                'id' => $topic->id,
                'name' => $topic->name,
                'quarters' => array_map(fn (int $q) => isset($byTopic[$topic->id][$q]) ? $byTopic[$topic->id][$q]->percent(1) : null, [1, 2, 3, 4]),
                'score' => $t->score,
                'full_score' => $t->fullScore,
                'percent' => $percent,
                'missing' => $t->missing,
                'no_record' => $t->noRecord,
                'na' => $t->na,
                'passed' => $percent === null ? null : $percent >= ReportRules::PASS_PERCENT,
            ];
        }

        return [
            'fiscal_year' => $fiscalYear,
            'start' => $period->start,
            'end' => $period->end,
            'quarters' => array_map(fn (int $q) => ['quarter' => $q, ...($quarters[$q] ?? new Tally)->toArray()], [1, 2, 3, 4]),
            'year' => $year->toArray(),
            'topics' => $topics,
            'topic_totals' => [
                'quarters' => array_map(fn (int $q) => $columnTotals[$q]?->percent(1), [1, 2, 3, 4]),
                'score' => $all->score,
                'full_score' => $all->fullScore,
                'percent' => $all->percent(),
                'missing' => $all->missing,
                'no_record' => $all->noRecord,
                'na' => $all->na,
            ],
        ];
    }
}
