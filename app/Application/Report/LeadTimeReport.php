<?php

namespace App\Application\Report;

use App\Domain\Report\AuditModule;
use App\Domain\Report\ReportPeriod;
use App\Domain\Report\ReportSource;
use DateTimeImmutable;

/**
 * "รายงาน Lead Time" (the legacy mra/report/lead_time_report.php, closed for repair there): the days from
 * discharge (IPD) or visit (OPD) to the audit, per record, averaged and grouped into four ranges.
 * Records with no audit date are left out; the list runs from the longest wait down.
 */
final class LeadTimeReport
{
    /** The legacy ranges: up to 7 days, 8–15, 16–30 and over 30, by their upper bound. */
    public const RANGES = [['label' => 'ภายใน 7 วัน', 'max' => 7], ['label' => '8-15 วัน', 'max' => 15], ['label' => '16-30 วัน', 'max' => 30], ['label' => 'เกิน 30 วัน', 'max' => null]];

    public function __construct(private ReportSource $source) {}

    /** @return array<string, mixed> */
    public function run(AuditModule $module, ReportPeriod $period): array
    {
        $rows = [];
        foreach ($this->source->cases($module, $period->start, $period->end) as $case) {
            if ($case->auditDate === null) {
                continue;
            }
            $rows[] = [
                'id' => $case->id,
                'key' => $case->key,
                'hn' => $case->hn,
                'patient_name' => $case->patientName,
                'unit' => $case->unitName,
                'date' => $case->date,
                'audit_date' => $case->auditDate,
                'days' => self::days($case->date, $case->auditDate),
            ];
        }
        usort($rows, fn (array $a, array $b) => [$b['days'], $b['date'], $a['key']] <=> [$a['days'], $a['date'], $b['key']]);

        $days = array_column($rows, 'days');
        $ranges = array_map(fn (array $range) => ['label' => $range['label'], 'cases' => 0], self::RANGES);
        foreach ($days as $day) {
            foreach (self::RANGES as $i => $range) {
                if ($range['max'] === null || $day <= $range['max']) {
                    $ranges[$i]['cases']++;
                    break;
                }
            }
        }

        return [
            'start' => $period->start,
            'end' => $period->end,
            'module' => $module->value,
            'summary' => [
                'cases' => count($days),
                'average' => $days === [] ? null : round(array_sum($days) / count($days), 1),
                'min' => $days === [] ? null : min($days),
                'max' => $days === [] ? null : max($days),
            ],
            'ranges' => $ranges,
            'rows' => $rows,
        ];
    }

    /** Whole days from the event to the audit, as MySQL DATEDIFF counts them (negative when the audit came first). */
    private static function days(string $from, string $to): int
    {
        $diff = (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to));

        return $diff->invert ? -$diff->days : $diff->days;
    }
}
