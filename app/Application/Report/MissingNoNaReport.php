<?php

namespace App\Application\Report;

use App\Domain\Report\AuditModule;
use App\Domain\Report\ReportPeriod;
use App\Domain\Report\ReportRemarks;
use App\Domain\Report\ReportRules;
use App\Domain\Report\ReportSource;
use App\Domain\Report\TopicTally;

/** "อัตรา Missing / No / NA": how often each topic was missing, unrecorded or not applicable; admins also see it by auditor. */
final class MissingNoNaReport
{
    public function __construct(private ReportSource $source) {}

    /** @return array<string, mixed> */
    public function run(AuditModule $module, ReportPeriod $period, ?int $unitId, bool $actorIsAdmin): array
    {
        $cases = $this->source->cases($module, $period->start, $period->end, $unitId);
        $caseById = [];
        foreach ($cases as $case) {
            $caseById[$case->id] = $case;
        }
        $byTopic = [];
        $itemNa = [];
        $byAuditor = [];
        foreach ($this->source->details($module, $period->start, $period->end, $unitId) as $d) {
            ($byTopic[$d->topicId] ??= new TopicTally)->add($d);
            $tags = $d->na ? 0 : ReportRemarks::naTagCount($d->remark);
            if ($tags > 0) {
                $itemNa[$d->topicId]['rows'] = ($itemNa[$d->topicId]['rows'] ?? 0) + 1;
                $itemNa[$d->topicId]['tags'] = ($itemNa[$d->topicId]['tags'] ?? 0) + $tags;
            }
            $case = $caseById[$d->caseId] ?? null;
            if ($actorIsAdmin && $case) {
                $a = &$byAuditor[$case->auditorId];
                $a ??= ['name' => $case->auditorName, 'cases' => [], 'tally' => new TopicTally];
                $a['cases'][$case->id] = true;
                $a['tally']->add($d);
                unset($a);
            }
        }

        $topics = [];
        $sum = new TopicTally;
        foreach ($this->source->topics($module) as $topic) {
            $t = $byTopic[$topic->id] ?? null;
            if (! $t) {
                continue;
            }
            foreach (['rows', 'missing', 'noRecord', 'na'] as $field) {
                $sum->{$field} += $t->{$field};
            }
            $topics[] = [
                'id' => $topic->id,
                'name' => $topic->name,
                'can_be_na' => $topic->canBeNa,
                'rows' => $t->rows,
                'missing' => $t->missing,
                'missing_rate' => ReportRules::percent($t->missing, $t->rows, 1),
                'no_record' => $t->noRecord,
                'no_record_rate' => ReportRules::percent($t->noRecord, $t->rows, 1),
                'na' => $t->na,
                'na_rate' => ReportRules::percent($t->na, $t->rows, 1),
                'item_na_rows' => $itemNa[$topic->id]['rows'] ?? 0,
                'item_na_tags' => $itemNa[$topic->id]['tags'] ?? 0,
            ];
        }
        uasort($byAuditor, fn (array $a, array $b) => count($b['cases']) <=> count($a['cases']));

        return [
            'start' => $period->start,
            'end' => $period->end,
            'cases' => count($cases),
            'topics' => $topics,
            'totals' => [
                'rows' => $sum->rows,
                'missing' => $sum->missing,
                'no_record' => $sum->noRecord,
                'na' => $sum->na,
                'missing_rate' => ReportRules::percent($sum->missing, $sum->rows),
                'no_record_rate' => ReportRules::percent($sum->noRecord, $sum->rows),
                'na_rate' => ReportRules::percent($sum->na, $sum->rows),
            ],
            'auditors' => $actorIsAdmin ? array_values(array_map(fn (array $a) => [
                'name' => $a['name'],
                'cases' => count($a['cases']),
                'missing_rate' => ReportRules::percent($a['tally']->missing, $a['tally']->rows),
                'no_record_rate' => ReportRules::percent($a['tally']->noRecord, $a['tally']->rows),
                'na_rate' => ReportRules::percent($a['tally']->na, $a['tally']->rows),
                'flag' => $this->auditorFlag(count($a['cases']), $a['tally'], $sum),
            ], $byAuditor)) : null,
        ];
    }

    /** "few" below the minimum case count; "high_na" when the auditor marks NA at least 1.5 times as often as everyone together. */
    private function auditorFlag(int $cases, TopicTally $auditor, TopicTally $all): ?string
    {
        if ($cases < ReportRules::MIN_CASES) {
            return 'few';
        }
        $overall = $all->rows ? $all->na / $all->rows : 0;
        $own = $auditor->rows ? $auditor->na / $auditor->rows : 0;

        return $overall > 0 && $own >= $overall * 1.5 ? 'high_na' : null;
    }
}
