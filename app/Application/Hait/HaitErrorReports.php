<?php

namespace App\Application\Hait;

use App\Domain\Hait\HaitOpdRepository;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\HaitSettings;
use App\Domain\Hait\Report\HaitQualityRepository;
use App\Domain\Hait\Report\HaitReportRepository;
use App\Domain\Hait\Report\IcdTally;

/**
 * The HAIT error and trend reports: Pareto of the A-H letters (report/hait_icd_pareto.php), the code pairs most often
 * corrected (hait_icd_pairs.php), the A1/A3 topic scores by unit (hait_a1_items.php) and the trend by month or quarter
 * with the round comparison (hait_trend.php). The coder and doctor breakdowns name people: admins only, from 5 records.
 */
final class HaitErrorReports
{
    /** The fewest records before a person is shown. */
    public const MIN_CASES = 5;

    public const PAIR_TOP = 20;

    private const MONTHS = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

    public function __construct(
        private HaitQualityRepository $quality,
        private HaitReportRepository $reports,
        private HaitOpdRepository $forms,
        private HaitSettings $settings,
    ) {}

    /** Whether a breakdown names people (coder, doctor). */
    public static function personal(string $by): bool
    {
        return in_array($by, ['coder', 'doctor'], true);
    }

    /**
     * The A-H letters by count with their cumulative %, and a breakdown by month, clinic, ward or coder.
     *
     * @param  'period'|'dept'|'ward'|'coder'  $by
     * @return array<string, mixed>
     */
    public function pareto(HaitScope $scope, string $start, string $end, ?int $roundId, string $by): array
    {
        if ($by === 'ward' && $scope !== HaitScope::Ipd) {
            $by = 'period';
        }
        $heads = $this->quality->icdHeads($scope, $start, $end, $roundId);
        $total = new IcdTally;
        foreach ($heads as $h) {
            $total->add($h);
        }
        $errors = array_sum($total->letters);
        $items = [];
        foreach (HaitQualityReports::LETTER_NAMES as $letter => $label) {
            $items[] = ['letter' => $letter, 'label' => $label, 'count' => $total->letters[$letter]];
        }
        usort($items, fn (array $a, array $b) => $b['count'] <=> $a['count'] ?: strcmp($a['letter'], $b['letter']));
        $cum = 0;
        foreach ($items as &$it) {
            $cum += $it['count'];
            $it['pct_codes'] = $total->codes > 0 ? round($it['count'] / $total->codes * 100, 2) : 0.0;
            $it['pct_errors'] = $errors > 0 ? round($it['count'] / $errors * 100, 1) : 0.0;
            $it['cumulative'] = $errors > 0 ? round($cum / $errors * 100, 1) : 0.0;
        }
        unset($it);

        $names = $by === 'period' ? [] : $this->quality->unitNames($by);
        $hidden = 0;
        $rows = [];
        foreach (IcdTally::group($heads, fn (array $h) => $by === 'period' ? $h['ym'] : (string) ($h[$by.'_id'] ?? 0)) as $key => $t) {
            $key = (string) $key;
            if ($by === 'coder' && $t->heads < self::MIN_CASES) {
                $hidden++;

                continue;
            }
            $rows[] = [
                'key' => $key, 'label' => $by === 'period' ? self::monthLabel($key) : $this->unitLabel($key, $names),
                'heads' => $t->heads, 'codes' => $t->codes, 'letters' => array_values($t->letters), 'errors' => array_sum($t->letters),
                'rate' => $t->codes > 0 ? round(($t->codes - $t->correct) / $t->codes * 100, 1) : null,
            ];
        }
        $by === 'period'
            ? usort($rows, fn (array $a, array $b) => strcmp($a['key'], $b['key']))
            : usort($rows, fn (array $a, array $b) => ($a['key'] === '0') <=> ($b['key'] === '0') ?: $b['codes'] <=> $a['codes']);

        return [
            'by' => $by, 'heads' => $total->heads, 'codes' => $total->codes, 'correct' => $total->correct, 'errors' => $errors,
            'items' => $items, 'rows' => $rows, 'hidden' => $hidden, 'min_cases' => self::MIN_CASES,
        ];
    }

