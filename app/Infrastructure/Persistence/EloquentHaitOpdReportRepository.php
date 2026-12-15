<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Hait\Report\HaitOpdReportRepository;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EloquentHaitOpdReportRepository implements HaitOpdReportRepository
{
    public function recordGrades(string $start, string $end): array
    {
        $r = DB::table('audit_hait_opd_head')
            ->whereBetween('visit_date', [$start, $end])
            ->selectRaw('COUNT(*) AS n, AVG(total_percent) AS mean,
                SUM(CASE WHEN total_percent >= 80 THEN 1 ELSE 0 END) AS a,
                SUM(CASE WHEN total_percent >= 70 AND total_percent < 80 THEN 1 ELSE 0 END) AS b,
                SUM(CASE WHEN total_percent >= 60 AND total_percent < 70 THEN 1 ELSE 0 END) AS c,
                SUM(CASE WHEN total_percent < 60 THEN 1 ELSE 0 END) AS d')
            ->first();

        return [
            'n' => (int) $r->n, 'mean' => $r->mean === null ? null : (float) $r->mean,
            'a' => (int) $r->a, 'b' => (int) $r->b, 'c' => (int) $r->c, 'd' => (int) $r->d,
        ];
    }

    public function topicTotals(string $start, string $end): array
    {
        return DB::table('audit_hait_opd_detail as d')
            ->join('audit_hait_opd_head as h', 'h.session_id', '=', 'd.session_id')
            ->whereBetween('h.visit_date', [$start, $end])
            ->groupBy('d.topic_id')
            ->orderBy('d.topic_id')
            ->selectRaw('d.topic_id, SUM(d.raw_score) AS raw, COUNT(*) AS n, SUM(CASE WHEN d.is_na = 1 THEN 1 ELSE 0 END) AS na')
            ->get()
            ->map(fn (object $r) => ['topic_id' => (int) $r->topic_id, 'raw' => (float) $r->raw, 'rows' => (int) $r->n, 'na' => (int) $r->na])
            ->all();
    }

    public function remarks(string $start, string $end): array
    {
        return DB::table('audit_hait_opd_detail as d')
            ->join('audit_hait_opd_head as h', 'h.session_id', '=', 'd.session_id')
            ->whereBetween('h.visit_date', [$start, $end])
            ->whereNotNull('d.remark')
            ->whereNotIn('d.remark', ['', '[]'])
            ->where('d.is_na', 0)
            ->orderBy('d.id')
            ->get(['d.topic_id', 'd.remark'])
            ->map(fn (object $r) => ['topic_id' => (int) $r->topic_id, 'remark' => (string) $r->remark])
            ->all();
    }

    public function codeSheet(string $start, string $end): array
    {
        return DB::table('audit_hait_icd_detail as d')
            ->join('audit_hait_icd_head as ih', 'ih.session_id', '=', 'd.session_id')
            ->leftJoin('audit_hait_opd_head as h', 'h.session_uid', '=', 'ih.session_uid')
            ->where('ih.scope', 'OPD')
            ->whereBetween('ih.visit_date', [$start, $end])
            ->orderBy('ih.visit_date')->orderBy('h.visit_time')->orderBy('ih.hn')->orderBy('d.id')
            ->get(['ih.hn', 'ih.visit_date', 'h.visit_time', 'd.code_type', 'd.doc_code', 'd.audit_code', 'd.assessment_code', 'd.remark'])
            ->map(fn (object $r) => [
                'hn' => (string) $r->hn, 'visit_date' => substr((string) $r->visit_date, 0, 10),
                'visit_time' => $r->visit_time === null ? null : substr((string) $r->visit_time, 0, 5),
                'code_type' => (string) $r->code_type, 'doc_code' => $r->doc_code, 'audit_code' => $r->audit_code,
                'assessment_code' => $r->assessment_code, 'remark' => $r->remark,
            ])
            ->all();
    }

    public function codePage(string $start, string $end, ?string $search, ?string $result, int $page, ?int $perPage): array
    {
        $q = DB::table('audit_hait_icd_detail as d')
            ->join('audit_hait_icd_head as h', 'h.session_id', '=', 'd.session_id')
            ->where('h.scope', 'OPD')
            ->whereBetween('h.visit_date', [$start, $end])
            ->when($search !== null, function (Builder $q) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('h.hn', 'like', $like)->orWhere('h.vn', 'like', $like)->orWhere('h.pt_name', 'like', $like));
            })
            ->when($result !== null, fn (Builder $q) => $q->where('d.assessment_code', $result));
        $total = (clone $q)->count();
        $rows = $q->leftJoin('master_auditors as a', 'a.id', '=', 'h.auditor_id')
            ->orderByDesc('h.visit_date')->orderByDesc('h.session_id')->orderBy('d.id')
            ->when($perPage !== null, fn (Builder $q) => $q->forPage($page, $perPage))
            ->get(['h.visit_date', 'h.hn', 'h.vn', 'h.pt_name', 'a.name as auditor', 'd.code_type', 'd.doc_code', 'd.audit_code', 'd.assessment_code', 'd.remark'])
            ->map(fn (object $r) => [
                'visit_date' => substr((string) $r->visit_date, 0, 10), 'hn' => (string) $r->hn, 'vn' => $r->vn, 'pt_name' => $r->pt_name,
                'auditor' => $r->auditor, 'code_type' => (string) $r->code_type, 'doc_code' => $r->doc_code, 'audit_code' => $r->audit_code,
                'assessment_code' => $r->assessment_code, 'remark' => $r->remark,
            ])
            ->all();

        return ['total' => $total, 'rows' => $rows];
    }
}
