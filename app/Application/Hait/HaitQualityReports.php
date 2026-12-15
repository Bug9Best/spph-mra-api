<?php

namespace App\Application\Hait;

use App\Domain\Hait\HaitOpdRepository;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\HaitSettings;
use App\Domain\Hait\Report\HaitQualityRepository;
use App\Domain\Hait\Report\HaitReportRepository;
use App\Domain\Hait\Report\IcdTally;
use App\Domain\Hait\Sampling\HaitRoundRepository;
use App\Domain\Hospital\HospitalSettingsStore;
use App\Domain\Shared\Clock;

/**
 * The HAIT quality reports: ICD accuracy (report/hait_accuracy.php), clinic / ward compare (hait_clinic_compare.php),
 * the manual's summary report with its notes (hait_report_summary.php) and the executive summary (hait_exec_summary.php).
 * Units only, never a person. Targets are hospital policy from hait_settings, not ministry criteria.
 */
final class HaitQualityReports
{
    /** Clinics or wards with fewer audited records than this are flagged. */
    public const MIN_N = 3;

    public const NOTE_MAX = 4000;

    /** The short names of the letters (manual pp.10-11). */
    public const LETTER_NAMES = [
        'A' => 'รหัสผิดพลาด', 'B' => 'ไม่มีคำวินิจฉัย/หัตถการรองรับ', 'C' => 'รหัสด้อยคุณภาพ', 'D' => 'ตัวเลขไม่ครบหลัก',
        'E' => 'ใช้รหัสสาเหตุภายนอกเป็นโรคหลัก', 'F' => 'ตัวเลขมากเกินไป', 'G' => 'ควรมีแต่ไม่ปรากฏ', 'H' => 'ไม่ควรมีแต่มี',
    ];

    /** The summary report's wording of the letters (manual p.14). */
    private const SUMMARY_LETTERS = [
        'A' => 'ให้รหัสผิดพลาด', 'B' => 'มีรหัสโรคหลักทั้งๆ ที่ไม่มีคำวินิจฉัยโรคในบันทึก', 'C' => 'รหัสด้อยคุณภาพ กำกวม', 'D' => 'ให้รหัสไม่ครบทุกตำแหน่ง',
        'E' => 'ใช้รหัสสาเหตุการบาดเจ็บเป็นรหัสโรคหลัก', 'F' => 'รหัสมีตัวเลขมากเกินไป', 'G' => 'ให้รหัสไม่ครบ', 'H' => 'ให้รหัสมากเกิน',
    ];

    public function __construct(
        private HaitQualityRepository $quality,
        private HaitReportRepository $reports,
        private HaitRoundRepository $rounds,
        private HaitOpdRepository $forms,
        private HaitSettings $settings,
        private HospitalSettingsStore $hospital,
        private Clock $clock,
    ) {}

    /**
     * The three ICD accuracy figures overall, by month and by clinic (or ward for IPD).
     *
     * @return array<string, mixed>
     */
    public function accuracy(HaitScope $scope, string $start, string $end, ?int $roundId, string $by): array
    {
        $by = $scope === HaitScope::Ipd && $by === 'ward' ? 'ward' : 'dept';
        $heads = $this->quality->icdHeads($scope, $start, $end, $roundId);
        $total = new IcdTally;
        foreach ($heads as $h) {
            $total->add($h);
        }
        $byMonth = IcdTally::group($heads, fn (array $h) => $h['ym']);
        $trend = array_map(fn (string $ym) => ['ym' => $ym] + ($byMonth[$ym] ?? new IcdTally)->toArray(), self::months($start, $end));
        $names = $this->quality->unitNames($by);
        $rows = [];
        foreach (IcdTally::group($heads, fn (array $h) => (string) ($h[$by.'_id'] ?? 0)) as $key => $t) {
            $rows[] = ['key' => (string) $key, 'label' => $this->unitLabel((string) $key, $names)] + $t->toArray();
        }
        usort($rows, fn (array $a, array $b) => ($a['key'] === '0') <=> ($b['key'] === '0') ?: $b['codes'] <=> $a['codes']);

        return ['target' => $this->settings->icdTarget(), 'by' => $by, 'total' => $total->toArray(), 'trend' => $trend, 'rows' => $rows];
    }

