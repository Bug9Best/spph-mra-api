<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Report\AuditModule;
use App\Domain\Report\PsychCase;
use App\Domain\Report\PsychDashboardSource;
use App\Domain\Report\ReportDetail;
use App\Domain\Report\ReportSource;
use Illuminate\Support\Facades\DB;

/** Reads plain rows; the dashboard groups them in PHP, so the same code runs on MySQL and the tests' SQLite. */
final class DbPsychDashboardSource implements PsychDashboardSource
{
    public function __construct(private ReportSource $reports) {}

    public function ipdCases(): array
    {
        return DB::table('audit_psych_head as h')
            ->leftJoin('master_wards as w', 'w.id', '=', 'h.ward_id')
            ->orderBy('h.session_id')
            ->get(['h.session_id', 'h.an', 'h.discharge_date', 'h.total_percent', 'w.name as ward_name', 'h.overall_findings'])
            ->map(function (object $r) {
                $findings = json_decode((string) $r->overall_findings, true);

                return new PsychCase(
                    id: (int) $r->session_id,
                    key: (string) $r->an,
                    date: $r->discharge_date ? substr((string) $r->discharge_date, 0, 10) : null,
                    percent: (float) $r->total_percent,
                    wardName: $r->ward_name,
                    findings: is_array($findings) ? array_values(array_filter($findings, 'is_string')) : [],
                );
            })
            ->all();
    }

    public function opdCases(): array
    {
        return DB::table('audit_psych_opd_head')
            ->orderBy('session_id')
            ->get(['session_id', 'vn', 'visit_date', 'total_percent'])
            ->map(fn (object $r) => new PsychCase(
                id: (int) $r->session_id,
                key: (string) $r->vn,
                date: $r->visit_date ? substr((string) $r->visit_date, 0, 10) : null,
                percent: (float) $r->total_percent,
            ))
            ->all();
    }

    public function ipdDetails(): array
    {
        return DB::table('audit_psych_detail')
            ->orderBy('session_id')
            ->orderBy('topic_id')
            ->get(['session_id', 'topic_id', 'is_na', 'is_missing', 'is_no_record', 'raw_score', 'max_score', 'remark'])
            ->map(fn (object $r) => new ReportDetail(
                caseId: (int) $r->session_id,
                topicId: (int) $r->topic_id,
                na: (bool) $r->is_na,
                missing: (bool) $r->is_missing,
                noRecord: (bool) $r->is_no_record,
                checked: [],
                rawScore: (float) $r->raw_score,
                maxScore: (float) $r->max_score,
                remark: $r->remark,
            ))
            ->all();
    }

    public function ipdTopics(): array
    {
        return $this->reports->topics(AuditModule::Ipd);
    }
}
