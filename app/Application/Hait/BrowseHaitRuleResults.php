<?php

namespace App\Application\Hait;

use App\Application\Shared\NotFoundException;
use App\Domain\Hait\Rules\HaitRuleRepository;
use App\Domain\Hait\Rules\HaitRuleResult;
use App\Domain\Hait\Rules\HaitRuleRun;

/**
 * The results of the rule runs (legacy hait_rule_run.php summary, report/hait_rule_results.php "แบบ B1" and hait_rule_cases.php).
 * The counts hold no HN and are open to everyone; the offending cases are for admins.
 */
final class BrowseHaitRuleResults
{
    /** Runs offered on the report. */
    private const RUNS = 200;

    /** Runs shown in a trend. */
    private const TREND = 10;

    /** Cases listed for a rule (what a run keeps). */
    private const CASES = 500;

    public function __construct(private HaitRuleRepository $rules) {}

    /** @return list<HaitRuleRun> */
    public function runs(int $limit = self::RUNS): array
    {
        return $this->rules->runs($limit);
    }

    /**
     * The B1 report of a run (the newest when none is asked for): results, clinics by size, and the trend of the last
     * runs of the same scope up to this one. Null when nothing has run yet.
     *
     * @return array{run: HaitRuleRun, runs: list<HaitRuleRun>, results: list<HaitRuleResult>, headline: array{rules: int, found: int, rules_hit: int}, depts: array<string, array{total: int, found: array<int, int>}>, trend_runs: list<HaitRuleRun>, trend: array<int, array<int, array{found: int, total: int, mode: string}>>}|null
     */
    public function report(?int $runId): ?array
    {
        $runs = $this->rules->runs(self::RUNS);
        $run = null;
        foreach ($runs as $r) {
            if ($r->id === $runId) {
                $run = $r;
            }
        }
        $run ??= $runId !== null ? $this->rules->findRun($runId) : null;
        $run ??= $runs[0] ?? null;
        if ($run === null) {
            return null;
        }
        $results = $this->rules->results($run->id);
        $depts = $this->rules->deptResults($run->id);
        uasort($depts, fn (array $a, array $b) => $b['total'] <=> $a['total']);
        $trendRuns = array_values(array_filter(array_reverse($runs), fn (HaitRuleRun $r) => $r->scope === $run->scope && $r->id <= $run->id));
        $trendRuns = array_slice($trendRuns, -self::TREND);

        return [
            'run' => $run,
            'runs' => $runs,
            'results' => $results,
            'headline' => self::headline($results),
            'depts' => $depts,
            'trend_runs' => $trendRuns,
            'trend' => $trendRuns === [] ? [] : $this->rules->resultsOfRuns(array_map(fn (HaitRuleRun $r) => $r->id, $trendRuns)),
        ];
    }

    /**
     * A rule's offending cases in a run (at most the 500 the run kept).
     *
     * @return array{run: HaitRuleRun, result: HaitRuleResult, cases: list<array<string, mixed>>}
     */
    public function cases(int $runId, int $ruleId): array
    {
        $run = $this->rules->findRun($runId);
        $result = null;
        foreach ($run !== null ? $this->rules->results($runId) : [] as $r) {
            if ($r->ruleId === $ruleId) {
                $result = $r;
            }
        }
        if ($run === null || $result === null) {
            throw new NotFoundException('ไม่พบผลของกฎนี้ในการประมวลผลที่เลือก');
        }

        return ['run' => $run, 'result' => $result, 'cases' => $this->rules->violations($runId, $ruleId, self::CASES)];
    }

    /**
     * Totals over the rules that were active (watch rules are left out).
     *
     * @param  list<HaitRuleResult>  $results
     * @return array{rules: int, found: int, rules_hit: int}
     */
    public static function headline(array $results): array
    {
        $out = ['rules' => 0, 'found' => 0, 'rules_hit' => 0];
        foreach ($results as $r) {
            if ($r->mode !== 'active') {
                continue;
            }
            $out['rules']++;
            $out['found'] += $r->found;
            $out['rules_hit'] += $r->found > 0 ? 1 : 0;
        }

        return $out;
    }
}