    /**
     * Clinics (or wards for IPD) side by side: mean A1/A3 %, ICD accuracy, the most frequent letter and the rule-check %.
     *
     * @return array<string, mixed>
     */
    public function clinicCompare(HaitScope $scope, string $start, string $end, ?int $roundId, string $by, string $sort): array
    {
        $by = $scope === HaitScope::Ipd && $by === 'ward' ? 'ward' : 'dept';
        $column = $by.'_id';
        $names = $this->quality->unitNames($by);
        $records = $this->quality->recordByUnit($scope, $start, $end, $roundId, $column);
        $heads = $this->quality->icdHeads($scope, $start, $end, $roundId);
        $icd = IcdTally::group($heads, fn (array $h) => (string) ($h[$column] ?? 0));

        [$ruleStart, $ruleEnd] = [$start, $end];
        if ($roundId !== null && ($round = $this->rounds->find($roundId)) !== null) {
            $ruleStart = max($ruleStart, $round->periodStart);
            $ruleEnd = min($ruleEnd, $round->periodEnd);
        }
        $rule = $this->quality->ruleTotalsByDept($scope, $ruleStart, $ruleEnd);
        $ruleDepts = $by === 'dept' ? $rule['depts'] : [];

        $rows = [];
        $matched = 0;
        foreach (array_unique(array_merge(array_map('strval', array_keys($records)), array_map('strval', array_keys($icd)))) as $key) {
            $label = $this->unitLabel($key, $names);
            $t = $icd[$key] ?? new IcdTally;
            [$top, $topN] = $t->topLetter();
            $r = $ruleDepts[$label] ?? null;
            $ruleRow = null;
            if ($r !== null && $r['total'] > 0) {
                $ruleRow = ['pct' => IcdTally::percent($r['found'], $r['total'])] + $r;
                $matched++;
            }
            $rows[] = [
                'key' => $key, 'label' => $label, 'record_n' => $records[$key]['n'] ?? 0, 'record' => $records[$key]['mean'] ?? null,
                'heads' => $t->heads, 'codes' => $t->codes, 'pdx' => $t->pdxPercent(), 'all' => $t->allPercent(),
                'top' => $top, 'top_n' => $topN, 'rule' => $ruleRow,
            ];
        }
        usort($rows, function (array $a, array $b) use ($sort) {
            if ($a['key'] === '0' || $b['key'] === '0') {
                return ($a['key'] === '0') <=> ($b['key'] === '0');
            }
            $c = match ($sort) {
                'icd' => ($a['all'] === null) <=> ($b['all'] === null) ?: $a['all'] <=> $b['all'],
                'n' => ($b['record_n'] + $b['heads']) <=> ($a['record_n'] + $a['heads']),
                'name' => strcmp($a['label'], $b['label']),
                default => ($a['record'] === null) <=> ($b['record'] === null) ?: $a['record'] <=> $b['record'],
            };

            return $c ?: strcmp($a['label'], $b['label']);
        });

        $total = new IcdTally;
        foreach ($heads as $h) {
            $total->add($h);
        }
        $recordN = array_sum(array_column($rows, 'record_n'));
        $recordSum = array_sum(array_map(fn (array $r) => $r['record'] === null ? 0 : $r['record'] * $r['record_n'], $rows));
        $showRule = $by === 'dept' && $matched > 0;
        $ruleNote = match (true) {
            $by === 'ward' => 'ข้อมูลกฎตรวจอัตโนมัติแยกตามคลินิก ไม่แยกตามหอผู้ป่วย จึงไม่แสดงคอลัมน์นี้',
            $rule['runs'] === 0 => 'ไม่มีผลตรวจกฎอัตโนมัติ (B1) ที่ครอบคลุมช่วงเวลานี้ จึงไม่แสดงคอลัมน์ % ผิดกฎ',
            $matched === 0 => 'มีผลตรวจกฎอัตโนมัติ แต่ชื่อแผนกในไฟล์นำเข้าไม่ตรงกับชื่อคลินิกในระบบ จึงไม่แสดงคอลัมน์ % ผิดกฎ',
            default => null,
        };

        return [
            'record_target' => $this->settings->passPercent(), 'icd_target' => $this->settings->icdTarget(), 'min_n' => self::MIN_N,
            'by' => $by, 'show_rule' => $showRule, 'rule_note' => $ruleNote,
            'total' => [
                'record_n' => $recordN, 'record' => $recordN > 0 ? round($recordSum / $recordN, 2) : null,
                'codes' => $total->codes, 'correct' => $total->correct, 'all' => $total->allPercent(),
                'pdx' => $total->pdx, 'pdx_correct' => $total->pdxCorrect, 'pdx_pct' => $total->pdxPercent(),
            ],
            'rows' => $rows,
        ];
    }

