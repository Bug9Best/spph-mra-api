<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Hait\Rules\HaitDxBatch;
use App\Domain\Hait\Rules\HaitRule;
use App\Domain\Hait\Rules\HaitRuleRepository;
use App\Domain\Hait\Rules\HaitRuleResult;
use App\Domain\Hait\Rules\HaitRuleRun;
use App\Domain\Hait\Rules\RuleTally;
use App\Domain\Hait\Rules\RuleVisit;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EloquentHaitRuleRepository implements HaitRuleRepository
{
    /** Rows per insert: 8 columns × 100 stays under SQLite's bound-parameter limit. */
    private const CHUNK = 100;

    public function rules(): array
    {
        return DB::table('hait_rules')->orderBy('display_order')->orderBy('id')->get()->map(fn (object $r) => $this->toRule($r))->all();
    }

    public function findRule(int $id): ?HaitRule
    {
        $r = DB::table('hait_rules')->where('id', $id)->first();

        return $r ? $this->toRule($r) : null;
    }

    public function saveRule(int $id, string $mode, string $severity, string $paramsJson): void
    {
        DB::table('hait_rules')->where('id', $id)->update(['mode' => $mode, 'severity' => $severity, 'params_json' => $paramsJson]);
    }

    public function batches(): array
    {
        return DB::table('hait_dx_batches as b')
            ->select('b.*')
            ->selectSub(fn (Builder $q) => $q->from('hait_rule_runs as r')->whereColumn('r.batch_id', 'b.id')->selectRaw('COUNT(*)'), 'n_runs')
            ->orderByDesc('b.id')->get()->map(fn (object $b) => $this->toBatch($b))->all();
    }

    public function findBatch(int $id): ?HaitDxBatch
    {
        $b = DB::table('hait_dx_batches')->where('id', $id)->first();

        return $b ? $this->toBatch($b) : null;
    }

    public function createBatch(string $name, string $scope, ?string $note, int $userId, string $createdAt): int
    {
        return (int) DB::table('hait_dx_batches')->insertGetId([
            'name' => $name, 'scope' => $scope, 'note' => $note, 'created_by' => $userId, 'created_at' => $createdAt,
        ]);
    }

    public function addVisits(int $batchId, array $visits): array
    {
        if ($visits === []) {
            return [];
        }
        $before = (int) DB::table('hait_dx_visit')->where('batch_id', $batchId)->max('id');
        $rows = array_map(fn (array $v) => [
            'batch_id' => $batchId, 'hn' => $v['hn'], 'vn' => $v['vn'], 'an' => $v['an'], 'visit_date' => $v['date'],
            'sex' => $v['sex'], 'age_y' => $v['age'], 'dept' => $v['dept'],
        ], $visits);
        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table('hait_dx_visit')->insert($chunk);
        }
        // Only this import writes to its own batch, so the new rows are the batch's rows after the previous highest id.
        $ids = DB::table('hait_dx_visit')->where('batch_id', $batchId)->where('id', '>', $before)->orderBy('id')->pluck('id')
            ->map(fn ($id) => (int) $id)->all();
        if (count($ids) !== count($visits)) {
            throw new \RuntimeException('Visit ids do not match the rows inserted.');
        }

        return $ids;
    }

    public function addCodes(int $batchId, array $codes): void
    {
        $rows = array_map(fn (array $c) => ['batch_id' => $batchId, ...$c], $codes);
        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table('hait_dx_code')->insert($chunk);
        }
    }

    public function finishBatch(int $id, int $visits, int $codes, ?string $periodStart, ?string $periodEnd): void
    {
        DB::table('hait_dx_batches')->where('id', $id)->update([
            'visit_count' => $visits, 'code_count' => $codes, 'period_start' => $periodStart, 'period_end' => $periodEnd,
        ]);
    }

    public function deleteBatch(int $id): bool
    {
        $runs = DB::table('hait_rule_runs')->where('batch_id', $id)->pluck('id');
        foreach (['hait_rule_violations', 'hait_rule_dept_results', 'hait_rule_results'] as $table) {
            DB::table($table)->whereIn('run_id', $runs)->delete();
        }
        DB::table('hait_rule_runs')->where('batch_id', $id)->delete();
        DB::table('hait_dx_code')->where('batch_id', $id)->delete();
        DB::table('hait_dx_visit')->where('batch_id', $id)->delete();

        return DB::table('hait_dx_batches')->where('id', $id)->delete() > 0;
    }

    public function visits(int $batchId, int $afterId, int $limit): array
    {
        $rows = DB::table('hait_dx_visit')->where('batch_id', $batchId)->where('id', '>', $afterId)->orderBy('id')->limit($limit)
            ->get(['id', 'sex', 'dept']);
        if ($rows->isEmpty()) {
            return [];
        }
        $codes = DB::table('hait_dx_code')->where('batch_id', $batchId)
            ->whereBetween('visit_id', [(int) $rows->first()->id, (int) $rows->last()->id])
            ->orderBy('visit_id')->orderBy('id')->get(['visit_id', 'kind', 'code', 'dx_type', 'seq'])->groupBy('visit_id');

        return $rows->map(function (object $v) use ($codes) {
            $dx = [];
            $proc = [];
            foreach ($codes->get($v->id, []) as $c) {
                if ($c->kind === 'proc') {
                    $proc[] = (string) $c->code;
                } else {
                    $dx[] = ['code' => (string) $c->code, 'type' => $c->dx_type, 'seq' => $c->seq === null ? null : (int) $c->seq];
                }
            }

            return new RuleVisit((int) $v->id, $v->sex === null ? null : (int) $v->sex, $v->dept, $dx, $proc);
        })->all();
    }

    public function saveRun(int $batchId, int $userId, ?string $note, string $runAt, RuleTally $tally): int
    {
        $runId = (int) DB::table('hait_rule_runs')->insertGetId([
            'batch_id' => $batchId, 'run_by' => $userId, 'run_at' => $runAt, 'cases_total' => $tally->total, 'note' => $note,
        ]);
        $results = [];
        $depts = [];
        $violations = [];
        foreach ($tally->rules as $r) {
            $id = $r->rule->id;
            $results[] = ['run_id' => $runId, 'rule_id' => $id, 'cases_found' => $tally->found[$id], 'cases_total' => $tally->total, 'mode_at_run' => $r->rule->mode];
            foreach ($tally->violations[$id] as $v) {
                $violations[] = ['run_id' => $runId, 'rule_id' => $id, 'visit_id' => $v['visit_id'], 'detail' => $v['detail']];
            }
        }
        foreach ($tally->depts as $dept => $d) {
            foreach ($tally->rules as $r) {
                $depts[] = ['run_id' => $runId, 'rule_id' => $r->rule->id, 'dept' => (string) $dept, 'cases_found' => $d['found'][$r->rule->id] ?? 0, 'cases_total' => $d['total']];
            }
        }
        foreach (['hait_rule_results' => $results, 'hait_rule_dept_results' => $depts, 'hait_rule_violations' => $violations] as $table => $rows) {
            foreach (array_chunk($rows, self::CHUNK) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }

        return $runId;
    }

    public function runs(int $limit): array
    {
        return $this->runQuery()->orderByDesc('r.id')->limit($limit)->get()->map(fn (object $r) => $this->toRun($r))->all();
    }

    public function findRun(int $id): ?HaitRuleRun
    {
        $r = $this->runQuery()->where('r.id', $id)->first();

        return $r ? $this->toRun($r) : null;
    }

    public function results(int $runId): array
    {
        return DB::table('hait_rule_results as x')->join('hait_rules as r', 'r.id', '=', 'x.rule_id')
            ->where('x.run_id', $runId)->orderBy('r.display_order')->orderBy('r.id')
            ->get(['r.id', 'r.code', 'r.title', 'r.severity', 'r.description', 'r.source_ref', 'x.cases_found', 'x.cases_total', 'x.mode_at_run'])
            ->map(fn (object $x) => new HaitRuleResult((int) $x->id, (string) $x->code, (string) $x->title, (string) $x->severity,
                (string) $x->mode_at_run, (int) $x->cases_found, (int) $x->cases_total, $x->description, $x->source_ref))
            ->all();
    }

    public function deptResults(int $runId): array
    {
        $out = [];
        foreach (DB::table('hait_rule_dept_results')->where('run_id', $runId)->get() as $d) {
            $out[(string) $d->dept]['total'] = (int) $d->cases_total;
            $out[(string) $d->dept]['found'][(int) $d->rule_id] = (int) $d->cases_found;
        }

        return $out;
    }

    public function resultsOfRuns(array $runIds): array
    {
        $out = [];
        foreach (DB::table('hait_rule_results')->whereIn('run_id', $runIds)->get() as $x) {
            $out[(int) $x->rule_id][(int) $x->run_id] = ['found' => (int) $x->cases_found, 'total' => (int) $x->cases_total, 'mode' => (string) $x->mode_at_run];
        }

        return $out;
    }

    public function violations(int $runId, int $ruleId, int $limit): array
    {
        return DB::table('hait_rule_violations as x')->join('hait_dx_visit as v', 'v.id', '=', 'x.visit_id')
            ->where('x.run_id', $runId)->where('x.rule_id', $ruleId)->orderBy('x.id')->limit($limit)
            ->get(['v.hn', 'v.vn', 'v.an', 'v.visit_date', 'v.sex', 'v.age_y', 'v.dept', 'x.detail'])
            ->map(fn (object $c) => [
                'hn' => (string) $c->hn, 'vn' => $c->vn, 'an' => $c->an,
                'visit_date' => $c->visit_date !== null ? substr((string) $c->visit_date, 0, 10) : null,
                'sex' => $c->sex === null ? null : (int) $c->sex, 'age' => $c->age_y === null ? null : (int) $c->age_y,
                'dept' => $c->dept, 'detail' => $c->detail,
            ])
            ->all();
    }

    public function deleteRun(int $id): bool
    {
        foreach (['hait_rule_violations', 'hait_rule_dept_results', 'hait_rule_results'] as $table) {
            DB::table($table)->where('run_id', $id)->delete();
        }

        return DB::table('hait_rule_runs')->where('id', $id)->delete() > 0;
    }

    private function runQuery(): Builder
    {
        return DB::table('hait_rule_runs as r')->join('hait_dx_batches as b', 'b.id', '=', 'r.batch_id')
            ->select('r.id', 'r.batch_id', 'r.run_at', 'r.cases_total', 'r.note', 'b.name as batch_name', 'b.scope', 'b.period_start', 'b.period_end')
            ->selectSub(fn (Builder $q) => $q->from('hait_rule_results as x')->whereColumn('x.run_id', 'r.id')->where('x.mode_at_run', 'active')
                ->selectRaw('COALESCE(SUM(x.cases_found), 0)'), 'found_active');
    }

    private function toRule(object $r): HaitRule
    {
        return new HaitRule((int) $r->id, (string) $r->code, (string) $r->scope, (string) $r->title, $r->description,
            (string) $r->rule_type, (string) $r->params_json, $r->source_ref, (string) $r->severity, (string) $r->mode, (int) $r->display_order);
    }

    private function toBatch(object $b): HaitDxBatch
    {
        return new HaitDxBatch((int) $b->id, (string) $b->name, (string) $b->scope, $this->date($b->period_start), $this->date($b->period_end),
            (int) $b->visit_count, (int) $b->code_count, $b->note, $b->created_at !== null ? (string) $b->created_at : null, (int) ($b->n_runs ?? 0));
    }

    private function toRun(object $r): HaitRuleRun
    {
        return new HaitRuleRun((int) $r->id, (int) $r->batch_id, (string) $r->batch_name, (string) $r->scope, $this->date($r->period_start),
            $this->date($r->period_end), (string) $r->run_at, (int) $r->cases_total, $r->note, (int) $r->found_active);
    }

    private function date(mixed $d): ?string
    {
        return $d !== null ? substr((string) $d, 0, 10) : null;
    }
}
