<?php

namespace App\Application\Report;

use App\Domain\Report\AuditModule;
use App\Domain\Report\ReportPeriod;
use App\Domain\Report\ReportRemarks;
use App\Domain\Report\ReportRules;
use App\Domain\Report\ReportSource;

/**
 * "วิเคราะห์รายข้อย่อย": how often each criterion of each topic was met.
 * A criterion is checked on a row unless the whole topic is NA or the auditor cut that criterion as NA ([NA_Cn]);
 * a Missing / No row counts as failing every criterion. The ranking needs at least 5 checks per criterion.
 */
final class ItemAnalysis
{
    private const WORST = 15;

    public function __construct(private ReportSource $source) {}

    /** @return array<string, mixed> */
    public function run(AuditModule $module, ReportPeriod $period, ?int $unitId): array
    {
        $tallies = [];
        foreach ($this->source->details($module, $period->start, $period->end, $unitId) as $d) {
            $t = &$tallies[$d->topicId];
            $t ??= ['active' => 0, 'eligible' => [], 'passed' => []];
            if (! $d->na) {
                $t['active']++;
                foreach (range(1, $module->maxItems()) as $k) {
                    if (! ReportRemarks::hasNaTag($d->remark, $k)) {
                        $t['eligible'][$k] = ($t['eligible'][$k] ?? 0) + 1;
                        $t['passed'][$k] = ($t['passed'][$k] ?? 0) + (in_array($k, $d->checked, true) ? 1 : 0);
                    }
                }
            }
            unset($t);
        }

        $topics = [];
        $ranking = [];
        foreach ($this->source->topics($module) as $topic) {
            if (! isset($tallies[$topic->id])) {
                continue;
            }
            $t = $tallies[$topic->id];
            $items = min($topic->maxCriteria, $module->maxItems());
            $cells = [];
            foreach (range(1, $items) as $k) {
                $eligible = $t['eligible'][$k] ?? 0;
                $passed = $t['passed'][$k] ?? 0;
                $percent = ReportRules::percent($passed, $eligible, 1);
                $cells[] = ['item' => $k, 'eligible' => $eligible, 'passed' => $passed, 'percent' => $percent];
                if ($eligible >= ReportRules::MIN_CASES) {
                    $ranking[] = ['topic_id' => $topic->id, 'topic' => $topic->name, 'item' => $k, 'eligible' => $eligible, 'passed' => $passed, 'failed' => $eligible - $passed, 'percent' => $percent];
                }
            }
            $topics[] = ['id' => $topic->id, 'name' => $topic->name, 'active' => $t['active'], 'cells' => $cells];
        }
        usort($ranking, fn (array $a, array $b) => $a['percent'] <=> $b['percent'] ?: $b['eligible'] <=> $a['eligible']);

        return [
            'start' => $period->start,
            'end' => $period->end,
            'cases' => count($this->source->cases($module, $period->start, $period->end, $unitId)),
            'max_items' => $topics ? max(array_map(fn (array $t) => count($t['cells']), $topics)) : $module->maxItems(),
            'topics' => $topics,
            'ranked' => count($ranking),
            'below_pass' => count(array_filter($ranking, fn (array $r) => $r['percent'] < ReportRules::PASS_PERCENT)),
            'worst' => array_slice($ranking, 0, self::WORST),
        ];
    }
}
