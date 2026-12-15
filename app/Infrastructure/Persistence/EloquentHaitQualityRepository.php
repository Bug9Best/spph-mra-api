<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Hait\HaitScope;
use App\Domain\Hait\Report\HaitQualityRepository;
use App\Domain\Hait\Report\IcdTally;
use App\Domain\Shared\Clock;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EloquentHaitQualityRepository implements HaitQualityRepository
{
    private const PDX = "(d.icd_type = '1' OR (d.icd_type IS NULL AND d.code_type = 'PDX'))";

    public function __construct(private Clock $clock) {}

    public function icdHeads(HaitScope $scope, ?string $start, ?string $end, ?int $roundId): array
    {
        $letters = '';
        foreach (IcdTally::LETTERS as $l) {
            $letters .= ", SUM(CASE WHEN d.assessment_code = '$l' THEN 1 ELSE 0 END) AS e$l";
        }
        $pdx = self::PDX;

        return DB::table('audit_hait_icd_head as h')
            ->join('audit_hait_icd_detail as d', 'd.session_id', '=', 'h.session_id')
            ->where('h.scope', $scope->value)
            ->when($start !== null, fn (Builder $q) => $q->whereBetween('h.visit_date', [$start, $end]))
            ->when($roundId !== null, fn (Builder $q) => $q->where('h.round_id', $roundId))
            ->groupBy('h.session_id', 'h.visit_date', 'h.dept_id', 'h.ward_id', 'h.coder_id', 'h.doctor_id', 'h.round_id')
            ->selectRaw("h.visit_date, h.dept_id, h.ward_id, h.coder_id, h.doctor_id, h.round_id, COUNT(d.id) AS n,
                SUM(CASE WHEN d.assessment_code = 'Y' THEN 1 ELSE 0 END) AS y, SUM(CASE WHEN $pdx THEN 1 ELSE 0 END) AS np,
                SUM(CASE WHEN $pdx AND d.assessment_code = 'Y' THEN 1 ELSE 0 END) AS yp $letters")
            ->orderBy('h.session_id')
            ->get()
            ->map(function (object $r) {
                $id = fn ($v) => $v === null ? null : (int) $v;
                $e = [];
                foreach (IcdTally::LETTERS as $l) {
                    $e[$l] = (int) $r->{"e$l"};
                }

                return [
                    'ym' => substr((string) $r->visit_date, 0, 7), 'dept_id' => $id($r->dept_id), 'ward_id' => $id($r->ward_id),
                    'coder_id' => $id($r->coder_id), 'doctor_id' => $id($r->doctor_id), 'round_id' => $id($r->round_id),
                    'n' => (int) $r->n, 'y' => (int) $r->y, 'np' => (int) $r->np, 'yp' => (int) $r->yp, 'e' => $e,
                ];
            })
            ->all();
    }

    public function recordSummary(HaitScope $scope, ?string $start, ?string $end, ?int $roundId): array
    {
        $r = $this->records($scope, $start, $end, $roundId)->selectRaw('COUNT(*) AS n, AVG(h.total_percent) AS m')->first();

        return ['n' => (int) $r->n, 'mean' => (int) $r->n > 0 ? (float) $r->m : null];
    }

    public function recordByUnit(HaitScope $scope, string $start, string $end, ?int $roundId, string $column): array
    {
        $column = in_array($column, ['ward_id', 'doctor_id'], true) ? $column : 'dept_id';

        return $this->records($scope, $start, $end, $roundId)
            ->groupBy(DB::raw("COALESCE(h.$column, 0)"))
            ->selectRaw("COALESCE(h.$column, 0) AS k, COUNT(*) AS n, AVG(h.total_percent) AS m")
            ->get()
            ->mapWithKeys(fn (object $r) => [(string) $r->k => ['n' => (int) $r->n, 'mean' => round((float) $r->m, 2)]])
            ->all();
    }

    public function recordByRound(HaitScope $scope, array $ids): array
    {
        return DB::table($this->recordTable($scope))
            ->whereIn('round_id', $ids)
            ->groupBy('round_id')
            ->selectRaw('round_id, COUNT(*) AS n, AVG(total_percent) AS m')
            ->get()
            ->mapWithKeys(fn (object $r) => [(int) $r->round_id => ['n' => (int) $r->n, 'mean' => round((float) $r->m, 2)]])
            ->all();
    }

    public function topicScores(HaitScope $scope, ?string $start, ?string $end, ?int $roundId): array
    {
        $detail = $scope === HaitScope::Ipd ? 'audit_hait_ipd_detail' : 'audit_hait_opd_detail';

        return $this->records($scope, $start, $end, $roundId)
            ->join("$detail as d", 'd.session_id', '=', 'h.session_id')
            ->groupBy('d.topic_id')
            ->selectRaw('d.topic_id, SUM(CASE WHEN d.is_na = 0 THEN 1 ELSE 0 END) AS n, SUM(CASE WHEN d.is_na = 0 THEN d.raw_score ELSE 0 END) AS sc')
            ->get()
            ->mapWithKeys(fn (object $r) => [(int) $r->topic_id => ['n' => (int) $r->n, 'score' => (float) $r->sc]])
            ->all();
    }

    public function topicScoresByUnit(HaitScope $scope, string $start, string $end, ?int $roundId, string $column): array
    {
        $column = in_array($column, ['ward_id', 'doctor_id'], true) ? $column : 'dept_id';
        $detail = $scope === HaitScope::Ipd ? 'audit_hait_ipd_detail' : 'audit_hait_opd_detail';

        return $this->records($scope, $start, $end, $roundId)
            ->join("$detail as d", 'd.session_id', '=', 'h.session_id')
            ->groupBy(DB::raw("COALESCE(h.$column, 0)"), 'd.topic_id')
            ->selectRaw("COALESCE(h.$column, 0) AS g, d.topic_id, SUM(CASE WHEN d.is_na = 0 THEN 1 ELSE 0 END) AS n,
                SUM(CASE WHEN d.is_na = 0 THEN d.raw_score ELSE 0 END) AS sc")
            ->get()
            ->map(fn (object $r) => ['group' => (string) $r->g, 'topic_id' => (int) $r->topic_id, 'n' => (int) $r->n, 'score' => (float) $r->sc])
            ->all();
    }

    public function recordPercents(HaitScope $scope, ?string $start, ?string $end, ?int $roundId): array
    {
        $date = $scope === HaitScope::Ipd ? 'discharge_date' : 'visit_date';

        return $this->records($scope, $start, $end, $roundId)
            ->orderBy('h.session_id')
            ->get(["h.$date as d", 'h.round_id', 'h.total_percent'])
            ->map(fn (object $r) => [
                'ym' => substr((string) $r->d, 0, 7), 'round_id' => $r->round_id === null ? null : (int) $r->round_id, 'pct' => (float) $r->total_percent,
            ])
            ->all();
    }

    public function correctedCodes(HaitScope $scope, string $start, string $end, ?int $roundId): array
    {
        return DB::table('audit_hait_icd_detail as d')
            ->join('audit_hait_icd_head as h', 'h.session_id', '=', 'd.session_id')
            ->where('h.scope', $scope->value)
            ->whereBetween('h.visit_date', [$start, $end])
            ->when($roundId !== null, fn (Builder $q) => $q->where('h.round_id', $roundId))
            ->where('d.assessment_code', '<>', 'Y')
            ->whereNotNull('d.doc_code')->where('d.doc_code', '<>', '')
            ->whereNotNull('d.audit_code')->where('d.audit_code', '<>', '')
            ->orderBy('d.id')
            ->get(['h.session_id', 'd.doc_code', 'd.audit_code', 'd.assessment_code', 'd.icd_type', 'd.code_type'])
            ->map(fn (object $r) => [
                'session_id' => (int) $r->session_id, 'doc_code' => (string) $r->doc_code, 'audit_code' => (string) $r->audit_code,
                'letter' => (string) $r->assessment_code,
                'procedure' => $r->icd_type === 'P' || ($r->icd_type === null && $r->code_type === 'PROC'),
            ])
            ->all();
    }

    public function codeTitles(array $codes): array
    {
        $titles = [];
        if ($codes === []) {
            return $titles;
        }
        foreach (['icd10', 'icd9'] as $table) {
            foreach (DB::table($table)->whereIn('Code', $codes)->pluck('Description', 'Code') as $code => $title) {
                $titles[(string) $code] ??= (string) $title;
            }
        }

        return $titles;
    }

    public function unitNames(string $unit): array
    {
        $table = match ($unit) {
            'ward' => 'master_wards',
            'doctor' => 'master_doctors',
            'coder' => 'master_coders',
            default => 'master_departments',
        };

        return DB::table($table)->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
    }

    public function ruleTotalsByDept(HaitScope $scope, string $start, string $end): array
    {
        $runIds = DB::table('hait_rule_runs as r')
            ->join('hait_dx_batches as b', 'b.id', '=', 'r.batch_id')
            ->where('b.scope', $scope->value)
            ->where('b.period_start', '<=', $end)
            ->where('b.period_end', '>=', $start)
            ->groupBy('r.batch_id')
            ->selectRaw('MAX(r.id) AS run_id')
            ->pluck('run_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        if ($runIds === []) {
            return ['runs' => 0, 'depts' => []];
        }
        // the cases of a run and clinic repeat on every rule row: the largest per run and clinic, findings summed over the rules
        $perRun = DB::table('hait_rule_dept_results')
            ->whereIn('run_id', $runIds)
            ->groupBy('run_id', 'dept')
            ->selectRaw('run_id, dept, SUM(cases_found) AS f, MAX(cases_total) AS t');
        $depts = DB::query()->fromSub($perRun, 'x')
            ->groupBy('dept')
            ->selectRaw('dept, SUM(f) AS found, SUM(t) AS total')
            ->get()
            ->mapWithKeys(fn (object $r) => [(string) $r->dept => ['found' => (int) $r->found, 'total' => (int) $r->total]])
            ->all();

        return ['runs' => count($runIds), 'depts' => $depts];
    }

    public function roundsWithAudits(HaitScope $scope, array $ids): array
    {
        $records = DB::table($this->recordTable($scope))->whereIn('round_id', $ids)->distinct()->pluck('round_id');
        $icd = DB::table('audit_hait_icd_head')->whereIn('round_id', $ids)->where('scope', $scope->value)->distinct()->pluck('round_id');

        return array_values(array_intersect($ids, $records->merge($icd)->map(fn ($id) => (int) $id)->all()));
    }

    public function openActions(HaitScope $scope, string $today): array
    {
        $out = ['open' => 0, 'doing' => 0, 'overdue' => 0];
        DB::table('hait_actions')
            ->where('scope', $scope->value)
            ->whereIn('status', ['open', 'doing'])
            ->groupBy('status')
            ->selectRaw('status, COUNT(*) AS c, SUM(CASE WHEN due_date IS NOT NULL AND due_date < ? THEN 1 ELSE 0 END) AS od', [$today])
            ->get()
            ->each(function (object $r) use (&$out) {
                $out[(string) $r->status] = (int) $r->c;
                $out['overdue'] += (int) $r->od;
            });

        return $out;
    }

    public function note(HaitScope $scope, ?int $roundId, string $start, string $end): ?array
    {
        $n = $this->noteQuery($scope, $roundId, $start, $end)
            ->leftJoin('users as u', 'u.id', '=', 'n.updated_by')
            ->select('n.problem', 'n.cause', 'n.solution', 'n.updated_at', 'u.fullname')
            ->first();

        return $n === null ? null : [
            'problem' => (string) $n->problem, 'cause' => (string) $n->cause, 'solution' => (string) $n->solution,
            'updated_at' => $n->updated_at === null ? null : substr((string) $n->updated_at, 0, 16),
            'updated_by' => $n->fullname === null || $n->fullname === '' ? null : (string) $n->fullname,
        ];
    }

    public function latestNotedRound(HaitScope $scope): ?int
    {
        $id = DB::table('hait_report_notes')->where('scope', $scope->value)->whereNotNull('round_id')->max('round_id');

        return $id === null ? null : (int) $id;
    }

    public function saveNote(HaitScope $scope, ?int $roundId, string $start, string $end, string $problem, string $cause, string $solution, ?int $userId): void
    {
        $now = $this->clock->now()->format('Y-m-d H:i:s');
        $values = ['problem' => $problem, 'cause' => $cause, 'solution' => $solution, 'updated_by' => $userId, 'updated_at' => $now];
        $id = $this->noteQuery($scope, $roundId, $start, $end)->value('n.id');
        if ($id !== null) {
            DB::table('hait_report_notes')->where('id', $id)->update($values);

            return;
        }
        DB::table('hait_report_notes')->insert($values + [
            'scope' => $scope->value, 'round_id' => $roundId, 'period_start' => $start, 'period_end' => $end,
            'created_by' => $userId, 'created_at' => $now,
        ]);
    }

    private function noteQuery(HaitScope $scope, ?int $roundId, string $start, string $end): Builder
    {
        return DB::table('hait_report_notes as n')
            ->where('n.scope', $scope->value)
            ->when($roundId !== null, fn (Builder $q) => $q->where('n.round_id', $roundId))
            ->when($roundId === null, fn (Builder $q) => $q->whereNull('n.round_id')->where('n.period_start', $start)->where('n.period_end', $end))
            ->orderBy('n.id');
    }

    /** The A1 / A3 heads, dated in the range when one is given, of one round when $roundId is given. */
    private function records(HaitScope $scope, ?string $start, ?string $end, ?int $roundId): Builder
    {
        $date = $scope === HaitScope::Ipd ? 'discharge_date' : 'visit_date';

        return DB::table($this->recordTable($scope).' as h')
            ->when($start !== null, fn (Builder $q) => $q->whereBetween("h.$date", [$start, $end]))
            ->when($roundId !== null, fn (Builder $q) => $q->where('h.round_id', $roundId));
    }

    private function recordTable(HaitScope $scope): string
    {
        return $scope === HaitScope::Ipd ? 'audit_hait_ipd_head' : 'audit_hait_opd_head';
    }
}