    /**
     * The chart's code against the auditor's, the 20 most frequent pairs (codes compared without dots, dashes or spaces).
     *
     * @param  'all'|'dx'|'proc'  $kind
     * @return array<string, mixed>
     */
    public function pairs(HaitScope $scope, string $start, string $end, ?int $roundId, string $kind): array
    {
        $norm = fn (string $c) => strtoupper(str_replace(['.', '-', ' '], '', trim($c)));
        $pairs = [];
        $corrected = 0;
        foreach ($this->quality->correctedCodes($scope, $start, $end, $roundId) as $c) {
            [$doc, $audit] = [$norm($c['doc_code']), $norm($c['audit_code'])];
            if ($doc === '' || $audit === '' || $doc === $audit || ($kind === 'dx' && $c['procedure']) || ($kind === 'proc' && ! $c['procedure'])) {
                continue;
            }
            $corrected++;
            $p = &$pairs["$doc|$audit"];
            $p ??= ['doc' => $doc, 'audit' => $audit, 'count' => 0, 'sessions' => [], 'letters' => []];
            $p['count']++;
            $p['sessions'][$c['session_id']] = true;
            $p['letters'][$c['letter']] = true;
            unset($p);
        }
        $pairs = array_map(function (array $p) {
            $letters = array_keys($p['letters']);
            sort($letters);

            return ['doc' => $p['doc'], 'audit' => $p['audit'], 'count' => $p['count'], 'cases' => count($p['sessions']), 'letters' => implode('', $letters)];
        }, array_values($pairs));
        usort($pairs, fn (array $a, array $b) => $b['count'] <=> $a['count'] ?: $b['cases'] <=> $a['cases'] ?: strcmp($a['doc'], $b['doc']) ?: strcmp($a['audit'], $b['audit']));
        $pairs = array_slice($pairs, 0, self::PAIR_TOP);
        $titles = $this->quality->codeTitles(array_values(array_unique(array_merge(array_column($pairs, 'doc'), array_column($pairs, 'audit')))));
        foreach ($pairs as &$p) {
            $p['doc_title'] = $titles[$p['doc']] ?? null;
            $p['audit_title'] = $titles[$p['audit']] ?? null;
        }
        unset($p);

        $total = new IcdTally;
        foreach ($this->quality->icdHeads($scope, $start, $end, $roundId) as $h) {
            $total->add($h);
        }

        return ['heads' => $total->heads, 'codes' => $total->codes, 'corrected' => $corrected, 'pairs' => $pairs];
    }

    /**
     * The % of each A1/A3 topic by clinic, ward or doctor, overall, and the topics from the lowest.
     *
     * @param  'dept'|'ward'|'doctor'  $by
     * @return array<string, mixed>
     */
    public function items(HaitScope $scope, string $start, string $end, ?int $roundId, string $by): array
    {
        if ($by === 'ward' && $scope !== HaitScope::Ipd) {
            $by = 'dept';
        }
        $topics = [];
        foreach ($this->forms->topics($scope) as $t) {
            $topics[$t->id] = $t;
        }
        $names = $this->quality->unitNames($by);
        $heads = $this->quality->recordByUnit($scope, $start, $end, $roundId, $by.'_id');
        $matrix = [];
        $totals = [];
        foreach ($this->quality->topicScoresByUnit($scope, $start, $end, $roundId, $by.'_id') as $c) {
            if (! isset($topics[$c['topic_id']])) {
                continue;
            }
            $matrix[$c['group']][$c['topic_id']] = [$c['n'], $c['score']];
            $totals[$c['topic_id']] = [($totals[$c['topic_id']][0] ?? 0) + $c['n'], ($totals[$c['topic_id']][1] ?? 0.0) + $c['score']];
        }
        $pct = fn (int $n, float $score, int $id) => $n > 0 && $topics[$id]->maxScore > 0 ? round($score / ($n * $topics[$id]->maxScore) * 100, 1) : null;

        $groups = [];
        $hidden = 0;
        foreach ($matrix as $key => $row) {
            $key = (string) $key;
            $n = $heads[$key]['n'] ?? 0;
            if ($by === 'doctor' && $n < self::MIN_CASES) {
                $hidden++;

                continue;
            }
            [$got, $full, $cells] = [0.0, 0.0, []];
            foreach ($topics as $id => $t) {
                [$tn, $ts] = $row[$id] ?? [0, 0.0];
                $cells[] = ['n' => $tn, 'pct' => $pct($tn, $ts, $id)];
                $got += $ts;
                $full += $tn * $t->maxScore;
            }
            $groups[] = ['key' => $key, 'label' => $this->unitLabel($key, $names), 'heads' => $n, 'cells' => $cells, 'overall' => $full > 0 ? round($got / $full * 100, 1) : null];
        }
        usort($groups, fn (array $a, array $b) => ($a['key'] === '0') <=> ($b['key'] === '0') ?: $b['heads'] <=> $a['heads']);

        $rows = [];
        [$got, $full] = [0.0, 0.0];
        foreach ($topics as $id => $t) {
            [$n, $s] = $totals[$id] ?? [0, 0.0];
            $rows[] = ['id' => $id, 'name' => $t->name, 'max' => $t->maxScore, 'n' => $n, 'pct' => $pct($n, $s, $id)];
            $got += $s;
            $full += $n * $t->maxScore;
        }
        $worst = array_values(array_filter($rows, fn (array $r) => $r['pct'] !== null));
        usort($worst, fn (array $a, array $b) => $a['pct'] <=> $b['pct'] ?: $b['n'] <=> $a['n']);

        return [
            'target' => $this->settings->passPercent(), 'by' => $by, 'min_cases' => self::MIN_CASES, 'hidden' => $hidden,
            'heads' => array_sum(array_column($heads, 'n')), 'overall' => $full > 0 ? round($got / $full * 100, 1) : null,
            'topics' => $rows, 'groups' => $groups, 'worst' => $worst,
        ];
    }