    /**
     * The manual's summary report (p.14). With no round asked for it opens on the newest round with a note,
     * else the newest round with audits; round 0 means every round of the period.
     *
     * @return array<string, mixed>
     */
    public function summary(HaitScope $scope, string $start, string $end, ?int $askedRound): array
    {
        $names = array_column($this->reports->roundsOverlapping('0000-01-01', '9999-12-31', $scope, null, true), 'name', 'id');
        $roundId = $askedRound !== null && isset($names[$askedRound]) ? $askedRound : null;
        if ($askedRound === null && $names !== []) {
            $noted = $this->quality->latestNotedRound($scope);
            $roundId = $noted !== null && isset($names[$noted]) ? $noted : ($this->quality->roundsWithAudits($scope, array_keys($names))[0] ?? null);
        }

        $record = $this->quality->recordSummary($scope, $start, $end, $roundId);
        $scores = $this->quality->topicScores($scope, $start, $end, $roundId);
        $topics = [];
        foreach ($this->forms->topics($scope) as $t) {
            $n = $scores[$t->id]['n'] ?? 0;
            $topics[] = [
                'name' => $t->name, 'max' => $t->maxScore, 'n' => $n,
                'pct' => $n > 0 && $t->maxScore > 0 ? round($scores[$t->id]['score'] / ($n * $t->maxScore) * 100, 2) : null,
            ];
        }
        $icd = new IcdTally;
        foreach ($this->quality->icdHeads($scope, $start, $end, $roundId) as $h) {
            $icd->add($h);
        }
        $letters = [];
        foreach (self::SUMMARY_LETTERS as $letter => $label) {
            $c = $icd->letters[$letter];
            $letters[] = ['letter' => $letter, 'label' => $label, 'count' => $c, 'pct' => IcdTally::percent($c, $icd->codes)];
        }

        return [
            'round_id' => $roundId, 'round_name' => $roundId === null ? 'ทุกรอบ' : $names[$roundId],
            'hospital' => $this->hospital->get()->name,
            'record' => ['n' => $record['n'], 'mean' => $record['mean'] === null ? null : round($record['mean'], 2)],
            'topics' => $topics,
            'icd' => [
                'heads' => $icd->heads, 'codes' => $icd->codes, 'correct_pct' => $icd->allPercent(),
                'wrong_pct' => IcdTally::percent($icd->codes - $icd->correct, $icd->codes), 'letters' => $letters,
            ],
            'note' => $this->quality->note($scope, $roundId, $start, $end),
        ];
    }

