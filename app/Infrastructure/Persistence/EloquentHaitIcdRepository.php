<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Hait\HaitIcdAudit;
use App\Domain\Hait\HaitIcdFilter;
use App\Domain\Hait\HaitIcdNames;
use App\Domain\Hait\HaitIcdRepository;
use App\Domain\Hait\HaitIcdSummary;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\IcdAudit;
use App\Domain\Mra\AuditListPage;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EloquentHaitIcdRepository implements HaitIcdRepository
{
    public function __construct(private HaitIcdRows $rows) {}

    public function page(HaitIcdFilter $filter, int $page, int $perPage): AuditListPage
    {
        $query = DB::table('audit_hait_icd_head as h')
            ->when($filter->from !== null, fn (Builder $q) => $q->where('h.visit_date', '>=', $filter->from))
            ->when($filter->to !== null, fn (Builder $q) => $q->where('h.visit_date', '<=', $filter->to))
            ->when($filter->scope !== null, fn (Builder $q) => $q->where('h.scope', $filter->scope->value))
            ->when($filter->search !== null && $filter->search !== '', function (Builder $q) use ($filter) {
                $like = '%'.$filter->search.'%';
                $q->where(fn (Builder $w) => $w->where('h.hn', 'like', $like)->orWhere('h.vn', 'like', $like)
                    ->orWhere('h.an', 'like', $like)->orWhere('h.pt_name', 'like', $like));
            });
        $total = (clone $query)->count();
        $heads = $query
            ->leftJoin('master_departments as d', 'd.id', '=', 'h.dept_id')
            ->leftJoin('master_doctors as doc', 'doc.id', '=', 'h.doctor_id')
            ->leftJoin('hait_rounds as r', 'r.id', '=', 'h.round_id')
            ->leftJoin('users as u', 'u.id', '=', 'h.recorder_id')
            ->leftJoin('audit_hait_ipd_head as a3', fn ($j) => $j->on('a3.an', '=', 'h.an')->where('h.scope', '=', HaitScope::Ipd->value))
            ->orderByDesc('h.updated_at')->orderByDesc('h.session_id')
            ->offset(($page - 1) * $perPage)->limit($perPage)
            ->get(['h.*', 'd.name as dept_name', 'doc.name as doctor_name', 'r.name as round_name', 'u.fullname as recorder_name', 'a3.session_id as a3_id']);
        $principal = $this->rows->principals($heads->pluck('session_id')->map(fn ($id) => (int) $id));

        return new AuditListPage($heads->map(fn (object $h) => new HaitIcdSummary(
            (int) $h->session_id,
            HaitScope::from((string) $h->scope),
            $this->int($h->session_uid),
            $this->int($h->a3_id),
            (string) $h->hn,
            $this->text($h->vn),
            $this->text($h->an),
            $h->pt_name,
            $this->date($h->visit_date),
            $h->dept_name,
            $h->doctor_name,
            $h->round_name,
            $h->recorder_name,
            $h->updated_at ? (string) $h->updated_at : null,
            (int) $h->total_codes,
            (int) $h->correct_codes,
            (float) $h->accuracy_percent,
            $principal[(int) $h->session_id]['code'] ?? null,
            $principal[(int) $h->session_id]['assessment'] ?? null,
        ))->all(), $total);
    }

    public function find(int $id): ?HaitIcdAudit
    {
        $h = DB::table('audit_hait_icd_head as h')
            ->leftJoin('master_departments as d', 'd.id', '=', 'h.dept_id')
            ->leftJoin('master_wards as w', 'w.id', '=', 'h.ward_id')
            ->leftJoin('master_doctors as doc', 'doc.id', '=', 'h.doctor_id')
            ->leftJoin('master_doctors as a_doc', 'a_doc.id', '=', 'h.auditor_id')
            ->leftJoin('master_nurses as a_nur', 'a_nur.id', '=', 'h.auditor_id')
            ->leftJoin('master_coders as cod', 'cod.id', '=', 'h.coder_id')
            ->leftJoin('hait_rounds as r', 'r.id', '=', 'h.round_id')
            ->leftJoin('users as u', 'u.id', '=', 'h.recorder_id')
            ->leftJoin('audit_hait_ipd_head as a3', fn ($j) => $j->on('a3.an', '=', 'h.an')->where('h.scope', '=', HaitScope::Ipd->value))
            ->where('h.session_id', $id)
            ->first([
                'h.*', 'd.name as dept_name', 'w.name as ward_name', 'doc.name as doctor_name',
                DB::raw('COALESCE(a_doc.name, a_nur.name) as auditor_name'), 'cod.name as coder_name',
                'r.name as round_name', 'u.fullname as recorder_name', 'a3.session_id as a3_id',
            ]);
        if (! $h) {
            return null;
        }
        $scope = HaitScope::from((string) $h->scope);

        return new HaitIcdAudit(
            id: (int) $h->session_id,
            scope: $scope,
            hn: (string) $h->hn,
            // An A4 carries its AN in vn too; the vn is not the visit number there.
            vn: $scope === HaitScope::Opd ? $this->text($h->vn) : null,
            an: $scope === HaitScope::Ipd ? ($this->text($h->an) ?? $this->text($h->vn)) : null,
            patientName: (string) $h->pt_name,
            visitDate: (string) $this->date($h->visit_date),
            auditorId: (int) $h->auditor_id,
            departmentId: $this->int($h->dept_id),
            doctorId: $this->int($h->doctor_id),
            coderId: $this->int($h->coder_id),
            wardId: $this->int($h->ward_id),
            roundId: $this->int($h->round_id),
            icd: IcdAudit::stored($this->rows->read($id), (int) $h->total_codes, (int) $h->correct_codes, (float) $h->accuracy_percent),
            sessionUid: $this->int($h->session_uid),
            a3Id: $this->int($h->a3_id),
            recorderId: $this->int($h->recorder_id),
            createdAt: $h->created_at ? (string) $h->created_at : null,
            updatedAt: $h->updated_at ? (string) $h->updated_at : null,
            names: new HaitIcdNames($h->dept_name, $h->ward_name, $h->doctor_name, $h->auditor_name, $h->coder_name, $h->round_name, $h->recorder_name),
        );
    }

    public function save(HaitIcdAudit $audit): int
    {
        $now = now()->format('Y-m-d H:i:s');
        $ipd = $audit->scope === HaitScope::Ipd;
        $values = [
            'hn' => $audit->hn,
            'vn' => $ipd ? $audit->an : $audit->vn,
            'an' => $ipd ? $audit->an : null,
            'pt_name' => $audit->patientName,
            'visit_date' => $audit->visitDate,
            'auditor_id' => $audit->auditorId,
            'dept_id' => $audit->departmentId,
            'doctor_id' => $audit->doctorId,
            'coder_id' => $audit->coderId,
            'ward_id' => $ipd ? $audit->wardId : null,
            'round_id' => $audit->roundId,
            'total_codes' => $audit->icd?->totalCodes ?? 0,
            'correct_codes' => $audit->icd?->correctCodes ?? 0,
            'accuracy_percent' => $audit->icd?->accuracy ?? 0,
            'updated_at' => $now,
        ];
        if ($audit->id === null) {
            $id = (int) DB::table('audit_hait_icd_head')->insertGetId(
                [...$values, 'scope' => $audit->scope->value, 'recorder_id' => $audit->recorderId, 'created_at' => $now],
                'session_id',
            );
        } else {
            $id = $audit->id;
            DB::table('audit_hait_icd_head')->where('session_id', $id)->update($values);
        }
        $this->rows->write($id, $audit->icd->rows ?? []);

        return $id;
    }

    public function delete(int $id): void
    {
        $this->rows->delete($id);
        DB::table('audit_hait_icd_head')->where('session_id', $id)->delete();
    }

    public function vnTaken(string $vn, ?int $exceptId): bool
    {
        return $this->others(HaitScope::Opd, $exceptId)->where('vn', $vn)->exists();
    }

    public function visitTaken(string $hn, string $visitDate, ?int $exceptId): bool
    {
        return $this->others(HaitScope::Opd, $exceptId)->where('hn', $hn)->whereDate('visit_date', $visitDate)->exists();
    }

    public function anTaken(string $an, ?int $exceptId): bool
    {
        return $this->others(HaitScope::Ipd, $exceptId)->where('an', $an)->exists();
    }

    private function others(HaitScope $scope, ?int $exceptId): Builder
    {
        return DB::table('audit_hait_icd_head')->where('scope', $scope->value)
            ->when($exceptId !== null, fn (Builder $q) => $q->where('session_id', '<>', $exceptId));
    }

    private function int(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    private function text(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function date(mixed $value): ?string
    {
        return $value ? substr((string) $value, 0, 10) : null;
    }
}
