<?php

namespace App\Application\Report;

use App\Domain\Report\AuditModule;
use App\Domain\Report\ReportPeriod;
use App\Domain\Report\ReportRules;
use App\Domain\Report\ReportSource;
use App\Domain\Report\Tally;
use App\Domain\Report\TopicTally;

/**
 * "รายแพทย์ผู้รักษา" (admins only): each doctor's scores, Missing / No count and three weakest topics.
 * A doctor with fewer cases than the minimum is listed, but not rated, and sorts after the rated ones.
 */
final class DoctorReport
{
    public const SORTS = ['pct_asc', 'pct_desc', 'cases'];

    public const NO_DOCTOR = 'ไม่ระบุแพทย์';

    public function __construct(private ReportSource $source) {}

    /** @return array<string, mixed> */
    public function run(AuditModule $module, ReportPeriod $period, int $minCases, string $sort): array
    {
        $doctors = [];
        $doctorOf = [];
        $all = new Tally;
        foreach ($this->source->cases($module, $period->start, $period->end) as $case) {
            $doctors[$case->doctorId] ??= ['name' => $case->doctorName ?? self::NO_DOCTOR, 'tally' => new Tally, 'topics' => []];
            $doctors[$case->doctorId]['tally']->add($case);
            $doctorOf[$case->id] = $case->doctorId;
            $all->add($case);
        }
        foreach ($this->source->details($module, $period->start, $period->end) as $d) {
            if (isset($doctorOf[$d->caseId])) {
                ($doctors[$doctorOf[$d->caseId]]['topics'][$d->topicId] ??= new TopicTally)->add($d);
            }
        }
        $topics = $this->source->topics($module);

        $rows = [];
        foreach ($doctors as $doctorId => $doc) {
            $missing = 0;
            $noRecord = 0;
            foreach ($doc['topics'] as $t) {
                $missing += $t->missing;
                $noRecord += $t->noRecord;
            }
            $weak = [];
            foreach ($topics as $topic) {
                $percent = isset($doc['topics'][$topic->id]) ? $doc['topics'][$topic->id]->percent(1) : null;
                if ($percent !== null) {
                    $weak[] = ['topic' => $topic->name, 'percent' => $percent];
                }
            }
            usort($weak, fn (array $a, array $b) => $a['percent'] <=> $b['percent']);
            $tally = $doc['tally'];
            $rows[] = [
                'id' => $doctorId,
                'name' => $doc['name'],
                ...$tally->toArray(),
                'enough' => $tally->cases >= $minCases,
                'missing' => $missing,
                'no_record' => $noRecord,
                'weak' => array_slice($weak, 0, 3),
            ];
        }
        usort($rows, function (array $a, array $b) use ($sort) {
            if ($a['enough'] !== $b['enough']) {
                return $a['enough'] ? -1 : 1;
            }

            return match ($sort) {
                'cases' => $b['cases'] <=> $a['cases'],
                'pct_desc' => ($b['percent'] ?? 0) <=> ($a['percent'] ?? 0),
                default => ($a['percent'] ?? 0) <=> ($b['percent'] ?? 0),
            };
        });
        $rated = array_filter($rows, fn (array $r) => $r['enough']);

        return [
            'start' => $period->start,
            'end' => $period->end,
            'min_cases' => $minCases,
            'cases' => $all->cases,
            'percent' => $all->percent(),
            'rated' => count($rated),
            'below_pass' => count(array_filter($rated, fn (array $r) => ($r['percent'] ?? 0) < ReportRules::PASS_PERCENT)),
            'doctors' => $rows,
        ];
    }
}
