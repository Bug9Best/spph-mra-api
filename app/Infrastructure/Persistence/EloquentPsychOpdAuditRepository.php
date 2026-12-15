<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Mra\AuditListFilter;
use App\Domain\Mra\AuditListPage;
use App\Domain\Mra\OpdAuditNames;
use App\Domain\Mra\OpdTopic;
use App\Domain\Mra\PsychOpdAudit;
use App\Domain\Mra\PsychOpdAuditRepository;
use App\Domain\Mra\PsychOpdAuditSummary;
use App\Domain\Mra\PsychRehab;
use App\Domain\Mra\RehabRemark;
use App\Domain\Mra\RemarkCodec;
use App\Domain\Mra\ScoreSheet;
use App\Domain\Mra\TopicScore;
use App\Infrastructure\Persistence\Models\PsychOpdAuditDetailModel;
use App\Infrastructure\Persistence\Models\PsychOpdAuditHeadModel;
use App\Infrastructure\Persistence\Models\PsychOpdRehabModel;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EloquentPsychOpdAuditRepository implements PsychOpdAuditRepository
{
    /**
     * The auditor id may be a doctor, a nurse or a coder, as the form offers, taking the first table that has it.
     * Some older rows hold a Psych auditor's id instead, which no staff list has: their name comes last.
     */
    private const AUDITOR_NAME = 'COALESCE(a_doc.name, a_nur.name, a_cod.name, a_ma.name)';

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

    public function find(int $id): ?PsychOpdAudit
    {
        $h = $this->withNames(DB::table('audit_psych_opd_head as h'))
            ->leftJoin('users as u2', 'u2.id', '=', 'h.updated_by')
            ->where('h.session_id', $id)
            ->first(['h.*', 'd.name as dept_name', 'doc.name as doctor_name',
                DB::raw(self::AUDITOR_NAME.' as auditor_name'), 'u.fullname as recorder_name', 'u2.fullname as updater_name']);
        if (! $h) {
            return null;
        }
        $scores = PsychOpdAuditDetailModel::where('session_id', $id)->orderBy('topic_id')->get()->map(function (PsychOpdAuditDetailModel $d) {
            [$texts, $naColumns] = RemarkCodec::decode($d->remark);

            return new TopicScore((int) $d->topic_id, (bool) $d->is_na, (bool) $d->is_missing, (bool) $d->is_no_record, $this->checked($d), $naColumns, $texts);
        })->all();
        $findings = json_decode((string) $h->overall_findings, true);

        return new PsychOpdAudit(
            id: (int) $h->session_id,
            vn: (string) $h->vn,
            hn: (string) $h->hn,
            patientName: (string) $h->pt_name,
            visitDate: (string) $this->date($h->visit_date),
            visitTime: $this->visitTime($h->visit_time),
            departmentId: $this->int($h->dept_id),
            doctorId: $this->int($h->doctor_id),
            auditorId: $this->int($h->auditor_id),
            auditDate: $this->date($h->audit_date),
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
            names: new OpdAuditNames($h->dept_name, $h->doctor_name, $h->auditor_name, $h->recorder_name, $h->updater_name),
        );
    }

    public function save(PsychOpdAudit $audit): int
    {
        $head = $audit->id !== null
            ? PsychOpdAuditHeadModel::findOrFail($audit->id)
            : new PsychOpdAuditHeadModel(['recorder_id' => $audit->recorderId, 'created_by' => $audit->recorderId]);
        $head->fill([
            'vn' => $audit->vn,
            'hn' => $audit->hn,
            'pt_name' => $audit->patientName,
            'visit_date' => $audit->visitDate,
            'visit_time' => $audit->visitTime,
            'dept_id' => $audit->departmentId,
            'doctor_id' => $audit->doctorId,
            'auditor_id' => $audit->auditorId,
            'audit_date' => $audit->auditDate,
            'total_score' => $audit->totalScore,
            'total_full_score' => $audit->totalFullScore,
            'total_percent' => $audit->totalPercent,
            'overall_findings' => json_encode(array_values($audit->findings), JSON_UNESCAPED_UNICODE),
            'overall_remark' => $audit->overallRemark,
        ]);
        if ($audit->id !== null) {
            $head->fill(['updated_at' => now()->format('Y-m-d H:i:s'), 'updated_by' => $audit->updatedBy]);
        }
        $head->save();
        $id = (int) $head->session_id;

        $max = ScoreSheet::maxCriteria($this->topics());
        PsychOpdAuditDetailModel::where('session_id', $id)->delete();
        foreach ($audit->scores as $score) {
            $criteria = $max[$score->topicId] ?? PsychRehab::OPD_CRITERIA;
            $raw = $audit->rawScore($score, $criteria);
            // The legacy form ticked the first boxes of topic 10 up to its rehab average.
            $ticked = $score->topicId === PsychOpdAudit::REHAB_TOPIC ? range(1, $raw) : $score->ticked($criteria);
            PsychOpdAuditDetailModel::create([
                'session_id' => $id,
                'topic_id' => $score->topicId,
                'is_na' => $score->na,
                'is_missing' => $score->missing,
                'is_no_record' => $score->noRecord,
                ...$this->columns($raw > 0 ? $ticked : []),
                'raw_score' => $raw,
                'max_score' => $score->fullScore($criteria),
                'remark' => RemarkCodec::encode($score->remarks, $score->naColumns),
            ]);
        }

        PsychOpdRehabModel::where('session_id', $id)->delete();
        foreach ($audit->rehab as $row) {
            PsychOpdRehabModel::create([
                'session_id' => $id,
                'rehab_profession_id' => $row->professionId,
                'auditor_id' => $row->auditorId,
                'round_no' => $row->roundNo,
                'is_na' => $row->score->na,
                'is_missing' => $row->score->missing,
                'is_no_record' => $row->score->noRecord,
                ...$this->columns($row->score->ticked(PsychRehab::OPD_CRITERIA)),
                'score' => $row->rawScore(),
                'max_score' => $row->fullScore(),
                'remark' => RehabRemark::encode($row->remark, $row->score->naColumns),
            ]);
        }

        return $id;
    }

    public function delete(int $id): void
    {
        PsychOpdRehabModel::where('session_id', $id)->delete();
        PsychOpdAuditDetailModel::where('session_id', $id)->delete();
        PsychOpdAuditHeadModel::whereKey($id)->delete();
    }

    public function vnTaken(string $vn, ?int $exceptId): bool
    {
        return PsychOpdAuditHeadModel::where('vn', $vn)
            ->when($exceptId !== null, fn ($q) => $q->where('session_id', '<>', $exceptId))
            ->exists();
    }

    public function visitTaken(string $hn, string $visitDate, ?int $exceptId): bool
    {
        return PsychOpdAuditHeadModel::where('hn', $hn)->whereDate('visit_date', $visitDate)
            ->when($exceptId !== null, fn ($q) => $q->where('session_id', '<>', $exceptId))
            ->exists();
    }

    public function topics(): array
    {
        return DB::table('audit_psych_opd_topic_master')->orderBy('topic_id')->get()
            ->map(fn (object $t) => new OpdTopic((int) $t->topic_id, (string) $t->topic_name, (int) $t->max_criteria, (bool) $t->can_be_na))
            ->all();
    }

    /** @return list<PsychRehab> */
    private function rehabRows(int $id): array
    {
        return DB::table('audit_psych_opd_rehab as r')
            ->leftJoin('master_professions as p', 'p.id', '=', 'r.rehab_profession_id')
            ->leftJoin('master_auditors as a', 'a.id', '=', 'r.auditor_id')
            ->where('r.session_id', $id)
            ->orderBy('r.id')
            ->get(['r.*', 'p.name_th as profession_name', 'a.name as auditor_name'])
            ->map(function (object $r) {
                [$text, $naColumns] = RehabRemark::decode($r->remark);
                // Legacy rows may have c8 / c9 set; OPD rehab has 7 criteria.
                $checked = array_values(array_filter($this->checked($r), fn (int $c) => $c <= PsychRehab::OPD_CRITERIA));
                $score = new TopicScore(PsychOpdAudit::REHAB_TOPIC, (bool) $r->is_na, (bool) $r->is_missing, (bool) $r->is_no_record, $checked, $naColumns);

                return new PsychRehab((int) $r->rehab_profession_id, $this->int($r->auditor_id), max(1, (int) $r->round_no), $score, $text,
                    $r->profession_name, $r->auditor_name, PsychRehab::OPD_CRITERIA);
            })
            ->all();
    }

    private function filtered(AuditListFilter $filter): Builder
    {
        return $this->withNames(DB::table('audit_psych_opd_head as h'))
            ->when($filter->from !== null, fn (Builder $q) => $q->where('h.visit_date', '>=', $filter->from))
            ->when($filter->to !== null, fn (Builder $q) => $q->where('h.visit_date', '<=', $filter->to))
            ->when($filter->auditorId !== null, fn (Builder $q) => $q->where('h.auditor_id', $filter->auditorId))
            ->when($filter->search !== null && $filter->search !== '', function (Builder $q) use ($filter) {
                $like = '%'.$filter->search.'%';
                $q->where(fn (Builder $w) => $w->where('h.vn', 'like', $like)->orWhere('h.hn', 'like', $like)->orWhere('h.pt_name', 'like', $like));
            });
    }

    /** @return list<PsychOpdAuditSummary> */
    private function summaries(Builder $query): array
    {
        $rows = $query->orderByDesc('h.created_at')->orderByDesc('h.session_id')
            ->get(['h.session_id', 'h.vn', 'h.hn', 'h.pt_name', 'h.visit_date', 'h.total_percent', 'h.created_at',
                'd.name as dept_name', 'doc.name as doctor_name', DB::raw(self::AUDITOR_NAME.' as auditor_name'), 'u.fullname as recorder_name']);
        $professions = DB::table('audit_psych_opd_rehab as r')
            ->join('master_professions as p', 'p.id', '=', 'r.rehab_profession_id')
            ->whereIn('r.session_id', $rows->pluck('session_id'))
            ->distinct()
            ->get(['r.session_id', 'p.name_th'])
            ->sortBy('name_th')
            ->groupBy('session_id');

        return $rows->map(fn (object $r) => new PsychOpdAuditSummary(
            (int) $r->session_id,
            (string) $r->vn,
            $r->hn,
            $r->pt_name,
            $this->date($r->visit_date),
            (float) $r->total_percent,
            $r->created_at ? (string) $r->created_at : null,
            $r->dept_name,
            $r->doctor_name,
            $r->auditor_name,
            ($professions[$r->session_id] ?? collect())->pluck('name_th')->values()->all(),
            $r->recorder_name,
        ))->all();
    }

    private function withNames(Builder $query): Builder
    {
        return $query
            ->leftJoin('master_departments as d', 'd.id', '=', 'h.dept_id')
            ->leftJoin('users as u', 'u.id', '=', 'h.recorder_id')
            ->leftJoin('master_doctors as doc', 'doc.id', '=', 'h.doctor_id')
            ->leftJoin('master_doctors as a_doc', 'a_doc.id', '=', 'h.auditor_id')
            ->leftJoin('master_nurses as a_nur', 'a_nur.id', '=', 'h.auditor_id')
            ->leftJoin('master_coders as a_cod', 'a_cod.id', '=', 'h.auditor_id')
            ->leftJoin('master_auditors as a_ma', 'a_ma.id', '=', 'h.auditor_id');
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

    /** The visit time as hours:minutes; legacy rows may hold the bare digits, e.g. "1200". */
    private function visitTime(mixed $time): ?string
    {
        $time = trim((string) $time);
        if ($time === '') {
            return null;
        }

        if (preg_match('/^\d{3,4}$/', $time) !== 1) {
            return $time;
        }
        $digits = str_pad($time, 4, '0', STR_PAD_LEFT);

        return substr($digits, 0, 2).':'.substr($digits, 2);
    }
}
