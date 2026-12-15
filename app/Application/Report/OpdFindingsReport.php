<?php

namespace App\Application\Report;

use App\Domain\Report\AuditModule;
use App\Domain\Report\FiscalYear;
use App\Domain\Report\ReportPeriod;
use App\Domain\Report\ReportRules;
use App\Domain\Report\ReportSource;

/**
 * "ประเด็นภาพรวม 4 ข้อ" (OPD): how often the form's four overall findings were ticked,
 * overall, per clinic, per fiscal quarter and (admins only) per doctor.
 */
final class OpdFindingsReport
{
    public const FINDINGS = ['handwriting', 'no_time', 'no_signature', 'no_icd10'];

    public function __construct(private ReportSource $source) {}

    /** @return array<string, mixed> */
    public function run(ReportPeriod $period, ?int $unitId, bool $withDoctors): array
    {
        $module = AuditModule::Opd;
        $all = $this->blank();
        $units = [];
        $doctors = [];
        $quarters = [];
        foreach ($this->source->cases($module, $period->start, $period->end, $unitId) as $case) {
            $found = array_values(array_intersect(self::FINDINGS, $case->findings));
            $quarter = FiscalYear::of($case->date).'-Q'.FiscalYear::quarter($case->date);
            $this->bump($all, $found);
            $this->bump($units[$case->unitName ?? $module->noUnitName()], $found);
            $this->bump($doctors[$case->doctorName ?? DoctorReport::NO_DOCTOR], $found);
            $this->bump($quarters[$quarter], $found);
        }
        ksort($quarters);
        $byCases = fn (array $a, array $b) => $b['cases'] <=> $a['cases'];
        uasort($units, $byCases);
        uasort($doctors, $byCases);

        return [
            'start' => $period->start,
            'end' => $period->end,
            'overall' => $this->row('ทั้งหมด', $all),
            'units' => $this->rows($units),
            'quarters' => $this->rows($quarters),
            'doctors' => $withDoctors ? $this->rows($doctors) : null,
        ];
    }

    /** @return array{cases: int, any: int, counts: array<string, int>} */
    private function blank(): array
    {
        return ['cases' => 0, 'any' => 0, 'counts' => array_fill_keys(self::FINDINGS, 0)];
    }

    /**
     * @param  array{cases: int, any: int, counts: array<string, int>}|null  $group
     * @param  list<string>  $found
     */
    private function bump(?array &$group, array $found): void
    {
        $group ??= $this->blank();
        $group['cases']++;
        $group['any'] += $found ? 1 : 0;
        foreach ($found as $key) {
            $group['counts'][$key]++;
        }
    }

    /**
     * @param  array<string, array{cases: int, any: int, counts: array<string, int>}>  $groups
     * @return list<array<string, mixed>>
     */
    private function rows(array $groups): array
    {
        return array_map(fn (string|int $name, array $g) => $this->row((string) $name, $g), array_keys($groups), $groups);
    }

    /**
     * @param  array{cases: int, any: int, counts: array<string, int>}  $g
     * @return array<string, mixed>
     */
    private function row(string $name, array $g): array
    {
        return [
            'name' => $name,
            'cases' => $g['cases'],
            'enough' => $g['cases'] >= ReportRules::MIN_CASES,
            'counts' => $g['counts'],
            'rates' => array_map(fn (int $n) => ReportRules::percent($n, $g['cases'], 1) ?? 0.0, $g['counts']),
            'any' => $g['any'],
            'any_rate' => ReportRules::percent($g['any'], $g['cases'], 1) ?? 0.0,
        ];
    }
}
