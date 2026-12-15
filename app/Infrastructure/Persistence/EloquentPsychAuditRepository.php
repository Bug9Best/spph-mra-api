<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Mra\AuditListFilter;
use App\Domain\Mra\AuditListPage;
use App\Domain\Mra\IpdTopic;
use App\Domain\Mra\PsychAudit;
use App\Domain\Mra\PsychAuditNames;
use App\Domain\Mra\PsychAuditRepository;
use App\Domain\Mra\PsychAuditSummary;
use App\Domain\Mra\PsychRehab;
use App\Domain\Mra\RehabRemark;
use App\Domain\Mra\RemarkCodec;
use App\Domain\Mra\ScoreSheet;
use App\Domain\Mra\TopicScore;
use App\Infrastructure\Persistence\Models\IpdTopicModel;
use App\Infrastructure\Persistence\Models\PsychAuditDetailModel;
use App\Infrastructure\Persistence\Models\PsychAuditHeadModel;
use App\Infrastructure\Persistence\Models\PsychRehabModel;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EloquentPsychAuditRepository implements PsychAuditRepository
{
    /** The auditor may be a doctor, a nurse or a Psych auditor: the legacy list takes the first table that has the id. */
    private const DOC_AUDITOR_NAME = 'COALESCE(da_doc.name, da_nur.name, da_ma.name)';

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

    public function find(int $id): ?PsychAudit
    {
        $h = $this->withNames(DB::table('audit_psych_head as h'))
            ->leftJoin('master_departments as d', 'd.id', '=', 'h.dept_id')
            ->leftJoin('master_wards as w', 'w.id', '=', 'h.ward_id')
            ->leftJoin('users as u2', 'u2.id', '=', 'h.updated_by')
            ->where('h.session_id', $id)
            ->first(['h.*', 'd.name as dept_name', 'w.name as ward_name', 'doc.name as doctor_name', 'mp.name_th as profession_name',
                DB::raw(self::DOC_AUDITOR_NAME.' as doc_auditor_name'), 'ma.name as co_auditor_name',
                'u.fullname as recorder_name', 'u2.fullname as updater_name']);
        if (! $h) {
            return null;
        }
        $alive = false;
        $scores = PsychAuditDetailModel::where('session_id', $id)->orderBy('topic_id')->get()->map(function (PsychAuditDetailModel $d) use (&$alive) {
            [$texts, $naColumns] = RemarkCodec::decode($d->remark);
            if ((int) $d->topic_id === PsychAudit::ALIVE_TOPIC && in_array(PsychAudit::ALIVE_TAG, $texts, true)) {
                $alive = true;
                $texts = array_values(array_diff($texts, [PsychAudit::ALIVE_TAG]));
            }

            return new TopicScore((int) $d->topic_id, (bool) $d->is_na, (bool) $d->is_missing, (bool) $d->is_no_record, $this->checked($d), $naColumns, $texts);
        })->all();
        if ($alive) {
            $scores = array_map(fn (TopicScore $s) => $s->topicId !== PsychAudit::ALIVE_TOPIC ? $s
                : new TopicScore($s->topicId, $s->na, $s->missing, $s->noRecord, $s->checked, [...$s->naColumns, PsychAudit::ALIVE_CRITERION], $s->remarks), $scores);
        }
        $findings = json_decode((string) $h->overall_findings, true);

        return new PsychAudit(
            id: (int) $h->session_id,
            an: (string) $h->an,
            hn: $h->hn,
            patientName: (string) $h->pt_name,
            departmentId: (int) $h->dept_id,
            wardId: (int) $h->ward_id,
            doctorId: $this->int($h->doctor_id),
            docAuditorId: $this->int($h->doc_auditor_id),
            professionId: (int) $h->profession_id,
            coAuditorId: $this->int($h->auditor_id),
            admitDate: $this->date($h->admit_date),
            dischargeDate: (string) $this->date($h->discharge_date),
            auditDate: $this->date($h->audit_date),
            alive: $alive,
            findings: is_array($findings) ? array_values(array_filter($findings, 'is_string')) : [],
            overallRemark: (string) $h->overall_remark,
            scores: $scores,
            rehab: $this->rehabRows($id),
            recorderId: $this->int($h->recorder_id),
            updatedBy: $this->int($h->updated_by),
            totalScore: (int) round((float) $h->total_score),
            totalFullScore: (int) $h->total_full_score,
            totalPercent: (float) $h->total_percent,
            createdAt: $h->created_at ? (string) $h->created_at : null,
            updatedAt: $h->updated_at ? (string) $h->updated_at : null,
            names: new PsychAuditNames($h->dept_name, $h->ward_name, $h->doctor_name, $h->doc_auditor_name, $h->profession_name,
                $h->co_auditor_name, $h->recorder_name, $h->updater_name),
        );
    }

    public function save(PsychAudit $audit): int
    {
        $now = now()->format('Y-m-d H:i:s');
        $head = $audit->id !== null
            ? PsychAuditHeadModel::findOrFail($audit->id)
            : new PsychAuditHeadModel(['recorder_id' => $audit->recorderId, 'created_by' => $audit->recorderId]);
        $head->fill([
            'an' => $audit->an,
            'hn' => $audit->hn,
            'pt_name' => $audit->patientName,
            'dept_id' => $audit->departmentId,
            'ward_id' => $audit->wardId,
            'doctor_id' => $audit->doctorId,
            'doc_auditor_id' => $audit->docAuditorId,
            'profession_id' => $audit->professionId,
            'auditor_id' => $audit->coAuditorId,
            'admit_date' => $audit->admitDate,
            'discharge_date' => $audit->dischargeDate,
            'audit_date' => $audit->auditDate,
            'total_score' => $audit->totalScore,
            'total_full_score' => $audit->totalFullScore,
            'total_percent' => $audit->totalPercent,
            'overall_findings' => json_encode(array_values($audit->findings), JSON_UNESCAPED_UNICODE),
            'overall_remark' => $audit->overallRemark === '' ? null : $audit->overallRemark,
            'updated_by' => $audit->updatedBy ?? $audit->recorderId,
            'updated_at' => $now,
        ]);
        $head->save();
        $id = (int) $head->session_id;

        $max = ScoreSheet::maxCriteria($this->topics());
        PsychAuditDetailModel::where('session_id', $id)->delete();
        foreach ($audit->scores as $score) {
            $criteria = $max[$score->topicId] ?? TopicScore::COLUMNS;
            $naColumns = $score->naColumns;
            $texts = $score->remarks;
            if ($score->topicId === PsychAudit::ALIVE_TOPIC && $audit->alive) {
                $naColumns = array_values(array_diff($naColumns, [PsychAudit::ALIVE_CRITERION]));
                $texts = [...$texts, PsychAudit::ALIVE_TAG];
            }
            PsychAuditDetailModel::create([
                'session_id' => $id,
                'an' => $audit->an,
                'topic_id' => $score->topicId,
                'is_na' => $score->na,
                'is_missing' => $score->missing,
                'is_no_record' => $score->noRecord,
                ...$this->columns($score->ticked($criteria)),
                'raw_score' => $audit->rawScore($score, $criteria),
                'max_score' => $score->fullScore($criteria),
                'remark' => RemarkCodec::encode($texts, $naColumns),
            ]);
        }

        PsychRehabModel::where('session_id', $id)->delete();
        foreach ($audit->rehab as $row) {
            PsychRehabModel::create([
                'session_id' => $id,
                'an' => $audit->an,
                'rehab_profession_id' => $row->professionId,
                'auditor_id' => $row->auditorId,
                'round_no' => $row->roundNo,
                'is_na' => $row->score->na,
                'is_missing' => $row->score->missing,
                'is_no_record' => $row->score->noRecord,
                ...$this->columns($row->score->ticked(PsychRehab::CRITERIA)),
                'raw_score' => $row->rawScore(),
                'max_score' => $row->fullScore(),
                'remark' => RehabRemark::encode($row->remark, $row->score->naColumns),
                'created_by' => $audit->updatedBy ?? $audit->recorderId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return $id;
    }

    public function delete(int $id): void
    {
        PsychRehabModel::where('session_id', $id)->delete();
        PsychAuditDetailModel::where('session_id', $id)->delete();
        PsychAuditHeadModel::whereKey($id)->delete();
    }

    public function anTaken(string $an, ?int $exceptId): bool
    {
        return PsychAuditHeadModel::where('an', $an)
            ->when($exceptId !== null, fn ($q) => $q->where('session_id', '<>', $exceptId))
            ->exists();
    }

    public function topics(): array
    {
        return IpdTopicModel::orderBy('topic_id')->get()
            ->map(fn (IpdTopicModel $t) => IpdTopic::fromMaster((int) $t->topic_id, $t->topic_name, (bool) $t->can_be_na))
            ->all();
    }

    /** @return list<PsychRehab> */
    private function rehabRows(int $id): array
    {
        return DB::table('audit_psych_rehab as r')
            ->leftJoin('master_professions as p', 'p.id', '=', 'r.rehab_profession_id')
            ->leftJoin('master_auditors as a', 'a.id', '=', 'r.auditor_id')
            ->where('r.session_id', $id)
            ->orderBy('r.rehab_profession_id')->orderBy('r.auditor_id')->orderBy('r.round_no')
            ->get(['r.*', 'p.name_th as profession_name', 'a.name as auditor_name'])
            ->map(function (object $r) {
                [$text, $naColumns] = RehabRemark::decode($r->remark);
                $score = new TopicScore(PsychAudit::REHAB_TOPIC, (bool) $r->is_na, (bool) $r->is_missing, (bool) $r->is_no_record,
                    $this->checked($r), $naColumns);

                return new PsychRehab((int) $r->rehab_profession_id, (int) $r->auditor_id, max(1, (int) $r->round_no), $score, $text,
                    $r->profession_name, $r->auditor_name);
            })
            ->all();
    }

    private function filtered(AuditListFilter $filter): Builder
    {
        return $this->withNames(DB::table('audit_psych_head as h'))
            ->when($filter->from !== null, fn (Builder $q) => $q->where('h.discharge_date', '>=', $filter->from))
            ->when($filter->to !== null, fn (Builder $q) => $q->where('h.discharge_date', '<=', $filter->to))
            ->when($filter->auditorId !== null, fn (Builder $q) => $q->where('h.doc_auditor_id', $filter->auditorId))
            ->when($filter->search !== null && $filter->search !== '', function (Builder $q) use ($filter) {
                $like = '%'.$filter->search.'%';
                $q->where(fn (Builder $w) => $w->where('h.an', 'like', $like)->orWhere('h.hn', 'like', $like)->orWhere('h.pt_name', 'like', $like));
            });
    }

    /** @return list<PsychAuditSummary> */
    private function summaries(Builder $query): array
    {
        $rows = $query->orderByDesc('h.created_at')->orderByDesc('h.session_id')
            ->get(['h.session_id', 'h.an', 'h.hn', 'h.pt_name', 'h.discharge_date', 'h.total_percent', 'h.created_at', 'h.recorder_id',
                'doc.name as doctor_name', DB::raw(self::DOC_AUDITOR_NAME.' as doc_auditor_name'), 'ma.name as co_auditor_name',
                'mp.name_th as profession_name', 'u.fullname as recorder_name']);
        $professions = DB::table('audit_psych_rehab as r')
            ->join('master_professions as p', 'p.id', '=', 'r.rehab_profession_id')
            ->whereIn('r.session_id', $rows->pluck('session_id'))
            ->distinct()
            ->get(['r.session_id', 'p.name_th'])
            ->sortBy('name_th')
            ->groupBy('session_id');

        return $rows->map(fn (object $r) => new PsychAuditSummary(
            (int) $r->session_id,
            (string) $r->an,
            $r->hn,
            $r->pt_name,
            $this->date($r->discharge_date),
            (float) $r->total_percent,
            $r->created_at ? (string) $r->created_at : null,
            $r->doctor_name,
            $r->doc_auditor_name ?? $r->co_auditor_name,
            $r->profession_name,
            $r->co_auditor_name,
            ($professions[$r->session_id] ?? collect())->pluck('name_th')->values()->all(),
            $r->recorder_name,
            $this->int($r->recorder_id),
        ))->all();
    }

    private function withNames(Builder $query): Builder
    {
        return $query
            ->leftJoin('users as u', 'u.id', '=', 'h.recorder_id')
            ->leftJoin('master_doctors as doc', 'doc.id', '=', 'h.doctor_id')
            ->leftJoin('master_professions as mp', 'mp.id', '=', 'h.profession_id')
            ->leftJoin('master_auditors as ma', 'ma.id', '=', 'h.auditor_id')
            ->leftJoin('master_doctors as da_doc', 'da_doc.id', '=', 'h.doc_auditor_id')
            ->leftJoin('master_nurses as da_nur', 'da_nur.id', '=', 'h.doc_auditor_id')
            ->leftJoin('master_auditors as da_ma', 'da_ma.id', '=', 'h.doc_auditor_id');
    }

    /** @return list<int> */
    private function checked(object $row): array
    {
        return array_values(array_filter(range(1, TopicScore::COLUMNS), fn (int $c) => (bool) $row->{"c$c"}));
    }

    /** @param  list<int>  $ticked  @return array<string, bool> */
    private function columns(array $ticked): array
    {
        $columns = [];
        foreach (range(1, TopicScore::COLUMNS) as $c) {
            $columns["c$c"] = in_array($c, $ticked, true);
        }

        return $columns;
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
