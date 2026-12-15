<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Report\AuditModule;
use App\Domain\Report\DashboardCase;
use App\Domain\Report\MraDashboardSource;
use App\Domain\Report\ReportDetail;
use App\Domain\Report\ReportSource;
use Illuminate\Support\Facades\DB;

/**
 * Reads plain rows; the dashboard groups them in PHP, so the same code runs on MySQL and the tests' SQLite.
 * Rows with no full score (imported, never audited) are left out: the legacy dashboard counted them as 0%.
 */
final class DbMraDashboardSource implements MraDashboardSource
{
    public function __construct(private ReportSource $reports) {}

    public function ipdCases(): array
    {
        return DB::table('audit_ipd_head as h')
            ->leftJoin('master_wards as w', 'w.id', '=', 'h.ward_id')
            ->where('h.total_full_score', '>', 0)
            ->orderBy('h.session_id')
            ->get(['h.session_id', 'h.discharge_date', 'h.total_percent', 'w.name as ward_name', 'h.overall_findings'])
            ->map(function (object $r) {
                $findings = json_decode((string) $r->overall_findings, true);

                return new DashboardCase(
                    id: (int) $r->session_id,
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
        return DB::table('audit_opd_head')
            ->where('total_full_score', '>', 0)
            ->orderBy('session_id')
            ->get(['session_id', 'visit_date', 'total_percent'])
            ->map(fn (object $r) => new DashboardCase(
                id: (int) $r->session_id,
                date: $r->visit_date ? substr((string) $r->visit_date, 0, 10) : null,
                percent: (float) $r->total_percent,
            ))
            ->all();
    }

    public function ipdDetails(): array
    {
        return DB::table('audit_ipd_detail as d')
            ->join('audit_ipd_head as h', 'h.session_id', '=', 'd.session_id')
            ->where('h.total_full_score', '>', 0)
            ->orderBy('d.session_id')
            ->orderBy('d.topic_id')
            ->get(['d.session_id', 'd.topic_id', 'd.raw_score', 'd.max_score'])
            ->map(fn (object $r) => new ReportDetail(
                caseId: (int) $r->session_id,
                topicId: (int) $r->topic_id,
                na: false,
                missing: false,
                noRecord: false,
                checked: [],
                rawScore: (float) $r->raw_score,
                maxScore: (float) $r->max_score,
                remark: null,
            ))
            ->all();
    }

    public function ipdTopics(): array
    {
        return $this->reports->topics(AuditModule::Ipd);
    }
}