    /**
     * Mean record % and ICD accuracy by month or fiscal quarter, and every round of the type side by side.
     *
     * @param  'month'|'quarter'  $grain
     * @return array<string, mixed>
     */
    public function trend(HaitScope $scope, string $start, string $end, ?int $roundId, string $grain): array
    {
        $grain = $grain === 'quarter' ? 'quarter' : 'month';
        $records = $this->quality->recordPercents($scope, $start, $end, $roundId);
        $heads = $this->quality->icdHeads($scope, $start, $end, $roundId);
        $recordByMonth = [];
        foreach ($records as $r) {
            $recordByMonth[$r['ym']][] = $r['pct'];
        }
        $icdByMonth = IcdTally::group($heads, fn (array $h) => $h['ym']);

        $periods = [];
        foreach (self::months($start, $end) as $ym) {
            $key = $grain === 'quarter' ? self::quarterKey($ym) : $ym;
            $periods[$key] ??= ['key' => $key, 'label' => $grain === 'quarter' ? self::quarterLabel($key) : self::monthLabel($key), 'pcts' => [], 'icd' => new IcdTally];
            array_push($periods[$key]['pcts'], ...($recordByMonth[$ym] ?? []));
            if (isset($icdByMonth[$ym])) {
                $periods[$key]['icd']->merge($icdByMonth[$ym]);
            }
        }
        $trend = array_values(array_map(fn (array $p) => [
            'key' => $p['key'], 'label' => $p['label'], 'record_n' => count($p['pcts']), 'record' => self::mean($p['pcts']),
            'heads' => $p['icd']->heads, 'codes' => $p['icd']->codes,
            'pdx' => $p['icd']->pdxPercent(), 'all' => $p['icd']->allPercent(), 'case' => $p['icd']->casePercent(),
        ], $periods));

        // every round of the type, whatever the period and round filter
        $byRound = [];
        foreach ($this->quality->recordPercents($scope, null, null, null) as $r) {
            $byRound[(string) ($r['round_id'] ?? 0)][] = $r['pct'];
        }
        $icdRound = IcdTally::group($this->quality->icdHeads($scope, null, null, null), fn (array $h) => (string) ($h['round_id'] ?? 0));
        $info = [];
        foreach ($this->reports->roundsOverlapping('0000-01-01', '9999-12-31', $scope, null, false) as $r) {
            $info[(string) $r['id']] = $r;
        }
        $keys = array_unique(array_merge(array_map('strval', array_keys($byRound)), array_map('strval', array_keys($icdRound))));
        sort($keys, SORT_NUMERIC);
        $rounds = array_map(function (string $k) use ($byRound, $icdRound, $info) {
            $t = $icdRound[$k] ?? new IcdTally;

            return [
                'key' => $k, 'label' => $k === '0' ? 'ไม่ระบุรอบ' : ($info[$k]['name'] ?? '#'.$k),
                'period_start' => $info[$k]['period_start'] ?? null, 'period_end' => $info[$k]['period_end'] ?? null, 'status' => $info[$k]['status'] ?? null,
                'record_n' => count($byRound[$k] ?? []), 'record' => self::mean($byRound[$k] ?? []),
                'heads' => $t->heads, 'codes' => $t->codes, 'all' => $t->allPercent(), 'pdx' => $t->pdxPercent(), 'case' => $t->casePercent(),
            ];
        }, $keys);

        $all = new IcdTally;
        foreach ($heads as $h) {
            $all->add($h);
        }
        $pcts = array_column($records, 'pct');

        return [
            'record_target' => $this->settings->passPercent(), 'icd_target' => $this->settings->icdTarget(), 'grain' => $grain,
            'total' => ['record_n' => count($pcts), 'record' => self::mean($pcts), 'heads' => $all->heads, 'codes' => $all->codes, 'all' => $all->allPercent()],
            'trend' => $trend, 'rounds' => $rounds,
        ];
    }

    /** "2025-11" → "พ.ย. 68". */
    public static function monthLabel(string $ym): string
    {
        if (! preg_match('/^(\d{4})-(\d{2})$/', $ym, $m)) {
            return $ym;
        }

        return self::MONTHS[(int) $m[2] - 1].' '.substr((string) ((int) $m[1] + 543), 2);
    }

    /** "2025-11" → "2569/1" (Thai fiscal year / quarter). */
    public static function quarterKey(string $ym): string
    {
        [$y, $m] = array_map('intval', explode('-', $ym));
        $fy = ($m >= 10 ? $y + 1 : $y) + 543;
        $q = $m >= 10 ? 1 : ($m >= 7 ? 4 : ($m >= 4 ? 3 : 2));

        return "$fy/$q";
    }

    private static function quarterLabel(string $key): string
    {
        [$fy, $q] = explode('/', $key);

        return "ไตรมาส $q/$fy";
    }

    /** @param list<float> $values */
    private static function mean(array $values): ?float
    {
        return $values === [] ? null : round(array_sum($values) / count($values), 2);
    }

    /** @param array<int, string> $names */
    private function unitLabel(string $key, array $names): string
    {
        return $key === '0' ? 'ไม่ระบุ' : ($names[(int) $key] ?? '#'.$key);
    }

    /** @return list<string> */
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
