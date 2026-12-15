<?php

namespace App\Application\Report;

use App\Domain\Report\AuditModule;
use App\Domain\Report\ReportCase;
use App\Domain\Report\ReportPeriod;
use App\Domain\Report\ReportRules;
use App\Domain\Report\ReportSource;

/**
 * "รายงานเปรียบเทียบตามแผนก" (the legacy mra/report/department_comparison.php): the mean case percent of each
 * department over IPD, OPD or both, and of each ward (IPD only). Averages are of the stored case percents, as legacy.
 */
final class DepartmentComparison
{
    public const SOURCES = ['all', 'ipd', 'opd'];

    public const NO_DEPARTMENT = 'ไม่ระบุแผนก';

    public const NO_WARD = 'ไม่ระบุตึก/หอผู้ป่วย';

    public function __construct(private ReportSource $source) {}

    /** @return array<string, mixed> */
    public function run(ReportPeriod $period, string $source, string $search): array
    {
        $ipd = $source === 'opd' ? [] : $this->cases(AuditModule::Ipd, $period, $search);
        $opd = $source === 'ipd' ? [] : $this->cases(AuditModule::Opd, $period, $search);

        $departments = [];
        foreach ([...$ipd, ...$opd] as $case) {
            $departments[$case->deptName ?? self::NO_DEPARTMENT][] = $case->percent;
        }
        $departmentRows = $this->rows($departments);
        usort($departmentRows, fn (array $a, array $b) => [$b['average'], $b['cases'], $a['name']] <=> [$a['average'], $a['cases'], $b['name']]);

        $wardRows = null;
        if ($source !== 'opd') {
            $wards = [];
            foreach ($ipd as $case) {
                $wards[$case->unitName ?? self::NO_WARD][] = $case->percent;
            }
            $wardRows = $this->rows($wards);
            usort($wardRows, fn (array $a, array $b) => [$b['cases'], $b['average'], $a['name']] <=> [$a['cases'], $a['average'], $b['name']]);
            $wardCases = array_sum(array_column($wardRows, 'cases'));
            $wardRows = array_map(fn (array $r) => [...$r, 'share' => ReportRules::percent($r['cases'], $wardCases) ?? 0.0], $wardRows);
        }

        return [
            'start' => $period->start,
            'end' => $period->end,
            'source' => $source,
            'summary' => $this->summary($departmentRows),
            'departments' => $departmentRows,
            'ward_summary' => $wardRows === null ? null : $this->summary($wardRows),
            'wards' => $wardRows,
        ];
    }

    /**
     * The scored cases of the period, narrowed to those whose AN/VN, HN or patient name holds the search text.
     *
     * @return list<ReportCase>
     */
    private function cases(AuditModule $module, ReportPeriod $period, string $search): array
    {
        $cases = $this->source->cases($module, $period->start, $period->end);
        if ($search === '') {
            return $cases;
        }

        return array_values(array_filter($cases, fn (ReportCase $c) => mb_stripos($c->key, $search) !== false
            || mb_stripos((string) $c->hn, $search) !== false
            || mb_stripos((string) $c->patientName, $search) !== false));
    }

    /**
     * @param  array<string, list<float>>  $groups  case percents by group name
     * @return list<array{name: string, cases: int, passed: int, pass_rate: float, average: float}>
     */
    private function rows(array $groups): array
    {
        $rows = [];
        foreach ($groups as $name => $percents) {
            $passed = count(array_filter($percents, fn (float $p) => $p >= ReportRules::PASS_PERCENT));
            $rows[] = [
                'name' => (string) $name,
                'cases' => count($percents),
                'passed' => $passed,
                'pass_rate' => ReportRules::percent($passed, count($percents)) ?? 0.0,
                'average' => ReportRules::storedMean($percents),
            ];
        }

        return $rows;
    }

    /**
     * The groups' totals; the overall mean weighs each group's rounded mean by its cases, as legacy did.
     *
     * @param  list<array{cases: int, passed: int, average: float}>  $rows
     * @return array{groups: int, cases: int, passed: int, average: float}
     */
    private function summary(array $rows): array
    {
        $cases = array_sum(array_column($rows, 'cases'));
        $weighted = array_sum(array_map(fn (array $r) => $r['average'] * $r['cases'], $rows));

        return [
            'groups' => count($rows),
            'cases' => $cases,
            'passed' => array_sum(array_column($rows, 'passed')),
            'average' => $cases > 0 ? round($weighted / $cases, 2) : 0.0,
        ];
    }
}
