<?php

namespace App\Application\Report;

use App\Domain\Report\AuditModule;
use App\Domain\Report\ReportPeriod;
use App\Domain\Report\ReportRules;
use App\Domain\Report\ReportSource;

/**
 * "ผลงานผู้ตรวจ" (admins only): each auditor's workload, the mean score they give against everyone's mean,
 * their NA / Missing / No rates and how long after the visit they audit.
 * An auditor with enough cases whose mean is 5 points or more off the overall mean is flagged.
 */
final class AuditorReport
{
    public const BAND = 5.0;

    public function __construct(private ReportSource $source) {}

    /** @return array<string, mixed> */
    public function run(AuditModule $module, ReportPeriod $period, int $minCases): array
    {
        $auditors = [];
        $auditorOf = [];
        $percentSum = 0.0;
        $score = 0.0;
        $fullScore = 0.0;
        $files = 0;
        foreach ($this->source->cases($module, $period->start, $period->end) as $case) {
            $a = &$auditors[$case->auditorId];
            $a ??= ['name' => $case->auditorName, 'files' => 0, 'percent_sum' => 0.0, 'passed' => 0, 'lead_sum' => 0, 'lead_n' => 0,
                'first' => null, 'last' => null, 'items' => 0, 'na' => 0, 'missing' => 0, 'no_record' => 0];
            $a['files']++;
            $a['percent_sum'] += $case->percent;
            $a['passed'] += $case->passed() ? 1 : 0;
            if ($case->auditDate !== null) {
                $a['lead_sum'] += (int) (new \DateTimeImmutable($case->date))->diff(new \DateTimeImmutable($case->auditDate))->format('%r%a');
                $a['lead_n']++;
                $a['first'] = $a['first'] === null ? $case->auditDate : min($a['first'], $case->auditDate);
                $a['last'] = $a['last'] === null ? $case->auditDate : max($a['last'], $case->auditDate);
            }
            unset($a);
            $auditorOf[$case->id] = $case->auditorId;
            $files++;
            $percentSum += $case->percent;
            $score += $case->score;
            $fullScore += $case->fullScore;
        }
        foreach ($this->source->details($module, $period->start, $period->end) as $d) {
            if (isset($auditorOf[$d->caseId])) {
                $a = &$auditors[$auditorOf[$d->caseId]];
                $a['items']++;
                $a['na'] += $d->na ? 1 : 0;
                $a['missing'] += $d->missing ? 1 : 0;
                $a['no_record'] += $d->noRecord ? 1 : 0;
                unset($a);
            }
        }
        $mean = $files > 0 ? $percentSum / $files : 0.0;

        $rows = [];
        foreach ($auditors as $auditorId => $a) {
            $average = round($a['percent_sum'] / $a['files'], 2);
            $delta = round($average - $mean, 2);
            $enough = $a['files'] >= $minCases && $auditorId > 0;
            $rows[] = [
                'id' => $auditorId,
                'name' => $a['name'] ?? ($auditorId > 0 ? "ผู้ตรวจรหัส {$auditorId} (ไม่พบชื่อ)" : '(ไม่ระบุผู้ตรวจ)'),
                'files' => $a['files'],
                'enough' => $enough,
                'average' => $average,
                'delta' => $delta,
                'pass_rate' => ReportRules::percent($a['passed'], $a['files'], 1),
                'na_rate' => ReportRules::percent($a['na'], $a['items']),
                'missing_rate' => ReportRules::percent($a['missing'], $a['items']),
                'no_record_rate' => ReportRules::percent($a['no_record'], $a['items']),
                'lead_days' => $a['lead_n'] > 0 ? round($a['lead_sum'] / $a['lead_n'], 1) : null,
                'first' => $a['first'],
                'last' => $a['last'],
                'flag' => match (true) {
                    $enough && $delta >= self::BAND => 'lenient',
                    $enough && $delta <= -self::BAND => 'strict',
                    default => null,
                },
            ];
        }
        usort($rows, fn (array $a, array $b) => $b['files'] <=> $a['files']);

        return [
            'start' => $period->start,
            'end' => $period->end,
            'min_cases' => $minCases,
            'band' => self::BAND,
            'files' => $files,
            'mean' => round($mean, 2),
            'percent' => ReportRules::percent($score, $fullScore),
            'flagged' => count(array_filter($rows, fn (array $r) => $r['flag'] !== null)),
            'auditors' => $rows,
        ];
    }
}
