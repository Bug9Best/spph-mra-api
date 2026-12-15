<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Hait\HaitScope;
use App\Domain\Hait\Report\HaitReportRepository;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EloquentHaitReportRepository implements HaitReportRepository
{
    public function latestAuditDate(): ?string
    {
        $dates = array_filter([
            DB::table('audit_hait_opd_head')->max('visit_date'),
            DB::table('audit_hait_ipd_head')->max('discharge_date'),
            DB::table('audit_hait_icd_head')->max('visit_date'),
        ]);

        return $dates === [] ? null : substr((string) max($dates), 0, 10);
    }

    public function auditCount(string $start, string $end): int
    {
        return DB::table('audit_hait_opd_head')->whereBetween('visit_date', [$start, $end])->count()
            + DB::table('audit_hait_ipd_head')->whereBetween('discharge_date', [$start, $end])->count()
            + DB::table('audit_hait_icd_head')->whereBetween('visit_date', [$start, $end])->count();
    }

    public function roundsOverlapping(string $start, string $end, ?HaitScope $scope, ?int $alsoId, bool $newestFirst): array
    {
        $query = DB::table('hait_rounds')
            ->where(function (Builder $q) use ($start, $end, $alsoId) {
                $q->where(fn (Builder $w) => $w->where('period_start', '<=', $end)->where('period_end', '>=', $start));
                if ($alsoId !== null) {
                    $q->orWhere('id', $alsoId);
                }
            })
            ->when($scope !== null, fn (Builder $q) => $q->where('scope', $scope->value));
        $newestFirst ? $query->orderByDesc('id') : $query->orderBy('period_start')->orderBy('id');

        return $query->get()->map(fn (object $r) => [
            'id' => (int) $r->id, 'name' => (string) $r->name, 'scope' => (string) $r->scope, 'status' => (string) $r->status,
            'period_start' => substr((string) $r->period_start, 0, 10), 'period_end' => substr((string) $r->period_end, 0, 10),
            'target_n' => (int) $r->target_n,
        ])->all();
    }

    public function roundNames(): array
    {
        return DB::table('hait_rounds')->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
    }

    public function sampleCounts(array $ids): array
    {
        return DB::table('hait_round_sample')
            ->whereIn('round_id', $ids)
            ->groupBy('round_id')
            ->selectRaw("round_id, COUNT(*) AS drawn, SUM(CASE WHEN status = 'audited' THEN 1 ELSE 0 END) AS audited")
            ->get()
            ->mapWithKeys(fn (object $r) => [(int) $r->round_id => ['drawn' => (int) $r->drawn, 'audited' => (int) $r->audited]])
            ->all();
    }

    public function recordQuality(array $ids): array
    {
        $out = [];
        foreach (['OPD' => 'audit_hait_opd_head', 'IPD' => 'audit_hait_ipd_head'] as $scope => $table) {
            DB::table($table.' as h')
                ->join('hait_rounds as r', fn ($j) => $j->on('r.id', '=', 'h.round_id')->where('r.scope', '=', $scope))
                ->whereIn('h.round_id', $ids)
                ->where('h.total_full_score', '>', 0)
                ->groupBy('h.round_id')
                ->selectRaw('h.round_id, COUNT(*) AS n, AVG(h.total_percent) AS m')
                ->get()
                ->each(function (object $r) use (&$out) {
                    $out[(int) $r->round_id] = ['n' => (int) $r->n, 'mean' => round((float) $r->m, 2)];
                });
        }

        return $out;
    }

    public function icdAccuracy(array $ids): array
    {
        return DB::table('audit_hait_icd_head')
            ->whereIn('round_id', $ids)
            ->groupBy('round_id')
            ->selectRaw('round_id, COUNT(*) AS n, AVG(accuracy_percent) AS m, COALESCE(SUM(total_codes), 0) AS codes, COALESCE(SUM(correct_codes), 0) AS correct')
            ->get()
            ->mapWithKeys(fn (object $r) => [(int) $r->round_id => [
                'n' => (int) $r->n, 'mean' => round((float) $r->m, 2), 'codes' => (int) $r->codes, 'correct' => (int) $r->correct,
            ]])
            ->all();
    }

    public function letters(array $ids): array
    {
        $out = [];
        DB::table('audit_hait_icd_detail as d')
            ->join('audit_hait_icd_head as h', 'h.session_id', '=', 'd.session_id')
            ->whereIn('h.round_id', $ids)
            ->whereNotNull('d.assessment_code')
            ->where('d.assessment_code', '<>', '')
            ->groupBy('h.round_id', 'd.assessment_code')
            ->selectRaw('h.round_id, d.assessment_code AS a, COUNT(*) AS c')
            ->get()
            ->each(function (object $r) use (&$out) {
                $out[(int) $r->round_id][(string) $r->a] = (int) $r->c;
            });

        return $out;
    }

    public function actions(string $start, string $end, ?HaitScope $scope): array
    {
        return DB::table('hait_actions')
            ->where(fn (Builder $q) => $q->whereBetween(DB::raw('DATE(created_at)'), [$start, $end])->orWhereIn('status', ['open', 'doing']))
            ->when($scope !== null, fn (Builder $q) => $q->where('scope', $scope->value))
            ->orderBy('id')
            ->get()
            ->map(fn (object $a) => [
                'id' => (int) $a->id, 'scope' => (string) $a->scope, 'source' => (string) $a->source, 'status' => (string) $a->status,
                'problem' => (string) $a->problem, 'owner_name' => $a->owner_name,
                'due_date' => $a->due_date === null ? null : substr((string) $a->due_date, 0, 10),
                'round_id' => $a->round_id === null ? null : (int) $a->round_id,
                'reaudit_round_id' => $a->reaudit_round_id === null ? null : (int) $a->reaudit_round_id,
                'created_at' => (string) $a->created_at, 'closed_at' => $a->closed_at === null ? null : (string) $a->closed_at,
            ])
            ->all();
    }

    public function roundMetrics(HaitScope $scope, int $roundId): array
    {
        $table = $scope === HaitScope::Ipd ? 'audit_hait_ipd_head' : 'audit_hait_opd_head';
        $record = DB::table($table)->where('round_id', $roundId)->selectRaw('COUNT(*) AS n, AVG(total_percent) AS m')->first();
        $icd = DB::table('audit_hait_icd_head')->where('round_id', $roundId)->where('scope', $scope->value)
            ->selectRaw('COALESCE(SUM(total_codes), 0) AS codes, COALESCE(SUM(correct_codes), 0) AS ok')->first();

        return [
            'record' => (int) $record->n > 0 ? round((float) $record->m, 2) : null,
            'icd' => (int) $icd->codes > 0 ? round((int) $icd->ok / (int) $icd->codes * 100, 2) : null,
        ];
    }

    public function reviewedCodes(HaitScope $scope, ?string $start, ?string $end, ?int $roundId): array
    {
        return DB::table('hait_icd_review as r')
            ->join('hait_review_case as c', fn ($j) => $j->on('c.id', '=', 'r.review_case_id')->where('c.status', '=', 'done'))
            ->join('audit_hait_icd_detail as d', 'd.id', '=', 'r.detail_id')
            ->join('audit_hait_icd_head as h', fn ($j) => $j->on('h.session_id', '=', 'd.session_id')->on('h.session_id', '=', 'c.icd_head_id'))
            ->leftJoin('master_auditors as fa', 'fa.id', '=', 'h.auditor_id')
            ->leftJoin('master_auditors as ra', 'ra.id', '=', 'c.reviewer_id')
            ->where('h.scope', $scope->value)
            ->whereNotNull('r.assessment_code')
            ->when($roundId !== null, fn (Builder $q) => $q->where('c.round_id', $roundId))
            ->when($roundId === null, fn (Builder $q) => $q->whereBetween('h.visit_date', [$start, $end]))
            ->orderBy('c.id')->orderBy('d.seq')->orderBy('d.id')
            ->select('c.id as case_id', 'h.hn', 'h.an', 'h.visit_date', 'd.doc_code', 'd.assessment_code as a', 'd.audit_code as a_code',
                'r.assessment_code as b', 'r.audit_code as b_code', 'fa.name as first_name', 'ra.name as reviewer_name')
            ->get()
            ->map(fn (object $r) => [
                'case_id' => (int) $r->case_id, 'hn' => (string) $r->hn, 'an' => $r->an,
                'visit_date' => $r->visit_date === null ? null : substr((string) $r->visit_date, 0, 10),
                'doc_code' => $r->doc_code, 'a' => (string) $r->a, 'a_code' => $r->a_code, 'b' => (string) $r->b, 'b_code' => $r->b_code,
                'first_name' => $r->first_name, 'reviewer_name' => $r->reviewer_name,
            ])
            ->all();
    }
}
