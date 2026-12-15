<?php

namespace App\Application\Hait;

use App\Domain\Hait\HaitOpdRepository;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\Report\HaitOpdReportRepository;
use App\Domain\Hait\Report\HaitQualityRepository;
use App\Domain\Hait\Report\IcdTally;
use App\Domain\Hospital\HospitalSettingsStore;

/**
 * The older OPD pages: the dashboard of A1 scores and ICD errors (report/hait_dashboard.php) with the grades and the
 * most frequent remarks (hait_opd_dashboard.php), the paper sheet of every code (hait_opd_summary.php) and the
 * code list (hait_icd_summary.php). The two code lists name patients: admins only.
 */
final class HaitOpdReports
{
    public const DEFECT_TOP = 10;

    public function __construct(
        private HaitOpdReportRepository $opd,
        private HaitQualityRepository $quality,
        private HaitOpdRepository $forms,
        private HospitalSettingsStore $hospital,
    ) {}

    /** @return array<string, mixed> */
    public function dashboard(string $start, string $end): array
    {
        $grades = $this->opd->recordGrades($start, $end);
        $icd = new IcdTally;
        foreach ($this->quality->icdHeads(HaitScope::Opd, $start, $end, null) as $h) {
            $icd->add($h);
        }
        $totals = [];
        foreach ($this->opd->topicTotals($start, $end) as $t) {
            $totals[$t['topic_id']] = $t;
        }
        $names = [];
        $topics = [];
        foreach ($this->forms->topics(HaitScope::Opd) as $t) {
            $names[$t->id] = $t->name;
            $row = $totals[$t->id] ?? ['raw' => 0.0, 'rows' => 0, 'na' => 0];
            $n = $row['rows'] - $row['na'];
            $full = $n * $t->maxScore;
            $topics[] = [
                'id' => $t->id, 'name' => $t->name, 'max' => $t->maxScore, 'raw' => $row['raw'], 'n' => $n, 'full' => $full,
                'pct' => $full > 0 ? round($row['raw'] / $full * 100, 2) : null,
            ];
        }
        $letters = [];
        foreach (IcdTally::LETTERS as $l) {
            $letters[] = ['letter' => $l, 'count' => $icd->letters[$l], 'pct' => $icd->codes > 0 ? round($icd->letters[$l] / $icd->codes * 100, 2) : null];
        }

        return [
            'visits' => $grades['n'], 'mean' => $grades['mean'] === null ? null : round($grades['mean'], 2),
            'grades' => ['a' => $grades['a'], 'b' => $grades['b'], 'c' => $grades['c'], 'd' => $grades['d']],
            'codes' => $icd->codes, 'correct' => $icd->correct, 'accuracy' => $icd->codes > 0 ? round($icd->correct / $icd->codes * 100, 2) : null,
            'topics' => $topics, 'letters' => $letters, 'defects' => $this->defects($start, $end, $names),
        ];
    }

    /**
     * Every OPD code of the period on the ministry's paper sheet, with the A-H tally.
     *
     * @return array<string, mixed>
     */
    public function codeSheet(string $start, string $end): array
    {
        $rows = $this->opd->codeSheet($start, $end);
        $letters = array_fill_keys(IcdTally::LETTERS, 0);
        foreach ($rows as $r) {
            if (isset($letters[$r['assessment_code']])) {
                $letters[$r['assessment_code']]++;
            }
        }
        $errors = array_sum($letters);

        return [
            'hospital' => $this->hospital->get()->name, 'rows' => $rows, 'letters' => array_values($letters), 'errors' => $errors,
            'codes' => count($rows), 'error_pct' => $rows === [] ? 0.0 : round($errors / count($rows) * 100, 2),
        ];
    }

    /** @return array{total: int, rows: list<array<string, mixed>>} */
    public function codes(string $start, string $end, ?string $search, ?string $result, int $page, ?int $perPage): array
    {
        return $this->opd->codePage($start, $end, $search, $result, $page, $perPage);
    }

    /**
     * The most frequent remarks per topic, as the legacy top-10 defects: a remark is a JSON list or comma-separated,
     * "-" and "ปกติ" are not problems.
     *
     * @param  array<int, string>  $names
     * @return list<array{topic: string, issue: string, count: int}>
     */
    private function defects(string $start, string $end, array $names): array
    {
        $stats = [];
        foreach ($this->opd->remarks($start, $end) as $r) {
            $raw = $r['remark'];
            $items = str_starts_with($raw, '[') ? (json_decode($raw, true) ?: []) : explode(',', $raw);
            $topic = $names[$r['topic_id']] ?? 'หัวข้อ '.$r['topic_id'];
            foreach ($items as $text) {
                $text = trim((string) $text);
                if ($text === '' || $text === '-' || $text === 'ปกติ' || $text === '0') {
                    continue;
                }
                $key = $topic.'::'.$text;
                $stats[$key] ??= ['topic' => $topic, 'issue' => $text, 'count' => 0];
                $stats[$key]['count']++;
            }
        }
        uasort($stats, fn (array $a, array $b) => $b['count'] <=> $a['count']);

        return array_slice(array_values($stats), 0, self::DEFECT_TOP);
    }
}
