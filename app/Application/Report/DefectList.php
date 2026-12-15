<?php

namespace App\Application\Report;

use App\Domain\Report\AuditModule;
use App\Domain\Report\ReportPeriod;
use App\Domain\Report\ReportRemarks;
use App\Domain\Report\ReportSource;

/**
 * "รายการแฟ้มที่พบจุดบกพร่อง" (the legacy mra/report/detailed_defects.php): every IPD record and topic whose
 * remark names an issue, with the issues; newest discharge first, then by AN and topic (legacy listed them in
 * table order, which moved a record to the end whenever it was edited). NA topics are left out.
 */
final class DefectList
{
    public const PER_PAGE = [25, 50, 100];

    public function __construct(private ReportSource $source) {}

    /**
     * @param  int|null  $perPage  null lists every row (for the export)
     * @return array<string, mixed>
     */
    public function run(ReportPeriod $period, int $page, ?int $perPage): array
    {
        $module = AuditModule::Ipd;
        $cases = [];
        foreach ($this->source->cases($module, $period->start, $period->end) as $case) {
            $cases[$case->id] = $case;
        }
        $topics = [];
        foreach ($this->source->topics($module) as $topic) {
            $topics[$topic->id] = $topic->name;
        }

        $groups = [];
        foreach ($this->source->details($module, $period->start, $period->end) as $detail) {
            $case = $cases[$detail->caseId] ?? null;
            if ($case === null || $detail->na) {
                continue;
            }
            $issues = array_values(array_unique(ReportRemarks::issues($detail->remark)));
            if ($issues === []) {
                continue;
            }
            $key = $detail->caseId.'::'.$detail->topicId;
            $groups[$key] ??= [
                'topic_id' => $detail->topicId,
                'id' => $case->id,
                'an' => $case->key,
                'patient_name' => $case->patientName,
                'discharge_date' => $case->date,
                'topic' => $topics[$detail->topicId] ?? "หัวข้อ {$detail->topicId}",
                'issues' => [],
            ];
            $groups[$key]['issues'] = array_values(array_unique([...$groups[$key]['issues'], ...$issues]));
        }
        usort($groups, fn (array $a, array $b) => [$b['discharge_date'], $a['an'], $a['topic_id']] <=> [$a['discharge_date'], $b['an'], $b['topic_id']]);
        $rows = array_map(function (array $row) {
            unset($row['topic_id']);

            return $row;
        }, $groups);
        $total = count($rows);
        $pages = $perPage === null ? 1 : max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);

        return [
            'start' => $period->start,
            'end' => $period->end,
            'files' => count($cases),
            'files_with_defects' => count(array_unique(array_column($rows, 'id'))),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'pages' => $pages,
            'rows' => $perPage === null ? $rows : array_slice($rows, ($page - 1) * $perPage, $perPage),
        ];
    }
}
