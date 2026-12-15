<?php

namespace App\Application\Report;

use App\Domain\Report\AuditModule;
use App\Domain\Report\ReportPeriod;
use App\Domain\Report\ReportRemarks;
use App\Domain\Report\ReportRules;
use App\Domain\Report\ReportSource;

/**
 * "ประเด็นที่ควรแก้ไขก่อน" and "Top Defects": the issues auditors wrote in the remarks, most frequent first.
 * A case counts once per issue (and once per topic in the topic totals); NA rows are left out.
 * The first issues that together make up 80% of all defects are the ones to fix first.
 */
final class IssueRanking
{
    public function __construct(private ReportSource $source) {}

    /** @return array<string, mixed> */
    public function run(AuditModule $module, ReportPeriod $period, ?int $unitId, bool $byTopic): array
    {
        $cases = $this->source->cases($module, $period->start, $period->end, $unitId);
        $keyOf = [];
        foreach ($cases as $case) {
            $keyOf[$case->id] = $case->key;
        }
        $names = [];
        foreach ($this->source->topics($module) as $topic) {
            $names[$topic->id] = $topic->name;
        }

        $groups = [];
        $topicFiles = [];
        foreach ($this->source->details($module, $period->start, $period->end, $unitId) as $d) {
            if ($d->na || ! isset($keyOf[$d->caseId])) {
                continue;
            }
            foreach (ReportRemarks::issues($d->remark) as $issue) {
                $group = $byTopic ? (string) $d->topicId : $d->topicId.'::'.$issue;
                $groups[$group] ??= ['topic_id' => $d->topicId, 'issue' => $byTopic ? '(ทุกประเด็นในหัวข้อนี้)' : $issue, 'files' => []];
                $groups[$group]['files'][$keyOf[$d->caseId]] = true;
                $topicFiles[$d->topicId]['files'][$keyOf[$d->caseId]] = true;
                $topicFiles[$d->topicId]['issues'][$issue] = true;
            }
        }

        $total = count($cases);
        $items = array_map(fn (array $g) => [
            'topic_id' => $g['topic_id'],
            'topic' => $names[$g['topic_id']] ?? '',
            'issue' => $g['issue'],
            'files' => count($g['files']),
        ], array_values($groups));
        usort($items, fn (array $a, array $b) => $b['files'] <=> $a['files'] ?: strcmp($a['topic'].$a['issue'], $b['topic'].$b['issue']));

        $defects = array_sum(array_column($items, 'files'));
        $running = 0;
        $vital = 0;
        foreach ($items as &$item) {
            $before = $defects > 0 ? $running / $defects * 100 : 0;
            $running += $item['files'];
            $item['files_pct'] = ReportRules::percent($item['files'], $total, 1) ?? 0.0;
            $item['share'] = ReportRules::percent($item['files'], $defects, 1) ?? 0.0;
            $item['cumulative'] = ReportRules::percent($running, $defects, 1) ?? 0.0;
            $item['vital'] = $before < ReportRules::PASS_PERCENT;
            $vital += $item['vital'] ? 1 : 0;
        }
        unset($item);

        $topics = [];
        foreach ($topicFiles as $topicId => $t) {
            $topics[] = [
                'topic_id' => $topicId,
                'topic' => $names[$topicId] ?? '',
                'files' => count($t['files']),
                'files_pct' => ReportRules::percent(count($t['files']), $total) ?? 0.0,
                'issues' => count($t['issues']),
            ];
        }
        usort($topics, fn (array $a, array $b) => $b['files'] <=> $a['files']);

        return [
            'start' => $period->start,
            'end' => $period->end,
            'cases' => $total,
            'defects' => $defects,
            'vital' => $vital,
            'items' => $items,
            'topics' => $topics,
        ];
    }
}