    /** Saves the summary's problem / cause / solution: on the round (its own period), else on the period. */
    public function saveNote(HaitScope $scope, ?int $roundId, string $start, string $end, string $problem, string $cause, string $solution, ?int $userId): void
    {
        $round = $roundId === null ? null : $this->rounds->find($roundId);
        if ($round !== null && $round->scope === $scope) {
            [$start, $end] = [$round->periodStart, $round->periodEnd];
        } else {
            $roundId = null;
        }
        $clip = fn (string $s) => mb_substr(trim($s), 0, self::NOTE_MAX);
        $this->quality->saveNote($scope, $roundId, $start, $end, $clip($problem), $clip($cause), $clip($solution), $userId);
    }

    /**
     * One round against the hospital's targets: traffic lights, the change from the round before, a trend of up to six rounds,
     * the three main problems, open plans and the sampling progress. With no round asked for, the newest with audits.
     *
     * @return array<string, mixed>
     */
    public function execSummary(HaitScope $scope, ?int $askedRound): array
    {
        $list = array_slice($this->reports->roundsOverlapping('0000-01-01', '9999-12-31', $scope, null, true), 0, 40);
        $names = array_column($list, 'name', 'id');
        $ids = array_keys($names);
        $withData = $this->quality->roundsWithAudits($scope, $ids);
        $roundId = $askedRound !== null && isset($names[$askedRound]) ? $askedRound : ($withData[0] ?? null);
        $base = [
            'record_target' => $this->settings->passPercent(), 'icd_target' => $this->settings->icdTarget(),
            'rounds' => array_map(fn (array $r) => ['id' => $r['id'], 'name' => $r['name']], $list), 'round_id' => $roundId,
        ];
        if ($roundId === null || ! in_array($roundId, $withData, true)) {
            return $base + ['round' => null];
        }

        $records = $this->quality->recordByRound($scope, $ids);
        $icd = $this->reports->icdAccuracy($ids);
        $pdx = IcdTally::group($this->quality->icdHeads($scope, null, null, null), fn (array $h) => (int) ($h['round_id'] ?? 0));
        $metrics = function (int $id) use ($records, $icd, $pdx): array {
            $codes = $icd[$id]['codes'] ?? 0;
            $p = $pdx[$id] ?? new IcdTally;

            return [
                'record_n' => $records[$id]['n'] ?? 0, 'record' => $records[$id]['mean'] ?? null,
                'codes' => $codes, 'correct' => $icd[$id]['correct'] ?? 0, 'icd' => IcdTally::percent($icd[$id]['correct'] ?? 0, $codes),
                'pdx_n' => $p->pdx, 'pdx_correct' => $p->pdxCorrect, 'pdx' => $p->pdxPercent(),
            ];
        };
        $m = $metrics($roundId);
        $older = array_values(array_filter($withData, fn (int $id) => $id < $roundId));
        $prev = $older === [] ? null : $metrics($older[0]);
        $trendIds = array_reverse(array_slice(array_values(array_filter($withData, fn (int $id) => $id <= $roundId)), 0, 6));

        $round = $this->rounds->find($roundId);
        $this->rounds->syncAudited($round);
        $sample = $this->reports->sampleCounts([$roundId])[$roundId] ?? ['drawn' => 0, 'audited' => 0];
        $recordTarget = $this->settings->passPercent();
        $icdTarget = $this->settings->icdTarget();
        $light = fn (string $key, float $target) => [
            'value' => $m[$key], 'previous' => $prev[$key] ?? null, 'target' => $target, 'light' => self::light($m[$key], $target),
        ];

        return $base + [
            'round' => ['id' => $roundId, 'name' => $names[$roundId], 'period_start' => $round->periodStart, 'period_end' => $round->periodEnd],
            'previous' => $older === [] ? null : ['id' => $older[0], 'name' => $names[$older[0]]],
            'record' => $light('record', $recordTarget) + ['n' => $m['record_n']],
            'icd' => $light('icd', $icdTarget) + ['correct' => $m['correct'], 'codes' => $m['codes']],
            'pdx' => $light('pdx', $icdTarget) + ['correct' => $m['pdx_correct'], 'codes' => $m['pdx_n']],
            'trend' => array_map(fn (int $id) => ['name' => $names[$id], 'record' => $metrics($id)['record'], 'icd' => $metrics($id)['icd']], $trendIds),
            'problems' => $this->problems($scope, $roundId, $pdx[$roundId] ?? new IcdTally),
            'actions' => $this->quality->openActions($scope, $this->clock->now()->format('Y-m-d')),
            'sampling' => ['target_n' => $round->targetSize, 'drawn' => $sample['drawn'], 'audited' => $sample['audited']],
        ];
    }

