<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Hait\HaitScope;
use App\Domain\Hait\IcdType;
use App\Domain\Hait\Review\HaitReviewCase;
use App\Domain\Hait\Review\HaitReviewRepository;
use App\Domain\Hait\Review\HaitReviewRow;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EloquentHaitReviewRepository implements HaitReviewRepository
{
    public function reviewers(): array
    {
        return DB::table('master_auditors')->where('is_active', 1)->orderBy('id')
            ->pluck('name', 'id')
            ->mapWithKeys(fn ($name, $id) => [(int) $id => (string) $name])
            ->all();
    }

    public function rounds(HaitScope $scope): array
    {
        return DB::table('hait_rounds')->where('scope', $scope->value)->orderByDesc('id')
            ->get(['id', 'name'])
            ->map(fn (object $r) => ['id' => (int) $r->id, 'name' => (string) $r->name])
            ->all();
    }

    public function defaultRound(HaitScope $scope): ?int
    {
        $reviewed = DB::table('hait_review_case as c')->join('hait_rounds as r', 'r.id', '=', 'c.round_id')
            ->where('r.scope', $scope->value)->max('c.round_id');
        if ($reviewed !== null) {
            return (int) $reviewed;
        }
        $newest = DB::table('hait_rounds')->where('scope', $scope->value)->max('id');

        return $newest !== null ? (int) $newest : null;
    }

    public function roundScope(int $roundId): ?HaitScope
    {
        $scope = DB::table('hait_rounds')->where('id', $roundId)->value('scope');

        return $scope !== null ? HaitScope::tryFrom((string) $scope) : null;
    }

    public function auditedHeads(int $roundId, HaitScope $scope): array
    {
        return $this->auditedHeadQuery($roundId, $scope)->orderBy('h.session_id')
            ->pluck('h.auditor_id', 'h.session_id')
            ->mapWithKeys(fn ($auditor, $id) => [(int) $id => (int) $auditor])
            ->all();
    }

    public function casesOfRound(int $roundId): array
    {
        return $this->cases()->where('c.round_id', $roundId)->orderBy('c.id')->get()
            ->map(fn (object $c) => $this->toCase($c))
            ->all();
    }

    public function waiting(): array
    {
        return $this->cases()->where('c.status', 'assigned')->orderBy('c.id')->get()
            ->map(fn (object $c) => $this->toCase($c))
            ->all();
    }

    public function find(int $id): ?HaitReviewCase
    {
        $c = $this->cases()->where('c.id', $id)->first();

        return $c ? $this->toCase($c) : null;
    }

    public function addCases(int $roundId, array $assignments, int $assignedBy, string $assignedAt): void
    {
        $rows = array_map(fn (array $a) => [
            'icd_head_id' => $a[0],
            'round_id' => $roundId,
            'reviewer_id' => $a[1],
            'status' => 'assigned',
            'assigned_by' => $assignedBy,
            'assigned_at' => $assignedAt,
        ], $assignments);
        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('hait_review_case')->insert($chunk);
        }
    }

    public function clearWaiting(int $roundId): void
    {
        $ids = DB::table('hait_review_case')->where('round_id', $roundId)->where('status', 'assigned')->pluck('id');
        DB::table('hait_icd_review')->whereIn('review_case_id', $ids)->delete();
        DB::table('hait_review_case')->whereIn('id', $ids)->delete();
    }

    public function hasCase(int $icdHeadId, int $reviewerId, int $exceptId): bool
    {
        return DB::table('hait_review_case')->where('icd_head_id', $icdHeadId)->where('reviewer_id', $reviewerId)
            ->where('id', '<>', $exceptId)->exists();
    }

    public function reassign(int $id, int $reviewerId, int $assignedBy): void
    {
        DB::table('hait_review_case')->where('id', $id)->update(['reviewer_id' => $reviewerId, 'assigned_by' => $assignedBy]);
    }

    public function rows(HaitReviewCase $case): array
    {
        // Only what the first auditor was given: never the first auditor's assessment, code, hint or reason.
        $answers = DB::table('hait_icd_review')->where('review_case_id', $case->id)
            ->get(['detail_id', 'assessment_code', 'audit_code'])->keyBy('detail_id');

        return DB::table('audit_hait_icd_detail')->where('session_id', $case->icdHeadId)
            ->orderByRaw('seq IS NULL')->orderBy('seq')->orderBy('id')
            ->get(['id', 'seq', 'icd_type', 'code_type', 'doc_code', 'diagnosis_text'])
            ->values()
            ->map(function (object $d, int $i) use ($answers) {
                $mine = $answers->get($d->id);

                return new HaitReviewRow(
                    (int) $d->id,
                    (int) ($d->seq ?: $i + 1),
                    IcdType::fromLegacy($d->icd_type, (string) $d->code_type),
                    $d->doc_code,
                    $d->diagnosis_text,
                    $mine?->assessment_code,
                    $mine?->audit_code,
                );
            })
            ->all();
    }

    public function saveAnswers(int $id, array $answers, string $reviewedAt): void
    {
        DB::table('hait_icd_review')->where('review_case_id', $id)->delete();
        $rows = [];
        foreach ($answers as $detailId => [$assessment, $code]) {
            $rows[] = ['review_case_id' => $id, 'detail_id' => $detailId, 'assessment_code' => $assessment, 'audit_code' => $code];
        }
        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('hait_icd_review')->insert($chunk);
        }
        DB::table('hait_review_case')->where('id', $id)->update(['status' => 'done', 'reviewed_at' => $reviewedAt]);
    }

    public function drawInfo(int $roundId): ?array
    {
        $raw = DB::table('hait_settings')->where('setting_key', $this->seedKey($roundId))->value('setting_value');
        if ($raw === null || $raw === '') {
            return null;
        }
        $parts = explode('|', (string) $raw);

        return ['seed' => $parts[0], 'pct' => $parts[1] ?? '', 'n' => $parts[2] ?? '', 'at' => $parts[3] ?? ''];
    }

    public function saveDrawInfo(int $roundId, string $value, int $userId): void
    {
        DB::table('hait_settings')->updateOrInsert(
            ['setting_key' => $this->seedKey($roundId)],
            ['setting_value' => $value, 'updated_by' => $userId, 'updated_at' => now()],
        );
    }

    public function clearDrawInfo(int $roundId): void
    {
        DB::table('hait_settings')->where('setting_key', $this->seedKey($roundId))->delete();
    }

    private function seedKey(int $roundId): string
    {
        return 'review_seed_'.$roundId;
    }

    private function auditedHeadQuery(int $roundId, HaitScope $scope): Builder
    {
        return DB::table('audit_hait_icd_head as h')->where('h.round_id', $roundId)->where('h.scope', $scope->value)
            ->whereExists(fn (Builder $q) => $q->from('audit_hait_icd_detail as d')->whereColumn('d.session_id', 'h.session_id'));
    }

    private function cases(): Builder
    {
        return DB::table('hait_review_case as c')
            ->join('audit_hait_icd_head as h', 'h.session_id', '=', 'c.icd_head_id')
            ->leftJoin('master_auditors as ra', 'ra.id', '=', 'c.reviewer_id')
            ->leftJoin('master_auditors as fa', 'fa.id', '=', 'h.auditor_id')
            ->leftJoin('hait_rounds as r', 'r.id', '=', 'c.round_id')
            ->select('c.id', 'c.icd_head_id', 'c.round_id', 'c.reviewer_id', 'c.status', 'c.assigned_at', 'c.reviewed_at',
                'h.hn', 'h.vn', 'h.an', 'h.visit_date', 'h.auditor_id', 'h.scope',
                'ra.name as reviewer_name', 'fa.name as first_name', 'r.name as round_name')
            ->selectSub(fn (Builder $q) => $q->from('audit_hait_icd_detail as d')->whereColumn('d.session_id', 'h.session_id')->selectRaw('COUNT(*)'), 'n_rows');
    }

    private function toCase(object $c): HaitReviewCase
    {
        return new HaitReviewCase(
            (int) $c->id,
            (int) $c->icd_head_id,
            $c->round_id !== null ? (int) $c->round_id : null,
            $c->round_name,
            HaitScope::tryFrom((string) $c->scope) ?? HaitScope::Opd,
            (int) $c->reviewer_id,
            $c->reviewer_name,
            (string) $c->status,
            $c->assigned_at !== null ? (string) $c->assigned_at : null,
            $c->reviewed_at !== null ? (string) $c->reviewed_at : null,
            (int) $c->n_rows,
            (string) $c->hn,
            $c->vn,
            $c->an,
            $c->visit_date !== null ? substr((string) $c->visit_date, 0, 10) : null,
            (int) $c->auditor_id,
            $c->first_name,
        );
    }
}
