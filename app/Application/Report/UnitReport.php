<?php

namespace App\Application\Report;

use App\Domain\Report\AuditModule;
use App\Domain\Report\ReportPeriod;
use App\Domain\Report\ReportRules;
use App\Domain\Report\ReportSource;
use App\Domain\Report\Tally;
use App\Domain\Report\TopicTally;

/** "รายหอผู้ป่วย" / "รายคลินิก / แผนก": each unit's scores, its Missing / No count, its weakest topic and a topic heat map. */
final class UnitReport
{
    public const SORTS = ['pct_desc', 'pct_asc', 'cases'];

    public function __construct(private ReportSource $source) {}

    /** @return array<string, mixed> */
    public function run(AuditModule $module, ReportPeriod $period, string $sort): array
    {
        $units = [];
        $unitOf = [];
        $all = new Tally;
        foreach ($this->source->cases($module, $period->start, $period->end) as $case) {
            $units[$case->unitId] ??= ['name' => $case->unitName ?? $module->noUnitName(), 'tally' => new Tally, 'topics' => []];
            $units[$case->unitId]['tally']->add($case);
            $unitOf[$case->id] = $case->unitId;
            $all->add($case);
        }
        foreach ($this->source->details($module, $period->start, $period->end) as $d) {
            if (isset($unitOf[$d->caseId])) {
                ($units[$unitOf[$d->caseId]]['topics'][$d->topicId] ??= new TopicTally)->add($d);
            }
        }
        $topics = $this->source->topics($module);

        $rows = [];
        foreach ($units as $unitId => $u) {
            $heat = [];
            $weakest = null;
            $missing = 0;
            $noRecord = 0;
            foreach ($u['topics'] as $t) {
                $missing += $t->missing;
                $noRecord += $t->noRecord;
            }
            foreach ($topics as $topic) {
                $percent = isset($u['topics'][$topic->id]) ? $u['topics'][$topic->id]->percent(1) : null;
                $heat[] = $percent;
                if ($percent !== null && ($weakest === null || $percent < $weakest['percent'])) {
                    $weakest = ['topic' => $topic->name, 'percent' => $percent];
                }
            }
            $rows[] = [
                'id' => $unitId,
                'name' => $u['name'],
                ...$u['tally']->toArray(),
                'missing' => $missing,
                'no_record' => $noRecord,
                'weakest' => $weakest,
                'heat' => $heat,
            ];
        }
        usort($rows, match ($sort) {
            'cases' => fn (array $a, array $b) => $b['cases'] <=> $a['cases'],
            'pct_asc' => fn (array $a, array $b) => [$a['percent'] === null, $a['percent']] <=> [$b['percent'] === null, $b['percent']],
            default => fn (array $a, array $b) => [$a['percent'] === null, $b['percent']] <=> [$b['percent'] === null, $a['percent']],
        });

        return [
            'start' => $period->start,
            'end' => $period->end,
            'cases' => $all->cases,
            'percent' => $all->percent(),
            'below_pass' => count(array_filter($rows, fn (array $r) => ($r['percent'] ?? 0) < ReportRules::PASS_PERCENT)),
            'topics' => array_map(fn ($t) => ['id' => $t->id, 'name' => $t->name], $topics),
            'units' => $rows,
        ];
    }
}
