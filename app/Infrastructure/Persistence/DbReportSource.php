<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Master\StaffMember;
use App\Domain\Report\AuditModule;
use App\Domain\Report\ReportCase;
use App\Domain\Report\ReportDetail;
use App\Domain\Report\ReportRules;
use App\Domain\Report\ReportSource;
use App\Domain\Report\ReportTopic;
use App\Domain\Report\TrailEntry;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Reads plain rows; the reports group them in PHP, so the same code runs on MySQL and the tests' SQLite. */
final class DbReportSource implements ReportSource
{
    /** The auditor id may be a doctor, a nurse or a coder: the legacy app takes the first table that has it. */
    private const AUDITOR_NAME = 'COALESCE(a_doc.name, a_nur.name, a_cod.name)';

    public function cases(AuditModule $module, string $from, string $to, ?int $unitId = null, bool $withDrafts = false): array
    {
        $unit = $module->unitColumn();
        $auditor = 'h.'.$module->auditorColumn();
        $batch = $module === AuditModule::Opd ? 'h.batch_id' : DB::raw('NULL as batch_id');

        return $this->heads($module, $from, $to, $unitId, $withDrafts)
            ->leftJoin($module->unitTable().' as un', 'un.id', '=', "h.$unit")
            ->leftJoin('master_departments as dep', 'dep.id', '=', 'h.dept_id')
            ->leftJoin('master_doctors as doc', 'doc.id', '=', 'h.doctor_id')
            ->leftJoin('master_doctors as a_doc', 'a_doc.id', '=', $auditor)
            ->leftJoin('master_nurses as a_nur', 'a_nur.id', '=', $auditor)
            ->leftJoin('master_coders as a_cod', 'a_cod.id', '=', $auditor)
            ->orderBy('h.session_id')
            ->get([
                'h.session_id', 'h.'.$module->keyColumn().' as case_key', 'h.hn', 'h.'.$module->dateColumn().' as case_date',
                'h.audit_date', 'h.created_at', "h.$unit as unit_id", 'un.name as unit_name', 'h.doctor_id', 'doc.name as doctor_name',
                "$auditor as auditor_id", DB::raw(self::AUDITOR_NAME.' as auditor_name'), 'h.total_score', 'h.total_full_score', 'h.total_percent',
                'h.overall_findings', $batch, 'h.pt_name', 'dep.name as dept_name',
            ])
            ->map(function (object $r) {
                $findings = json_decode((string) $r->overall_findings, true);

                return new ReportCase(
                    id: (int) $r->session_id,
                    key: (string) $r->case_key,
                    hn: $r->hn,
                    date: substr((string) $r->case_date, 0, 10),
                    auditDate: $r->audit_date ? substr((string) $r->audit_date, 0, 10) : null,
                    createdAt: $r->created_at ? (string) $r->created_at : null,
                    unitId: (int) $r->unit_id,
                    unitName: $r->unit_name,
                    doctorId: (int) $r->doctor_id,
                    doctorName: $r->doctor_name,
                    auditorId: (int) $r->auditor_id,
                    auditorName: $r->auditor_name,
                    score: (float) $r->total_score,
                    fullScore: (float) $r->total_full_score,
                    percent: (float) $r->total_percent,
                    findings: is_array($findings) ? array_values(array_filter($findings, 'is_string')) : [],
                    batchId: $r->batch_id === null ? null : (int) $r->batch_id,
                    patientName: $r->pt_name,
                    deptName: $r->dept_name,
                );
            })
            ->all();
    }

    public function details(AuditModule $module, string $from, string $to, ?int $unitId = null): array
    {
        $columns = array_map(fn (int $c) => "d.c$c", range(1, 9));

        return $this->heads($module, $from, $to, $unitId)
            ->join($module->detailTable().' as d', 'd.session_id', '=', 'h.session_id')
            ->orderBy('d.session_id')
            ->orderBy('d.topic_id')
            ->get(['d.session_id', 'd.topic_id', 'd.is_na', 'd.is_missing', 'd.is_no_record', 'd.raw_score', 'd.max_score', 'd.remark', ...$columns])
            ->map(fn (object $r) => new ReportDetail(
                caseId: (int) $r->session_id,
                topicId: (int) $r->topic_id,
                na: (bool) $r->is_na,
                missing: (bool) $r->is_missing,
                noRecord: (bool) $r->is_no_record,
                checked: array_values(array_filter(range(1, 9), fn (int $c) => (bool) $r->{"c$c"})),
                rawScore: (float) $r->raw_score,
                maxScore: (float) $r->max_score,
                remark: $r->remark,
            ))
            ->all();
    }

    public function topics(AuditModule $module): array
    {
        return DB::table($module->topicTable())->orderBy('topic_id')->get()
            ->map(fn (object $t) => new ReportTopic(
                (int) $t->topic_id,
                ReportRules::topicName((string) $t->topic_name),
                (int) ($t->max_criteria ?? 9),
                (bool) $t->can_be_na,
            ))
            ->all();
    }

    public function units(AuditModule $module): array
    {
        return DB::table($module->unitTable())->orderBy('name')->get(['id', 'name'])
            ->map(fn (object $u) => new StaffMember((int) $u->id, (string) $u->name))
            ->all();
    }

    public function trail(AuditModule $module, string $from, string $to): array
    {
        return DB::table('audit_logs as l')
            ->leftJoin($module->headTable().' as h', 'h.session_id', '=', 'l.session_id')
            ->leftJoin($module->unitTable().' as un', 'un.id', '=', 'h.'.$module->unitColumn())
            ->leftJoin('users as u', 'u.id', '=', 'l.user_id')
            ->where('l.module', $module->logModule())
            ->whereBetween('l.timestamp', ["$from 00:00:00", "$to 23:59:59"])
            ->orderByDesc('l.timestamp')
            ->orderByDesc('l.id')
            ->get([
                'l.id', 'l.timestamp', 'l.action', 'l.score_before', 'l.score_after', 'l.user_id', 'u.fullname',
                'h.'.$module->keyColumn().' as case_key', 'h.hn', 'un.name as unit_name',
            ])
            ->map(fn (object $r) => new TrailEntry(
                id: (int) $r->id,
                timestamp: substr((string) $r->timestamp, 0, 19),
                action: (string) $r->action,
                scoreBefore: $r->score_before === null ? null : (float) $r->score_before,
                scoreAfter: $r->score_after === null ? null : (float) $r->score_after,
                userId: (int) $r->user_id,
                userName: $r->fullname,
                caseKey: $r->case_key,
                hn: $r->hn,
                unitName: $r->unit_name,
            ))
            ->all();
    }

    public function importBatches(string $system): array
    {
        if (! Schema::hasTable('import_batches')) {
            return [];
        }

        return DB::table('import_batches')->where('system', $system)->get(['id', 'filename', 'created_at'])
            ->mapWithKeys(fn (object $b) => [(int) $b->id => ['name' => (string) $b->filename, 'at' => $b->created_at ? (string) $b->created_at : null]])
            ->all();
    }

    private function heads(AuditModule $module, string $from, string $to, ?int $unitId, bool $withDrafts = false): Builder
    {
        return DB::table($module->headTable().' as h')
            ->whereBetween('h.'.$module->dateColumn(), [$from, $to])
            ->when($module->hasDrafts() && ! $withDrafts, fn (Builder $q) => $q->where('h.total_full_score', '>', 0))
            ->when($unitId !== null, fn (Builder $q) => $q->where('h.'.$module->unitColumn(), $unitId));
    }
}