    /** green at or above the target, amber up to 10 points below, else red; none without a value. */
    public static function light(?float $value, float $target): string
    {
        return match (true) {
            $value === null => 'none',
            $value + 1e-9 >= $target => 'green',
            $value + 1e-9 >= $target - 10 => 'amber',
            default => 'red',
        };
    }

    /**
     * The three main problems of a round: the most frequent letter first, then the two lowest topics, then the rest.
     *
     * @return list<array{kind: string, title: string, detail: string, problem: string}>
     */
    private function problems(HaitScope $scope, int $roundId, IcdTally $icd): array
    {
        $letters = array_filter($icd->letters, fn (int $c) => $c > 0);
        uksort($letters, fn (string $a, string $b) => $letters[$b] <=> $letters[$a] ?: strcmp($a, $b));
        $letterItems = [];
        foreach (array_slice($letters, 0, 3, true) as $l => $c) {
            $name = self::LETTER_NAMES[$l];
            $letterItems[] = ['kind' => 'ICD', 'title' => "ความผิดพลาดชนิด $l ($name)", 'detail' => "พบ $c รหัส", 'problem' => "พบความผิดพลาดการให้รหัสชนิด $l ($name) $c รหัส"];
        }

        $scores = $this->quality->topicScores($scope, null, null, $roundId);
        $topics = [];
        foreach ($this->forms->topics($scope) as $t) {
            $s = $scores[$t->id] ?? null;
            if ($s !== null && $t->maxScore > 0 && $s['n'] > 0) {
                $topics[] = ['id' => $t->id, 'name' => trim((string) preg_replace('/^\d+\.\s*/u', '', $t->name)), 'pct' => round($s['score'] / ($s['n'] * $t->maxScore) * 100, 2)];
            }
        }
        usort($topics, fn (array $a, array $b) => $a['pct'] <=> $b['pct'] ?: $a['id'] <=> $b['id']);
        $topicItems = array_map(function (array $t) {
            $pct = number_format($t['pct'], 1);

            return ['kind' => 'A1', 'title' => 'คะแนนต่ำ: '.$t['name'], 'detail' => "คะแนนเฉลี่ย $pct% ของคะแนนเต็ม", 'problem' => 'คะแนนหัวข้อ "'.$t['name']."\" ต่ำ เฉลี่ย $pct%"];
        }, $topics);

        $out = [];
        if ($letterItems !== []) {
            $out[] = array_shift($letterItems);
        }
        array_push($out, ...array_splice($topicItems, 0, 2));
        foreach (array_merge($letterItems, $topicItems) as $x) {
            if (count($out) < 3) {
                $out[] = $x;
            }
        }

        return array_slice($out, 0, 3);
    }

    /** @param array<int, string> $names */
    private function unitLabel(string $key, array $names): string
    {
        return $key === '0' ? 'ไม่ระบุ' : ($names[(int) $key] ?? '#'.$key);
    }

    /** Every "YYYY-MM" from the start to the end month, at most 60. @return list<string> */
    private static function months(string $start, string $end): array
    {
        $out = [];
        $t = new \DateTimeImmutable(substr($start, 0, 7).'-01');
        $last = new \DateTimeImmutable(substr($end, 0, 7).'-01');
        while ($t <= $last && count($out) < 60) {
            $out[] = $t->format('Y-m');
            $t = $t->modify('+1 month');
        }

        return $out;
    }
}
