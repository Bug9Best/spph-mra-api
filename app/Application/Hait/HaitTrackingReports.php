<?php

namespace App\Application\Hait;

use App\Domain\Hait\HaitScope;
use App\Domain\Hait\Report\Agreement;
use App\Domain\Hait\Report\HaitReportRepository;
use App\Domain\Hait\Sampling\HaitQuotaProgress;
use App\Domain\Hait\Sampling\HaitRoundRepository;
use App\Domain\Hait\Sampling\HaitSamplingRound;
use App\Domain\Report\FiscalYear;
use App\Domain\Shared\Clock;

/**
 * The HAIT follow-up reports (the legacy report/hait_round_progress.php, hait_round_compare.php, hait_actions_status.php
 * and hait_agreement.php). All but the agreement hold counts only.
 */
final class HaitTrackingReports
{
    public const LETTERS = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];

    /** The agreement table's order of letters. */
    private const ORDER = ['Y', 'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];

    public function __construct(
        private HaitReportRepository $reports,
        private HaitRoundRepository $rounds,
        private Clock $clock,
    ) {}

    /** The fiscal year HAIT reports open on: the current one if it holds audits, else the one of the latest audit. */
    public function defaultFiscalYear(): int
    {
        $current = FiscalYear::of($this->clock->now()->format('Y-m-d'));
        $latest = $this->reports->latestAuditDate();
        if ($latest === null || $latest < '1990-01-01') {
            return $current;
        }
        $range = FiscalYear::range($current);

        return $this->reports->auditCount($range['start'], $range['end']) > 0 ? $current : FiscalYear::of($latest);
    }

    /**
     * The rounds overlapping the range, the chosen one (else the newest) and its progress by stratum.
     *
     * @return array{rounds: list<array<string, mixed>>, round: HaitSamplingRound|null, progress: list<HaitQuotaProgress>}
     */
    public function roundProgress(string $start, string $end, ?int $roundId): array
    {
        $list = $this->reports->roundsOverlapping($start, $end, null, $roundId, true);
        $ids = array_column($list, 'id');
        $chosen = $roundId !== null && in_array($roundId, $ids, true) ? $roundId : ($ids[0] ?? null);
        $round = $chosen === null ? null : $this->rounds->find($chosen);
        if ($round === null) {
            return ['rounds' => $list, 'round' => null, 'progress' => []];
        }
        $this->rounds->syncAudited($round);
        $round = $this->rounds->find($chosen) ?? $round;

        return ['rounds' => $list, 'round' => $round, 'progress' => $this->rounds->progress($round)];
    }

    /**
     * Each round overlapping the range: samples, mean record %, ICD accuracy and the A-H letters given.
     *
     * @return list<array<string, mixed>>
     */
    public function roundCompare(string $start, string $end, ?HaitScope $scope): array
    {
        $list = $this->reports->roundsOverlapping($start, $end, $scope, null, false);
        $ids = array_column($list, 'id');
        if ($ids === []) {
            return [];
        }
        foreach ($ids as $id) {
            $round = $this->rounds->find($id);
            if ($round !== null) {
                $this->rounds->syncAudited($round);
            }
        }
        $samples = $this->reports->sampleCounts($ids);
        $record = $this->reports->recordQuality($ids);
        $icd = $this->reports->icdAccuracy($ids);
        $letters = $this->reports->letters($ids);

        return array_map(function (array $r) use ($samples, $record, $icd, $letters) {
            $id = $r['id'];
            $i = $icd[$id] ?? null;
            $codes = $i['codes'] ?? 0;

            return [
                ...$r,
                'drawn' => $samples[$id]['drawn'] ?? 0,
                'audited' => $samples[$id]['audited'] ?? 0,
                'record_n' => $record[$id]['n'] ?? 0,
                'record_pct' => $record[$id]['mean'] ?? null,
                'icd_n' => $i['n'] ?? 0,
                'icd_pct' => $i['mean'] ?? null,
                'codes' => $codes,
                'correct' => $i['correct'] ?? 0,
                'correct_pct' => $codes > 0 ? round(($i['correct'] ?? 0) / $codes * 100, 2) : null,
                'letters' => array_map(fn (string $l) => $letters[$id][$l] ?? 0, self::LETTERS),
            ];
        }, $list);
    }

    /**
     * Plans by status, scope and source, the late ones, the mean days to close and, for verified plans with a
     * re-audit round, the round's figures before and after.
     *
     * @return array<string, mixed>
     */
    public function actionStatus(string $start, string $end, ?HaitScope $scope): array
    {
        $today = $this->clock->now()->format('Y-m-d');
        $names = $this->reports->roundNames();
        $statuses = ['open' => 0, 'doing' => 0, 'done' => 0, 'verified' => 0];
        $byScope = ['OPD' => $statuses, 'IPD' => $statuses];
        $bySource = ['A1' => $statuses, 'ICD' => $statuses, 'RULE' => $statuses, 'OTHER' => $statuses];
        $byStatus = $statuses;
        [$overdue, $closeDays, $beforeAfter] = [[], [], []];
        $actions = $this->reports->actions($start, $end, $scope);
        foreach ($actions as $a) {
            $byStatus[$a['status']]++;
            $byScope[$a['scope']][$a['status']]++;
            $bySource[$a['source']][$a['status']]++;
            if ($a['due_date'] !== null && $a['due_date'] < $today && in_array($a['status'], ['open', 'doing'], true)) {
                $overdue[] = [...$this->plan($a), 'days_late' => $this->days($a['due_date'], $today)];
            }
            if ($a['closed_at'] !== null) {
                $closeDays[] = $this->days(substr($a['created_at'], 0, 10), substr($a['closed_at'], 0, 10));
            }
            if ($a['status'] === 'verified' && $a['round_id'] && $a['reaudit_round_id']) {
                $s = HaitScope::from($a['scope']);
                $beforeAfter[] = [
                    'id' => $a['id'], 'scope' => $a['scope'], 'source' => $a['source'],
                    'round' => $names[$a['round_id']] ?? '#'.$a['round_id'],
                    'reaudit_round' => $names[$a['reaudit_round_id']] ?? '#'.$a['reaudit_round_id'],
                    'before' => $this->reports->roundMetrics($s, $a['round_id']),
                    'after' => $this->reports->roundMetrics($s, $a['reaudit_round_id']),
                ];
            }
        }

        return [
            'total' => count($actions),
            'by_status' => $byStatus,
            'by_scope' => $byScope,
            'by_source' => $bySource,
            'overdue' => $overdue,
            'closed_count' => count($closeDays),
            'avg_close_days' => $closeDays === [] ? null : round(array_sum($closeDays) / count($closeDays), 1),
            'before_after' => $beforeAfter,
        ];
    }

    /**
     * How the first auditor and the reviewer agree on each finished code (a chosen round ignores the dates).
     *
     * @return array<string, mixed>
     */
    public function agreement(HaitScope $scope, string $start, string $end, ?int $roundId): array
    {
        $rows = $this->reports->reviewedCodes($scope, $start, $end, $roundId);
        $pairs = array_map(fn (array $r) => [$r['a'], $r['b']], $rows);
        $confusion = Agreement::confusion($pairs);
        $labels = array_values(array_filter(self::ORDER, fn (string $l) => in_array($l, $confusion['labels'], true)));
        $perLetter = Agreement::perLetter($pairs);
        $kappaBinary = Agreement::kappa(Agreement::binary($pairs));
        $kappa = Agreement::kappa($pairs);
        $round = fn (?float $v, int $d) => $v === null ? null : round($v, $d);

        return [
            'n' => count($pairs),
            'cases' => count(array_unique(array_column($rows, 'case_id'))),
            'pct_exact' => $round(Agreement::percent($pairs), 2),
            'pct_binary' => $round(Agreement::percent(Agreement::binary($pairs)), 2),
            'kappa_binary' => $round($kappaBinary, 4),
            'kappa_binary_text' => Agreement::reading($kappaBinary),
            'kappa' => $round($kappa, 4),
            'kappa_text' => Agreement::reading($kappa),
            'labels' => $labels,
            'matrix' => array_map(fn (string $a) => array_map(fn (string $b) => $confusion['matrix'][$a][$b], $labels), $labels),
            'per_letter' => array_map(fn (string $l) => ['letter' => $l, ...$perLetter[$l], 'pct_of_first' => $round($perLetter[$l]['pct_of_first'], 2)], $labels),
            'disagreements' => array_values(array_filter($rows, fn (array $r) => $r['a'] !== $r['b'])),
        ];
    }

    /** @param array<string, mixed> $a @return array<string, mixed> */
    private function plan(array $a): array
    {
        return [
            'id' => $a['id'], 'scope' => $a['scope'], 'source' => $a['source'], 'status' => $a['status'],
            'problem' => $a['problem'], 'owner_name' => $a['owner_name'], 'due_date' => $a['due_date'],
        ];
    }

    private function days(string $from, string $to): int
    {
        return (int) (new \DateTimeImmutable($from))->diff(new \DateTimeImmutable($to))->format('%r%a');
    }
}
