<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Mra\PsychRehab;
use App\Domain\Mra\RehabRemark;
use App\Domain\Mra\TopicScore;
use App\Domain\Report\PsychAuditedCase;
use App\Domain\Report\PsychModule;
use App\Domain\Report\PsychRehabEntry;
use App\Domain\Report\PsychReportSource;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Reads plain rows; the reports group them in PHP, so the same code runs on MySQL and the tests' SQLite. */
final class DbPsychReportSource implements PsychReportSource
{
    public function cases(PsychModule $module, string $from, string $to): array
    {
        return $this->heads($module, $from, $to)
            ->orderBy('h.session_id')
            ->get($this->headColumns($module))
            ->map(fn (object $r) => $this->toCase($r))
            ->all();
    }

    public function rehab(PsychModule $module, string $from, string $to, ?int $professionId = null): array
    {
        $columns = array_map(fn (int $c) => "r.c$c", range(1, TopicScore::COLUMNS));

        return $this->heads($module, $from, $to)
            ->join($module->rehabTable().' as r', 'r.session_id', '=', 'h.session_id')
            ->leftJoin('master_professions as p', 'p.id', '=', 'r.rehab_profession_id')
            ->leftJoin('master_auditors as ra', 'ra.id', '=', 'r.auditor_id')
            ->when($professionId !== null, fn (Builder $q) => $q->where('r.rehab_profession_id', $professionId))
            ->orderBy('h.session_id')->orderBy('r.rehab_profession_id')->orderBy('r.round_no')
            ->get([
                ...$this->headColumns($module), 'r.rehab_profession_id', 'p.name_th as profession_name', 'r.auditor_id as rehab_auditor_id',
                'ra.name as rehab_auditor_name', 'r.round_no', 'r.is_na', 'r.is_missing', 'r.is_no_record', 'r.remark', ...$columns,
            ])
            ->map(function (object $r) use ($module) {
                [$text, $naColumns] = RehabRemark::decode($r->remark);
                $criteria = $module->rehabCriteria();
                $checked = array_values(array_filter(range(1, $criteria), fn (int $c) => (bool) $r->{"c$c"}));
                $score = new TopicScore($module->rehabTopic(), (bool) $r->is_na, (bool) $r->is_missing, (bool) $r->is_no_record, $checked,
                    array_values(array_filter($naColumns, fn (int $c) => $c <= $criteria)));
                $auditorId = $r->rehab_auditor_id === null ? null : (int) $r->rehab_auditor_id;

                return new PsychRehabEntry($this->toCase($r), new PsychRehab((int) $r->rehab_profession_id, $auditorId ?: null,
                    max(1, (int) $r->round_no), $score, $text, $r->profession_name, $r->rehab_auditor_name, $criteria));
            })
            ->all();
    }

    private function heads(PsychModule $module, string $from, string $to): Builder
    {
        $auditor = 'h.'.$module->auditorColumn();

        return DB::table($module->headTable().' as h')
            ->leftJoin('master_doctors as a_doc', 'a_doc.id', '=', $auditor)
            ->leftJoin('master_nurses as a_nur', 'a_nur.id', '=', $auditor)
            ->when($module === PsychModule::Opd, fn (Builder $q) => $q->leftJoin('master_coders as a_cod', 'a_cod.id', '=', $auditor))
            ->leftJoin('master_auditors as a_ma', 'a_ma.id', '=', $auditor)
            ->whereBetween('h.audit_date', [$from, $to]);
    }

    /** @return list<mixed> */
    private function headColumns(PsychModule $module): array
    {
        return [
            'h.session_id', 'h.'.$module->keyColumn().' as case_key', 'h.hn', 'h.pt_name', 'h.audit_date',
            'h.'.$module->auditorColumn().' as head_auditor_id', DB::raw($this->auditorName($module).' as head_auditor_name'), 'h.total_percent',
        ];
    }

    /** The auditor id may be a doctor, a nurse, a coder (OPD only) or a Psych auditor, as on the audit lists. */
    private function auditorName(PsychModule $module): string
    {
        return $module === PsychModule::Opd
            ? 'COALESCE(a_doc.name, a_nur.name, a_cod.name, a_ma.name)'
            : 'COALESCE(a_doc.name, a_nur.name, a_ma.name)';
    }

    private function toCase(object $r): PsychAuditedCase
    {
        return new PsychAuditedCase(
            id: (int) $r->session_id,
            key: (string) $r->case_key,
            hn: $r->hn,
            patientName: $r->pt_name,
            auditDate: $r->audit_date ? substr((string) $r->audit_date, 0, 10) : null,
            auditorId: $r->head_auditor_id ? (int) $r->head_auditor_id : null,
            auditorName: $r->head_auditor_name,
            percent: (float) $r->total_percent,
        );
    }
}
