<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Hait\HaitIpdCase;
use App\Domain\Hait\HaitIpdFilter;
use App\Domain\Hait\HaitIpdNames;
use App\Domain\Hait\HaitIpdRepository;
use App\Domain\Hait\HaitIpdSummary;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\IcdAudit;
use App\Domain\Hait\RecordQuality;
use App\Domain\Mra\AuditListPage;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class EloquentHaitIpdRepository implements HaitIpdRepository
{
    public function __construct(
        private HaitIcdRows $icdRows,
        private HaitScoreRows $scoreRows,
    ) {}

    public function page(HaitIpdFilter $filter, int $page, int $perPage): AuditListPage
    {
        $query = $this->filtered($filter);
        $total = (clone $query)->count();

        return new AuditListPage($this->summaries($query->offset(($page - 1) * $perPage)->limit($perPage)), $total);
    }

    public function export(HaitIpdFilter $filter): array
    {
        return $this->summaries($this->filtered($filter));
    }

    public function find(int $id): ?HaitIpdCase
    {
        $h = DB::table('audit_hait_ipd_head as h')
            ->leftJoin('master_departments as d', 'd.id', '=', 'h.dept_id')
            ->leftJoin('master_wards as w', 'w.id', '=', 'h.ward_id')
            ->leftJoin('master_doctors as doc', 'doc.id', '=', 'h.doctor_id')
            ->leftJoin('master_doctors as a_doc', 'a_doc.id', '=', 'h.auditor_id')
            ->leftJoin('master_nurses as a_nur', 'a_nur.id', '=', 'h.auditor_id')
            ->leftJoin('hait_rounds as r', 'r.id', '=', 'h.round_id')
            ->leftJoin('users as u', 'u.id', '=', 'h.recorder_id')
            ->leftJoin('users as u2', 'u2.id', '=', 'h.updated_by')
            ->where('h.session_id', $id)
            ->first([
                'h.*', 'd.name as dept_name', 'w.name as ward_name', 'doc.name as doctor_name',
                DB::raw('COALESCE(a_doc.name, a_nur.name) as auditor_name'), 'r.name as round_name',
                'u.fullname as recorder_name', 'u2.fullname as updater_name',
            ]);
        if (! $h) {
            return null;
        }
        $icdId = $this->icdIdForAn((string) $h->an);
        $icd = $icdId !== null
            ? DB::table('audit_hait_icd_head as ih')->leftJoin('master_coders as c', 'c.id', '=', 'ih.coder_id')
                ->where('ih.session_id', $icdId)->first(['ih.*', 'c.name as coder_name'])
            : null;

        return new HaitIpdCase(
            id: (int) $h->session_id,
            an: (string) $h->an,
            hn: (string) $h->hn,
            patientName: (string) $h->pt_name,
            admitDate: $this->date($h->admit_date),
            dischargeDate: (string) $this->date($h->discharge_date),
            auditDate: $this->date($h->audit_date),
            auditorId: (int) $h->auditor_id,
            departmentId: $this->int($h->dept_id),
            wardId: $this->int($h->ward_id),
            doctorId: $this->int($h->doctor_id),
            coderId: $icd ? $this->int($icd->coder_id) : null,
            roundId: $this->int($h->round_id),
            a3: RecordQuality::stored($this->scoreRows->read('audit_hait_ipd_detail', $id), (int) round((float) $h->total_score), (int) $h->total_full_score, (float) $h->total_percent),
            icd: $icd ? IcdAudit::stored($this->icdRows->read($icdId), (int) $icd->total_codes, (int) $icd->correct_codes, (float) $icd->accuracy_percent) : null,
            icdId: $icdId,
            recorderId: $this->int($h->recorder_id),
            updatedBy: $this->int($h->updated_by),
            createdAt: $h->created_at ? (string) $h->created_at : null,
            updatedAt: $h->updated_at ? (string) $h->updated_at : null,
            names: new HaitIpdNames($h->dept_name, $h->ward_name, $h->doctor_name, $h->auditor_name, $icd?->coder_name, $h->round_name, $h->recorder_name, $h->updater_name),
        );
    }

    public function save(HaitIpdCase $case): int
    {
        $now = now()->format('Y-m-d H:i:s');
        $header = [
            'an' => $case->an,
            'hn' => $case->hn,
            'pt_name' => $case->patientName,
            'admit_date' => $case->admitDate,
            'discharge_date' => $case->dischargeDate,
            'audit_date' => $case->auditDate,
            'dept_id' => $case->departmentId,
            'ward_id' => $case->wardId,
            'doctor_id' => $case->doctorId,
            'auditor_id' => $case->auditorId,
            'round_id' => $case->roundId,
            'updated_at' => $now,
        ];
        $totals = $case->a3 !== null
            ? ['total_score' => $case->a3->totalScore, 'total_full_score' => $case->a3->totalFullScore, 'total_percent' => $case->a3->totalPercent]
            : [];
        if ($case->id === null) {
            $id = (int) DB::table('audit_hait_ipd_head')->insertGetId([...$header, ...$totals, 'recorder_id' => $case->recorderId, 'created_at' => $now], 'session_id');
        } else {
            $id = $case->id;
            DB::table('audit_hait_ipd_head')->where('session_id', $id)->update([...$header, ...$totals, 'updated_by' => $case->updatedBy]);
        }
        if ($case->a3 !== null) {
            $this->scoreRows->write('audit_hait_ipd_detail', $id, $case->a3->scores);
        }

        // The A4 head copies the case header; for A4 the legacy app kept the AN in vn too.
        $icdHeader = [
            'hn' => $case->hn,
            'vn' => $case->an,
            'an' => $case->an,
            'pt_name' => $case->patientName,
            'visit_date' => $case->dischargeDate,
            'auditor_id' => $case->auditorId,
            'dept_id' => $case->departmentId,
            'doctor_id' => $case->doctorId,
            'coder_id' => $case->coderId,
            'ward_id' => $case->wardId,
            'round_id' => $case->roundId,
            'updated_at' => $now,
        ];
        if ($case->icd !== null) {
            $icdHeader += ['total_codes' => $case->icd->totalCodes, 'correct_codes' => $case->icd->correctCodes, 'accuracy_percent' => $case->icd->accuracy];
            if ($case->icdId === null) {
                $case->icdId = (int) DB::table('audit_hait_icd_head')->insertGetId(
                    [...$icdHeader, 'scope' => HaitScope::Ipd->value, 'recorder_id' => $case->recorderId, 'created_at' => $now],
                    'session_id',
                );
            } else {
                DB::table('audit_hait_icd_head')->where('session_id', $case->icdId)->update($icdHeader);
            }
            $this->icdRows->write($case->icdId, $case->icd->rows);
        } elseif ($case->icdId !== null) {
            DB::table('audit_hait_icd_head')->where('session_id', $case->icdId)->update($icdHeader);
        }

        return $id;
    }

    public function delete(HaitIpdCase $case): void
    {
        if ($case->icdId !== null) {
            $this->icdRows->delete($case->icdId);
            DB::table('audit_hait_icd_head')->where('session_id', $case->icdId)->delete();
        }
        DB::table('audit_hait_ipd_detail')->where('session_id', $case->id)->delete();
        DB::table('audit_hait_ipd_head')->where('session_id', $case->id)->delete();
    }

    public function anTaken(string $an, ?int $exceptId): bool
    {
        return DB::table('audit_hait_ipd_head')->where('an', $an)
            ->when($exceptId !== null, fn (Builder $q) => $q->where('session_id', '<>', $exceptId))
            ->exists();
    }

    public function icdIdForAn(string $an): ?int
    {
        $id = DB::table('audit_hait_icd_head')->where('scope', HaitScope::Ipd->value)->where('an', $an)->max('session_id');

        return $id === null ? null : (int) $id;
    }

    private function filtered(HaitIpdFilter $filter): Builder
    {
        return DB::table('audit_hait_ipd_head as h')
            ->when($filter->from !== null, fn (Builder $q) => $q->where('h.discharge_date', '>=', $filter->from))
            ->when($filter->to !== null, fn (Builder $q) => $q->where('h.discharge_date', '<=', $filter->to))
            ->when($filter->wardId !== null, fn (Builder $q) => $q->where('h.ward_id', $filter->wardId))
            ->when($filter->doctorId !== null, fn (Builder $q) => $q->where('h.doctor_id', $filter->doctorId))
            ->when($filter->roundId !== null, fn (Builder $q) => $q->where('h.round_id', $filter->roundId))
            ->when($filter->search !== null && $filter->search !== '', function (Builder $q) use ($filter) {
                $like = '%'.$filter->search.'%';
                $q->where(fn (Builder $w) => $w->where('h.an', 'like', $like)->orWhere('h.hn', 'like', $like)->orWhere('h.pt_name', 'like', $like));
            });
    }

    /** @return list<HaitIpdSummary> */
    private function summaries(Builder $query): array
    {
        // The newest A4 head of each AN, as the legacy list's subqueries.
        $latestIcd = DB::table('audit_hait_icd_head')->where('scope', HaitScope::Ipd->value)->groupBy('an')
            ->select('an', DB::raw('MAX(session_id) as icd_id'));

        return $query
            ->leftJoinSub($latestIcd, 'li', fn (JoinClause $j) => $j->on('li.an', '=', 'h.an'))
            ->leftJoin('audit_hait_icd_head as ih', 'ih.session_id', '=', 'li.icd_id')
            ->leftJoin('master_wards as w', 'w.id', '=', 'h.ward_id')
            ->leftJoin('master_doctors as doc', 'doc.id', '=', 'h.doctor_id')
            ->leftJoin('hait_rounds as r', 'r.id', '=', 'h.round_id')
            ->leftJoin('users as u', 'u.id', '=', 'h.recorder_id')
            ->orderByDesc('h.updated_at')->orderByDesc('h.session_id')
            ->get([
                'h.session_id', 'h.an', 'h.hn', 'h.pt_name', 'h.admit_date', 'h.discharge_date', 'h.updated_at',
                'h.total_score', 'h.total_full_score', 'h.total_percent',
                'w.name as ward_name', 'doc.name as doctor_name', 'r.name as round_name', 'u.fullname as recorder_name',
                'ih.session_id as icd_id', 'ih.accuracy_percent',
            ])
            ->map(fn (object $r) => new HaitIpdSummary(
                (int) $r->session_id,
                (string) $r->an,
                (string) $r->hn,
                $r->pt_name,
                $this->date($r->admit_date),
                $this->date($r->discharge_date),
                $r->ward_name,
                $r->doctor_name,
                $r->round_name,
                $r->recorder_name,
                $r->updated_at ? (string) $r->updated_at : null,
                (float) $r->total_score,
                (int) $r->total_full_score,
                (float) $r->total_percent,
                $this->int($r->icd_id),
                $r->icd_id !== null ? (float) $r->accuracy_percent : null,
            ))
            ->all();
    }

    private function int(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    private function date(mixed $value): ?string
    {
        return $value ? substr((string) $value, 0, 10) : null;
    }
}
