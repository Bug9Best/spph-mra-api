<?php

namespace App\Application\Report;

use App\Domain\Report\AuditModule;
use App\Domain\Report\ReportCase;
use App\Domain\Report\ReportPeriod;
use App\Domain\Report\ReportSource;
use App\Domain\Shared\Clock;

/**
 * "งานค้างตรวจ" (OPD): visits imported from the HIS that have no score yet (the drafts),
 * with each import batch's progress, the backlog per clinic and how long it has waited.
 */
final class OpdBacklog
{
    /** Age bands in days since the import. */
    public const AGES = ['0-7' => [0, 7], '8-14' => [8, 14], '15-30' => [15, 30], '31+' => [31, PHP_INT_MAX]];

    /** The page lists this many of the oldest; the export gets all. */
    public const SHOWN = 200;

    public function __construct(private ReportSource $source, private Clock $clock) {}

    /** @return array<string, mixed> */
    public function run(ReportPeriod $period, ?int $unitId, bool $all = false): array
    {
        $module = AuditModule::Opd;
        $today = $this->clock->now()->setTime(0, 0);
        $batches = $this->source->importBatches('std_opd');
        $rows = array_values(array_filter(
            $this->source->cases($module, $period->start, $period->end, $unitId, true),
            fn (ReportCase $c) => $c->batchId !== null || $c->isDraft(),
        ));
        usort($rows, fn (ReportCase $a, ReportCase $b) => [$a->createdAt ?? '', $a->id] <=> [$b->createdAt ?? '', $b->id]);

        $byBatch = [];
        $byUnit = [];
        $ages = array_fill_keys(array_keys(self::AGES), 0);
        $pending = [];
        foreach ($rows as $c) {
            $key = $c->batchId ?? 0;
            $byBatch[$key] ??= [
                'name' => $c->batchId === null ? '(ไม่ได้มาจากการนำเข้า)' : ($batches[$c->batchId]['name'] ?? "ชุด #{$c->batchId}"),
                'imported_at' => $c->batchId === null ? null : ($batches[$c->batchId]['at'] ?? null),
                'total' => 0,
                'pending' => 0,
            ];
            $byBatch[$key]['total']++;
            if (! $c->isDraft()) {
                continue;
            }
            $byBatch[$key]['pending']++;
            $unit = $c->unitName ?? $module->noUnitName();
            $byUnit[$unit] = ($byUnit[$unit] ?? 0) + 1;
            $age = $c->createdAt === null ? 0 : (int) (new \DateTimeImmutable(substr($c->createdAt, 0, 10)))->diff($today)->format('%r%a');
            foreach (self::AGES as $band => [$low, $high]) {
                if ($age >= $low && $age <= $high) {
                    $ages[$band]++;
                    break;
                }
            }
            $pending[] = [
                'id' => $c->id,
                'vn' => $c->key,
                'hn' => $c->hn,
                'unit' => $unit,
                'doctor' => $c->doctorName ?? DoctorReport::NO_DOCTOR,
                'visit_date' => $c->date,
                'imported_at' => $c->createdAt,
                'age_days' => $age,
                'batch' => $c->batchId === null ? null : ($batches[$c->batchId]['name'] ?? "#{$c->batchId}"),
            ];
        }
        arsort($byUnit);
        $imported = array_filter($rows, fn (ReportCase $c) => $c->batchId !== null);
        $importedDone = count(array_filter($imported, fn (ReportCase $c) => ! $c->isDraft()));

        return [
            'start' => $period->start,
            'end' => $period->end,
            'today' => $today->format('Y-m-d'),
            'pending' => count($pending),
            'imported' => count($imported),
            'imported_done' => $importedDone,
            'oldest_days' => $pending ? max(array_column($pending, 'age_days')) : 0,
            'ages' => array_map(fn (string $band, int $n) => ['band' => $band, 'count' => $n], array_keys($ages), $ages),
            'batches' => array_values(array_map(fn (array $b) => [...$b, 'done' => $b['total'] - $b['pending']], $byBatch)),
            'units' => array_map(fn (string|int $name, int $n) => ['name' => (string) $name, 'pending' => $n], array_keys($byUnit), $byUnit),
            'items' => $all ? $pending : array_slice($pending, 0, self::SHOWN),
        ];
    }
}
