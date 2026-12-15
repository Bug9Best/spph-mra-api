<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Master\StaffMember;
use App\Domain\Mra\AuditListFilter;
use App\Domain\Mra\AuditListPage;
use App\Domain\Mra\IpdAudit;
use App\Domain\Mra\IpdAuditNames;
use App\Domain\Mra\IpdAuditRepository;
use App\Domain\Mra\IpdAuditSummary;
use App\Domain\Mra\IpdTopic;
use App\Domain\Mra\RemarkCodec;
use App\Domain\Mra\ScoreSheet;
use App\Domain\Mra\TopicScore;
use App\Infrastructure\Persistence\Models\IpdAuditDetailModel;
use App\Infrastructure\Persistence\Models\IpdAuditHeadModel;
use App\Infrastructure\Persistence\Models\IpdTopicModel;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EloquentIpdAuditRepository implements IpdAuditRepository
{
    /** The auditor id may be a doctor, a nurse or a coder: the legacy app takes the first table that has it. */
    private const AUDITOR_NAME = 'COALESCE(a_doc.name, a_nur.name, a_cod.name)';

    public function page(AuditListFilter $filter, int $page, int $perPage): AuditListPage
    {
        $query = $this->filtered($filter);
        $total = (clone $query)->count();
        $rows = $this->summaries($query->offset(($page - 1) * $perPage)->limit($perPage));

        return new AuditListPage($rows, $total);
    }

    public function export(AuditListFilter $filter): array
    {
        return $this->summaries($this->filtered($filter));
    }

    public function find(int $id): ?IpdAudit
    {
        $h = $this->withNames(DB::table('audit_ipd_head as h'))
            ->leftJoin('master_departments as d', 'd.id', '=', 'h.dept_id')
            ->leftJoin('users as u2', 'u2.id', '=', 'h.updated_by')
            ->where('h.session_id', $id)
            ->first(['h.*', 'd.name as dept_name', 'w.name as ward_name', 'doc.name as doctor_name',
                DB::raw(self::AUDITOR_NAME.' as auditor_name'), 'u.fullname as recorder_name', 'u2.fullname as updater_name']);
        if (! $h) {
            return null;
        }
        $scores = IpdAuditDetailModel::where('session_id', $id)->orderBy('topic_id')->get()->map(function (IpdAuditDetailModel $d) {
            [$texts, $naColumns] = RemarkCodec::decode($d->remark);
            $checked = array_values(array_filter(range(1, TopicScore::COLUMNS), fn (int $c) => (bool) $d->{"c$c"}));

            return new TopicScore((int) $d->topic_id, (bool) $d->is_na, (bool) $d->is_missing, (bool) $d->is_no_record, $checked, $naColumns, $texts);
        })->all();
        $findings = json_decode((string) $h->overall_findings, true);

        return new IpdAudit(
            id: (int) $h->session_id,
            an: (string) $h->an,
            hn: $h->hn,
            patientName: (string) $h->pt_name,
            departmentId: $this->int($h->dept_id),
            wardId: $this->int($h->ward_id),
            doctorId: $this->int($h->doctor_id),
            auditorId: $this->int($h->auditor_id),
            admitDate: $this->date($h->admit_date),
            dischargeDate: (string) $this->date($h->discharge_date),
            auditDate: $this->date($h->audit_date),
            findings: is_array($findings) ? array_values(array_filter($findings, 'is_string')) : [],
            otherText: (string) $h->overall_other_text,
            overallRemark: (string) $h->overall_remark,
            scores: $scores,
            recorderId: $this->int($h->recorder_id),
            updatedBy: $this->int($h->updated_by),
            totalScore: (int) round((float) $h->total_score),
            totalFullScore: (int) $h->total_full_score,
            totalPercent: (float) $h->total_percent,
            createdAt: $h->created_at ? (string) $h->created_at : null,
            updatedAt: $h->updated_at ? (string) $h->updated_at : null,
            names: new IpdAuditNames($h->dept_name, $h->ward_name, $h->doctor_name, $h->auditor_name, $h->recorder_name, $h->updater_name),
        );
    }

    public function save(IpdAudit $audit): int
    {
        $head = $audit->id !== null ? IpdAuditHeadModel::findOrFail($audit->id) : new IpdAuditHeadModel(['recorder_id' => $audit->recorderId]);
        $head->fill([
            'an' => $audit->an,
            'hn' => $audit->hn,
            'pt_name' => $audit->patientName,
            'dept_id' => $audit->departmentId,
            'ward_id' => $audit->wardId,
            'doctor_id' => $audit->doctorId,
            'auditor_id' => $audit->auditorId,
            'admit_date' => $audit->admitDate,
            'discharge_date' => $audit->dischargeDate,
            'audit_date' => $audit->auditDate,
            'total_score' => $audit->totalScore,
            'total_full_score' => $audit->totalFullScore,
            'total_percent' => $audit->totalPercent,
            'overall_findings' => json_encode(array_values($audit->findings), JSON_UNESCAPED_UNICODE),
            'overall_other_text' => $audit->otherText,
            'overall_remark' => $audit->overallRemark,
        ]);
        if ($audit->id !== null) {
            $head->fill(['updated_at' => now()->format('Y-m-d H:i:s'), 'updated_by' => $audit->updatedBy]);
        }
        $head->save();
        $id = (int) $head->session_id;

        $max = ScoreSheet::maxCriteria($this->topics());
        IpdAuditDetailModel::where('session_id', $id)->delete();
        foreach ($audit->scores as $score) {
            $criteria = $max[$score->topicId] ?? TopicScore::COLUMNS;
            $ticked = $score->ticked($criteria);
            $row = [
                'session_id' => $id,
                'an' => $audit->an,
                'topic_id' => $score->topicId,
                'is_na' => $score->na,
                'is_missing' => $score->missing,
                'is_no_record' => $score->noRecord,
                'raw_score' => $score->rawScore($criteria),
                'max_score' => $score->fullScore($criteria),
                'remark' => RemarkCodec::encode($score->remarks, $score->naColumns),
            ];
            foreach (range(1, TopicScore::COLUMNS) as $c) {
                $row["c$c"] = in_array($c, $ticked, true);
            }
            IpdAuditDetailModel::create($row);
        }

        return $id;
    }

    /** Deletes the score rows too: the foreign key cascades on MySQL, but not every connection enforces it. */
    public function delete(int $id): void
    {
        IpdAuditDetailModel::where('session_id', $id)->delete();
        IpdAuditHeadModel::whereKey($id)->delete();
    }

    public function anTaken(string $an, ?int $exceptId): bool
    {
        return IpdAuditHeadModel::where('an', $an)
            ->when($exceptId !== null, fn ($q) => $q->where('session_id', '<>', $exceptId))
            ->exists();
    }

    public function auditorsInUse(): array
    {
        return $this->withNames(DB::table('audit_ipd_head as h'))
            ->whereNotNull('h.auditor_id')
            ->distinct()
            ->get(['h.auditor_id', DB::raw(self::AUDITOR_NAME.' as auditor_name')])
            ->filter(fn (object $r) => (string) $r->auditor_name !== '')
            ->sortBy('auditor_name')
            ->map(fn (object $r) => new StaffMember((int) $r->auditor_id, $r->auditor_name))
            ->values()
            ->all();
    }

    public function topics(): array
    {
        return IpdTopicModel::orderBy('topic_id')->get()
            ->map(fn (IpdTopicModel $t) => IpdTopic::fromMaster((int) $t->topic_id, $t->topic_name, (bool) $t->can_be_na))
            ->all();
    }

    private function filtered(AuditListFilter $filter): Builder
    {
        return $this->withNames(DB::table('audit_ipd_head as h'))
            ->when($filter->from !== null && $filter->to !== null, fn (Builder $q) => $q->whereBetween('h.discharge_date', [$filter->from, $filter->to]))
            ->when($filter->auditorId !== null, fn (Builder $q) => $q->where('h.auditor_id', $filter->auditorId))
            ->when($filter->search !== null && $filter->search !== '', function (Builder $q) use ($filter) {
                $like = '%'.$filter->search.'%';
                $q->where(fn (Builder $w) => $w->where('h.an', 'like', $like)->orWhere('h.hn', 'like', $like)->orWhere('h.pt_name', 'like', $like));
            });
    }

    /** @return list<IpdAuditSummary> */
    private function summaries(Builder $query): array
    {
        return $query->orderByDesc('h.discharge_date')->orderByDesc('h.created_at')->orderByDesc('h.session_id')
            ->get(['h.session_id', 'h.an', 'h.hn', 'h.pt_name', 'h.discharge_date', 'h.total_percent', 'h.created_at',
                'w.name as ward_name', 'u.fullname as recorder_name', 'doc.name as doctor_name', DB::raw(self::AUDITOR_NAME.' as auditor_name')])
            ->map(fn (object $r) => new IpdAuditSummary(
                (int) $r->session_id,
                (string) $r->an,
                $r->hn,
                $r->pt_name,
                $this->date($r->discharge_date),
                (float) $r->total_percent,
                $r->created_at ? (string) $r->created_at : null,
                $r->ward_name,
                $r->doctor_name,
                $r->auditor_name,
                $r->recorder_name,
            ))
            ->all();
    }

    private function withNames(Builder $query): Builder
    {
        return $query
            ->leftJoin('master_wards as w', 'w.id', '=', 'h.ward_id')
            ->leftJoin('users as u', 'u.id', '=', 'h.recorder_id')
            ->leftJoin('master_doctors as doc', 'doc.id', '=', 'h.doctor_id')
            ->leftJoin('master_doctors as a_doc', 'a_doc.id', '=', 'h.auditor_id')
            ->leftJoin('master_nurses as a_nur', 'a_nur.id', '=', 'h.auditor_id')
            ->leftJoin('master_coders as a_cod', 'a_cod.id', '=', 'h.auditor_id');
    }

    private function int(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    /** Dates come back as YYYY-MM-DD, whatever the driver adds. */
    private function date(mixed $value): ?string
    {
        return $value ? substr((string) $value, 0, 10) : null;
    }
}
