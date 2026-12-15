<?php

namespace App\Application\Report;

use App\Domain\Report\AuditModule;
use App\Domain\Report\ReportPeriod;
use App\Domain\Report\ReportRules;
use App\Domain\Report\ReportSource;

/**
 * "ครั้งแรก vs ติดตามผล" (OPD): files grouped by how many follow-up topics (5-7) were documented,
 * comparing the History (2), Treatment (4) and Follow-up (5-7) scores, overall and per clinic.
 */
final class OpdVisitTypeReport
{
    public const HISTORY = [2];

    public const TREATMENT = [4];

    public const FOLLOW_UP = [5, 6, 7];

    public const GROUPS = ['ไม่มี Follow up (ครั้งแรก/ครั้งเดียว)', 'มี Follow up 1 ครั้ง', 'มี Follow up 2 ครั้ง', 'มี Follow up 3 ครั้ง'];

    public function __construct(private ReportSource $source) {}

    /** @return array<string, mixed> */
    public function run(ReportPeriod $period, ?int $unitId): array
    {
        $module = AuditModule::Opd;
        $files = [];
        foreach ($this->source->details($module, $period->start, $period->end, $unitId) as $d) {
            $f = &$files[$d->caseId];
            $f ??= ['follow_ups' => 0, 'his' => [0.0, 0.0], 'trt' => [0.0, 0.0], 'fol' => [0.0, 0.0]];
            $part = match (true) {
                in_array($d->topicId, self::HISTORY, true) => 'his',
                in_array($d->topicId, self::TREATMENT, true) => 'trt',
                in_array($d->topicId, self::FOLLOW_UP, true) => 'fol',
                default => null,
            };
            if ($part !== null) {
                $f[$part][0] += $d->rawScore;
                $f[$part][1] += $d->maxScore;
            }
            if ($part === 'fol' && ! $d->na) {
                $f['follow_ups']++;
            }
            unset($f);
        }

        $groups = array_fill(0, count(self::GROUPS), $this->blank());
        $total = $this->blank();
        $units = [];
        foreach ($this->source->cases($module, $period->start, $period->end, $unitId) as $case) {
            if (! isset($files[$case->id])) {
                continue;
            }
            $file = $files[$case->id] + ['percent' => $case->percent];
            $group = min(3, $file['follow_ups']);
            $this->add($groups[$group], $file);
            $this->add($total, $file);
            $name = $case->unitName ?? $module->noUnitName();
            $units[$name] ??= ['all' => $this->blank(), 'follow_up' => $this->blank()];
            $this->add($units[$name]['all'], $file);
            if ($group > 0) {
                $this->add($units[$name]['follow_up'], $file);
            }
        }
        uasort($units, fn (array $a, array $b) => $b['all']['cases'] <=> $a['all']['cases']);

        $followUp = $this->score($total['fol']);
        $history = $this->score($total['his']);

        return [
            'start' => $period->start,
            'end' => $period->end,
            'cases' => $total['cases'],
            'with_follow_up' => $total['cases'] - $groups[0]['cases'],
            'history' => $history,
            'follow_up' => $followUp,
            'gap' => $followUp !== null && $history !== null ? round($followUp - $history, 1) : null,
            'groups' => array_map(fn (int $i) => [
                'name' => self::GROUPS[$i],
                'cases' => $groups[$i]['cases'],
                'average' => $groups[$i]['cases'] ? round($groups[$i]['percent_sum'] / $groups[$i]['cases'], 1) : null,
                'history' => $this->score($groups[$i]['his']),
                'treatment' => $this->score($groups[$i]['trt']),
                'follow_up' => $this->score($groups[$i]['fol']),
            ], array_keys(self::GROUPS)),
            'units' => array_map(function (string|int $name, array $u) {
                $history = $this->score($u['all']['his']);
                $followUp = $this->score($u['follow_up']['fol']);

                return [
                    'name' => (string) $name,
                    'cases' => $u['all']['cases'],
                    'with_follow_up' => $u['follow_up']['cases'],
                    'follow_up_rate' => ReportRules::percent($u['follow_up']['cases'], $u['all']['cases'], 1),
                    'history' => $history,
                    'follow_up' => $followUp,
                    'gap' => $followUp !== null && $history !== null ? round($followUp - $history, 1) : null,
                ];
            }, array_keys($units), $units),
        ];
    }

    /** @return array{cases: int, percent_sum: float, his: array{float, float}, trt: array{float, float}, fol: array{float, float}} */
    private function blank(): array
    {
        return ['cases' => 0, 'percent_sum' => 0.0, 'his' => [0.0, 0.0], 'trt' => [0.0, 0.0], 'fol' => [0.0, 0.0]];
    }

    /**
     * @param  array{cases: int, percent_sum: float, his: array{float, float}, trt: array{float, float}, fol: array{float, float}}  $group
     * @param  array{percent: float, his: array{float, float}, trt: array{float, float}, fol: array{float, float}}  $file
     */
    private function add(array &$group, array $file): void
    {
        $group['cases']++;
        $group['percent_sum'] += $file['percent'];
        foreach (['his', 'trt', 'fol'] as $part) {
            $group[$part][0] += $file[$part][0];
            $group[$part][1] += $file[$part][1];
        }
    }

    /** @param  array{float, float}  $pair */
    private function score(array $pair): ?float
    {
        return ReportRules::percent($pair[0], $pair[1], 1);
    }
}
