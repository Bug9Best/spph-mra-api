<?php

namespace App\Application\Report;

use App\Domain\Report\PsychAuditedCase;
use App\Domain\Report\PsychModule;
use App\Domain\Report\PsychReportSource;
use App\Domain\Report\ReportPeriod;

/**
 * "รายงานผลการปฏิบัติงาน Auditor (Psych IPD / OPD)": audits and their mean percent per auditor, by audit date,
 * busiest first. As on the legacy pages, IPD counts every audit and OPD counts each VN once.
 */
final class PsychAuditorReport
{
    public function __construct(private PsychReportSource $source) {}

    /** @return array<string, mixed> */
    public function run(PsychModule $module, ReportPeriod $period): array
    {
        $groups = [];
        foreach ($this->source->cases($module, $period->start, $period->end) as $case) {
            $groups[$case->auditorId ?? 0][] = $case;
        }
        $rows = array_map(function (array $cases) use ($module) {
            /** @var list<PsychAuditedCase> $cases */
            $files = $module === PsychModule::Opd ? count(array_unique(array_map(fn (PsychAuditedCase $c) => $c->key, $cases))) : count($cases);
            $average = array_sum(array_map(fn (PsychAuditedCase $c) => $c->percent, $cases)) / count($cases);

            return [
                'auditor_id' => $cases[0]->auditorId,
                'name' => $cases[0]->auditorName ?? 'Unknown',
                'files' => $files,
                'average' => round($average, 2),
            ];
        }, array_values($groups));
        usort($rows, fn (array $a, array $b) => [$b['files'], $a['name']] <=> [$a['files'], $b['name']]);

        return ['start' => $period->start, 'end' => $period->end, 'rows' => $rows];
    }
}
