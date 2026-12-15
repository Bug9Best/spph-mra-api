<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Hait\HaitOpdNames;
use App\Domain\Hait\HaitOpdRepository;
use App\Domain\Hait\HaitOpdVisit;
use App\Domain\Hait\HaitOpdVisitSummary;
use App\Domain\Hait\HaitRound;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\HaitTopic;
use App\Domain\Hait\HaitVisitFilter;
use App\Domain\Hait\IcdAudit;
use App\Domain\Hait\RecordQuality;
use App\Domain\Mra\AuditListPage;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EloquentHaitOpdRepository implements HaitOpdRepository
{
    public function __construct(
        private HaitIcdRows $icdRows,
        private HaitScoreRows $scoreRows,
    ) {}

    public function page(HaitVisitFilter $filter, int $page, int $perPage): AuditListPage
    {
        $query = $this->filtered($filter);
        $total = (clone $query)->count();

        return new AuditListPage($this->summaries($query->offset(($page - 1) * $perPage)->limit($perPage)), $total);
    }

    public function export(HaitVisitFilter $filter): array
    {
        return $this->summaries($this->filtered($filter));
    }

    public function find(int $id): ?HaitOpdVisit
    {
        $s = DB::table('audit_hait_session as s')
            ->leftJoin('audit_hait_opd_head as oh', 'oh.session_uid', '=', 's.session_uid')
            ->leftJoin('audit_hait_icd_head as ih', 'ih.session_uid', '=', 's.session_uid')
            ->leftJoin('master_departments as d', 'd.id', '=', 's.dept_id')
            ->leftJoin('master_doctors as doc', 'doc.id', '=', 's.doctor_id')
            ->leftJoin('master_doctors as a_doc', 'a_doc.id', '=', 's.auditor_id')
            ->leftJoin('master_nurses as a_nur', 'a_nur.id', '=', 's.auditor_id')
            ->leftJoin('master_coders as cod', 'cod.id', '=', 'ih.coder_id')
            ->leftJoin('hait_rounds as r', 'r.id', '=', 's.round_id')
            ->leftJoin('users as u', 'u.id', '=', 's.created_by')
            ->leftJoin('users as u2', 'u2.id', '=', 's.updated_by')
            ->where('s.session_uid', $id)
            ->first([
                's.*', 'oh.session_id as a1_id', 'oh.audit_date', 'oh.audit_time', 'oh.total_score', 'oh.total_full_score', 'oh.total_percent',
                'ih.session_id as icd_id', 'ih.coder_id', 'ih.total_codes', 'ih.correct_codes', 'ih.accuracy_percent',
                'd.name as dept_name', 'doc.name as doctor_name', DB::raw('COALESCE(a_doc.name, a_nur.name) as auditor_name'),
                'cod.name as coder_name', 'r.name as round_name', 'u.fullname as recorder_name', 'u2.fullname as updater_name',
            ]);
        if (! $s) {
            return null;
        }

        return new HaitOpdVisit(
            id: (int) $s->session_uid,
            hn: (string) $s->hn,
            vn: $s->vn !== null && $s->vn !== '' ? (string) $s->vn : null,
            patientName: (string) $s->pt_name,
            visitDate: (string) $this->date($s->visit_date),
            visitTime: $this->time($s->visit_time),
            auditorId: (int) $s->auditor_id,
            departmentId: $this->int($s->dept_id),
            doctorId: $this->int($s->doctor_id),
            coderId: $this->int($s->coder_id),
            roundId: $this->int($s->round_id),
            auditDate: $this->date($s->audit_date),
            auditTime: $this->time($s->audit_time),
            a1: $s->a1_id !== null ? RecordQuality::stored($this->scoreRows->read('audit_hait_opd_detail', (int) $s->a1_id), (int) round((float) $s->total_score), (int) $s->total_full_score, (float) $s->total_percent) : null,
            icd: $s->icd_id !== null ? IcdAudit::stored($this->icdRows->read((int) $s->icd_id), (int) $s->total_codes, (int) $s->correct_codes, (float) $s->accuracy_percent) : null,
            a1Id: $this->int($s->a1_id),
            icdId: $this->int($s->icd_id),
            recorderId: $this->int($s->created_by),
            updatedBy: $this->int($s->updated_by),
            createdAt: $s->created_at ? (string) $s->created_at : null,
            updatedAt: $s->updated_at ? (string) $s->updated_at : null,
            names: new HaitOpdNames($s->dept_name, $s->doctor_name, $s->auditor_name, $s->coder_name, $s->round_name, $s->recorder_name, $s->updater_name),
        );
    }

    public function save(HaitOpdVisit $visit): int
    {
        $now = now()->format('Y-m-d H:i:s');
        $header = [
            'hn' => $visit->hn,
            'vn' => $visit->vn,
            'pt_name' => $visit->patientName,
            'visit_date' => $visit->visitDate,
            'dept_id' => $visit->departmentId,
            'doctor_id' => $visit->doctorId,
            'round_id' => $visit->roundId,
            'auditor_id' => $visit->auditorId,
        ];
        if ($visit->id === null) {
            $id = (int) DB::table('audit_hait_session')->insertGetId(
                [...$header, 'visit_time' => $visit->visitTime, 'created_by' => $visit->recorderId, 'created_at' => $now, 'updated_at' => $now],
                'session_uid',
            );
        } else {
            $id = $visit->id;
            DB::table('audit_hait_session')->where('session_uid', $id)
                ->update([...$header, 'visit_time' => $visit->visitTime, 'updated_by' => $visit->updatedBy, 'updated_at' => $now]);
        }

        $a1Header = [...$header, 'session_uid' => $id, 'visit_time' => $visit->visitTime, 'audit_date' => $visit->auditDate, 'audit_time' => $visit->auditTime];
        if ($visit->a1 !== null) {
            $totals = ['total_score' => $visit->a1->totalScore, 'total_full_score' => $visit->a1->totalFullScore, 'total_percent' => $visit->a1->totalPercent];
            $visit->a1Id = $this->upsertHead('audit_hait_opd_head', $visit->a1Id, [...$a1Header, ...$totals],
                ['recorder_id' => $visit->recorderId, 'created_at' => $now], ['updated_by' => $visit->updatedBy], $now);
            $this->scoreRows->write('audit_hait_opd_detail', $visit->a1Id, $visit->a1->scores);
        } elseif ($visit->a1Id !== null) {
            DB::table('audit_hait_opd_head')->where('session_id', $visit->a1Id)->update([...$a1Header, 'updated_by' => $visit->updatedBy, 'updated_at' => $now]);
        }

        $icdHeader = [...$header, 'session_uid' => $id, 'coder_id' => $visit->coderId, 'scope' => HaitScope::Opd->value];
        if ($visit->icd !== null) {
            $totals = ['total_codes' => $visit->icd->totalCodes, 'correct_codes' => $visit->icd->correctCodes, 'accuracy_percent' => $visit->icd->accuracy];
            $visit->icdId = $this->upsertHead('audit_hait_icd_head', $visit->icdId, [...$icdHeader, ...$totals],
                ['recorder_id' => $visit->recorderId, 'created_at' => $now], [], $now);
            $this->icdRows->write($visit->icdId, $visit->icd->rows);
        } elseif ($visit->icdId !== null) {
            DB::table('audit_hait_icd_head')->where('session_id', $visit->icdId)->update([...$icdHeader, 'updated_at' => $now]);
        }

        return $id;
    }

    public function delete(int $id): void
    {
        foreach (['audit_hait_opd_head' => 'audit_hait_opd_detail', 'audit_hait_icd_head' => 'audit_hait_icd_detail'] as $head => $detail) {
            $heads = DB::table($head)->where('session_uid', $id)->pluck('session_id');
            DB::table($detail)->whereIn('session_id', $heads)->delete();
            DB::table($head)->whereIn('session_id', $heads)->delete();
        }
        DB::table('audit_hait_session')->where('session_uid', $id)->delete();
    }

    public function vnTaken(string $vn, ?int $exceptId): bool
    {
        return DB::table('audit_hait_session')->where('vn', $vn)
            ->when($exceptId !== null, fn (Builder $q) => $q->where('session_uid', '<>', $exceptId))
            ->exists();
    }

    public function visitTaken(string $hn, string $visitDate, ?int $exceptId): bool
    {
        return DB::table('audit_hait_session')->where('hn', $hn)->whereDate('visit_date', $visitDate)
            ->when($exceptId !== null, fn (Builder $q) => $q->where('session_uid', '<>', $exceptId))
            ->exists();
    }

    public function topics(HaitScope $scope): array
    {
        return DB::table('hait_topic_master')->where('scope', $scope->value)->orderBy('display_order')->orderBy('topic_id')->get()
            ->map(function (object $t) {
                $rubric = json_decode((string) $t->rubric_json, true);
                $rubric = is_array($rubric) ? array_map('strval', $rubric) : [];
                ksort($rubric);

                return new HaitTopic((int) $t->topic_id, (string) $t->code, (string) $t->name, (int) $t->min_score, (int) $t->max_score, (bool) $t->can_na, $rubric);
            })
            ->all();
    }

    public function remarks(): array
    {
        $out = [];
        foreach (DB::table('master_hait_remarks')->orderBy('topic_id')->orderBy('display_order')->orderBy('id')->get() as $r) {
            $text = trim((string) $r->remark_text);
            // The master has a few exact duplicates; offer each text once.
            if ($text !== '' && ! in_array($text, $out[(int) $r->topic_id] ?? [], true)) {
                $out[(int) $r->topic_id][] = $text;
            }
        }

        return $out;
    }

    public function errorReasons(): array
    {
        $out = [];
        foreach (DB::table('hait_error_reasons')->orderBy('assessment_code')->orderBy('display_order')->get() as $r) {
            $out[(string) $r->assessment_code][] = ['code' => (string) $r->code, 'text' => (string) $r->reason_text];
        }

        return $out;
    }

    public function rounds(HaitScope $scope, ?int $keepId = null): array
    {
        return DB::table('hait_rounds')->where('scope', $scope->value)
            ->where(fn (Builder $q) => $q->where('status', 'open')->when($keepId !== null, fn (Builder $w) => $w->orWhere('id', $keepId)))
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->get()
            ->map(fn (object $r) => $this->toRound($r))
            ->all();
    }

    public function round(int $id): ?HaitRound
    {
        $r = DB::table('hait_rounds')->where('id', $id)->first();

        return $r ? $this->toRound($r) : null;
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $onCreate
     * @param  array<string, mixed>  $onUpdate
     */
    private function upsertHead(string $table, ?int $headId, array $values, array $onCreate, array $onUpdate, string $now): int
    {
        if ($headId === null) {
            return (int) DB::table($table)->insertGetId([...$values, ...$onCreate, 'updated_at' => $now], 'session_id');
        }
        DB::table($table)->where('session_id', $headId)->update([...$values, ...$onUpdate, 'updated_at' => $now]);

        return $headId;
    }

    private function toRound(object $r): HaitRound
    {
        return new HaitRound((int) $r->id, (string) $r->name, HaitScope::from((string) $r->scope), (string) $this->date($r->period_start), (string) $this->date($r->period_end), (string) $r->status);
    }

    private function filtered(HaitVisitFilter $filter): Builder
    {
        return DB::table('audit_hait_session as s')
            ->leftJoin('audit_hait_opd_head as oh', 'oh.session_uid', '=', 's.session_uid')
            ->leftJoin('audit_hait_icd_head as ih', 'ih.session_uid', '=', 's.session_uid')
            ->when($filter->from !== null, fn (Builder $q) => $q->where('s.visit_date', '>=', $filter->from))
            ->when($filter->to !== null, fn (Builder $q) => $q->where('s.visit_date', '<=', $filter->to))
            ->when($filter->withA1, fn (Builder $q) => $q->whereNotNull('oh.session_id'))
            ->when($filter->withIcd, fn (Builder $q) => $q->whereNotNull('ih.session_id'))
            ->when($filter->search !== null && $filter->search !== '', function (Builder $q) use ($filter) {
                $like = '%'.$filter->search.'%';
                $q->where(fn (Builder $w) => $w->where('s.hn', 'like', $like)->orWhere('s.vn', 'like', $like)->orWhere('s.pt_name', 'like', $like));
            });
    }

    /** @return list<HaitOpdVisitSummary> */
    private function summaries(Builder $query): array
    {
        $rows = $query
            ->leftJoin('master_departments as d', 'd.id', '=', 's.dept_id')
            ->leftJoin('master_doctors as doc', 'doc.id', '=', 's.doctor_id')
            ->leftJoin('hait_rounds as r', 'r.id', '=', 's.round_id')
            ->leftJoin('users as u', 'u.id', '=', 's.created_by')
            ->orderByDesc('s.updated_at')->orderByDesc('s.session_uid')
            ->get([
                's.session_uid', 's.hn', 's.vn', 's.pt_name', 's.visit_date', 's.visit_time', 's.updated_at',
                'd.name as dept_name', 'doc.name as doctor_name', 'r.name as round_name', 'u.fullname as recorder_name',
                'oh.session_id as a1_id', 'oh.total_score', 'oh.total_full_score', 'oh.total_percent',
                'ih.session_id as icd_id', 'ih.total_codes', 'ih.correct_codes', 'ih.accuracy_percent',
            ]);
        $principal = $this->icdRows->principals($rows->pluck('icd_id')->map(fn ($id) => (int) $id));

        return $rows->map(function (object $r) use ($principal) {
            $pdx = $r->icd_id !== null ? ($principal[(int) $r->icd_id] ?? null) : null;

            return new HaitOpdVisitSummary(
                (int) $r->session_uid,
                (string) $r->hn,
                $r->vn,
                $r->pt_name,
                $this->date($r->visit_date),
                $this->time($r->visit_time),
                $r->dept_name,
                $r->doctor_name,
                $r->round_name,
                $r->recorder_name,
                $r->updated_at ? (string) $r->updated_at : null,
                $this->int($r->a1_id),
                $r->a1_id !== null ? (float) $r->total_score : null,
                $r->a1_id !== null ? (int) $r->total_full_score : null,
                $r->a1_id !== null ? (float) $r->total_percent : null,
                $this->int($r->icd_id),
                $r->icd_id !== null ? (int) $r->total_codes : null,
                $r->icd_id !== null ? (int) $r->correct_codes : null,
                $r->icd_id !== null ? (float) $r->accuracy_percent : null,
                $pdx['code'] ?? null,
                $pdx['assessment'] ?? null,
            );
        })->all();
    }

    private function int(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    private function date(mixed $value): ?string
    {
        return $value ? substr((string) $value, 0, 10) : null;
    }

    /** Times come back as hours:minutes. */
    private function time(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : substr($value, 0, 5);
    }
}
