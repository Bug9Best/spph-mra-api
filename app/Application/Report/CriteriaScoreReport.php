<?php

namespace App\Application\Report;

use App\Domain\Report\AuditModule;
use App\Domain\Report\ReportCase;
use App\Domain\Report\ReportDetail;
use App\Domain\Report\ReportPeriod;
use App\Domain\Report\ReportRules;
use App\Domain\Report\ReportSource;

/**
 * "IPD / OPD - สรุปคะแนน": each topic's pooled score in the period and how many topics reach 80%.
 * On IPD, an optional topic (7-11) scored 0 without an NA mark is taken as "probably not applicable" and left out,
 * as the legacy report did for audits saved before topics could be marked NA.
 */
final class CriteriaScoreReport
{
    public function __construct(private ReportSource $source) {}

    /** @return array<string, mixed> */
    public function run(AuditModule $module, ReportPeriod $period): array
    {
        $cases = $this->source->cases($module, $period->start, $period->end);
        $details = $this->source->details($module, $period->start, $period->end);
        $optional = $module->optionalTopics();
        $skipped = fn (ReportDetail $d) => in_array($d->topicId, $optional, true) && $d->rawScore == 0 && $d->maxScore > 0;

        $sums = [];
        $perCase = [];
        foreach ($details as $d) {
            if ($skipped($d)) {
                continue;
            }
            $sums[$d->topicId]['raw'] = ($sums[$d->topicId]['raw'] ?? 0) + $d->rawScore;
            $sums[$d->topicId]['max'] = ($sums[$d->topicId]['max'] ?? 0) + $d->maxScore;
            if ($d->maxScore > 0) {
                $perCase[$d->caseId]['raw'] = ($perCase[$d->caseId]['raw'] ?? 0) + $d->rawScore;
                $perCase[$d->caseId]['max'] = ($perCase[$d->caseId]['max'] ?? 0) + $d->maxScore;
            }
        }

        $topics = [];
        $passed = 0;
        $failed = 0;
        foreach ($this->source->topics($module) as $topic) {
            $raw = $sums[$topic->id]['raw'] ?? 0;
            $max = $sums[$topic->id]['max'] ?? 0;
            $allNa = $max == 0;
            $suspected = ! $allNa && $raw == 0 && in_array($topic->id, $optional, true);
            $percent = $allNa ? null : ReportRules::percent($raw, $max);
            if (! $allNa && ! $suspected) {
                $percent >= ReportRules::PASS_PERCENT ? $passed++ : $failed++;
            }
            $topics[] = ['id' => $topic->id, 'name' => $topic->name, 'score' => $raw, 'full_score' => $max, 'percent' => $percent, 'all_na' => $allNa, 'suspected' => $suspected];
        }

        return [
            'start' => $period->start,
            'end' => $period->end,
            'cases' => $module->isInpatient() ? count($perCase) : count($cases),
            'average' => $this->average($module, $cases, $perCase),
            'topics_passed' => $passed,
            'topics_failed' => $failed,
            'topics' => $topics,
        ];
    }

    /**
     * IPD recomputes each case's percent from its topic rows (old totals were saved by older rules);
     * OPD averages the saved case percents, as each legacy page did.
     *
     * @param  list<ReportCase>  $cases
     * @param  array<int, array{raw: float, max: float}>  $perCase
     */
    private function average(AuditModule $module, array $cases, array $perCase): ?float
    {
        $percents = $module->isInpatient()
            ? array_map(fn (array $c) => $c['raw'] / $c['max'] * 100, $perCase)
            : array_map(fn ($c) => $c->percent, $cases);

        return $percents ? round(array_sum($percents) / count($percents), 2) : null;
    }
}
