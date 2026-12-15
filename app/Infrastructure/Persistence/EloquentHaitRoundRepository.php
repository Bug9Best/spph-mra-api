<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Hait\HaitScope;
use App\Domain\Hait\Sampling\HaitPopulationStats;
use App\Domain\Hait\Sampling\HaitQuotaProgress;
use App\Domain\Hait\Sampling\HaitRoundRepository;
use App\Domain\Hait\Sampling\HaitRoundSample;
use App\Domain\Hait\Sampling\HaitSamplingRound;
use App\Domain\Hait\Sampling\HaitStratum;
use App\Domain\Mra\AuditListPage;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EloquentHaitRoundRepository implements HaitRoundRepository
{
    /** Rows per insert: 8 columns × 100 stays under SQLite's bound-parameter limit. */
    private const CHUNK = 100;

    public function list(?HaitScope $scope): array
    {
        return $this->rounds()
            ->when($scope !== null, fn (Builder $q) => $q->where('r.scope', $scope->value))
            ->orderByDesc('r.id')
            ->get()
            ->map(fn (object $r) => $this->toRound($r))
            ->all();
    }

    public function find(int $id): ?HaitSamplingRound
    {
        $r = $this->rounds()->where('r.id', $id)->first();

        return $r ? $this->toRound($r) : null;
    }

    public function openIds(): array
    {
        return DB::table('hait_rounds')->where('status', 'open')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function strata(HaitScope $scope): array
    {
        return DB::table('hait_strata')->where('scope', $scope->value)->where('active', 1)
            ->orderBy('display_order')->orderBy('stratum_code')
            ->get()
            ->map(fn (object $s) => new HaitStratum((string) $s->stratum_code, (string) $s->label, (string) $s->pattern, (float) $s->quota_pct))
            ->all();
    }

    public function create(HaitSamplingRound $round, int $createdBy): int
    {
        return (int) DB::table('hait_rounds')->insertGetId([
            'name' => $round->name,
            'scope' => $round->scope->value,
            'period_start' => $round->periodStart,
            'period_end' => $round->periodEnd,
            'population_visits' => $round->populationVisits,
            'sample_pct' => $round->samplePercent,
            'target_n' => $round->targetSize,
            'status' => 'draft',
            'created_by' => $createdBy,
            'created_at' => $round->createdAt,
        ]);
    }

    public function updateTarget(int $id, int $population, float $percent, int $target): void
    {
        DB::table('hait_rounds')->where('id', $id)->update(['population_visits' => $population, 'sample_pct' => $percent, 'target_n' => $target]);
    }

    public function replaceQuotas(int $id, array $strata, array $quotas): void
    {
        DB::table('hait_round_quota')->where('round_id', $id)->delete();
        DB::table('hait_round_quota')->insert(array_map(fn (HaitStratum $s) => [
            'round_id' => $id,
            'stratum_code' => $s->code,
            'quota_pct' => $s->quotaPercent,
            'quota_n' => $quotas[$s->code] ?? 0,
        ], $strata));
    }

    public function quotas(int $id): array
    {
        return DB::table('hait_round_quota')->where('round_id', $id)->orderBy('stratum_code')
            ->pluck('quota_n', 'stratum_code')->map(fn ($n) => (int) $n)->all();
    }

    public function updateQuotas(int $id, array $quotas): void
    {
        foreach ($quotas as $code => $n) {
            DB::table('hait_round_quota')->where('round_id', $id)->where('stratum_code', $code)->update(['quota_n' => $n]);
        }
    }

    public function replacePopulation(int $id, array $rows): void
    {
        DB::table('hait_round_population')->where('round_id', $id)->delete();
        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table('hait_round_population')->insert(array_map(fn (array $r) => [
                'round_id' => $id,
                'hn' => $r['hn'],
                'vn' => $r['vn'],
                'an' => $r['an'],
                'visit_date' => $r['visit_date'],
                'pdx_code' => $r['pdx_code'],
                'stratum_code' => $r['stratum_code'],
                'eligible' => $r['eligible'] ? 1 : 0,
            ], $chunk));
        }
    }

    public function deletePopulation(int $id): int
    {
        return DB::table('hait_round_population')->where('round_id', $id)->delete();
    }

    public function populationStats(int $id): HaitPopulationStats
    {
        $s = DB::table('hait_round_population')->where('round_id', $id)->selectRaw(
            'COUNT(*) AS total,
             COALESCE(SUM(CASE WHEN eligible = 1 AND stratum_code IS NOT NULL THEN 1 ELSE 0 END), 0) AS eligible,
             COALESCE(SUM(CASE WHEN stratum_code IS NOT NULL AND eligible = 0 THEN 1 ELSE 0 END), 0) AS ineligible,
             COALESCE(SUM(CASE WHEN stratum_code IS NULL THEN 1 ELSE 0 END), 0) AS no_stratum'
        )->first();

        return new HaitPopulationStats((int) $s->total, (int) $s->eligible, (int) $s->ineligible, (int) $s->no_stratum);
    }

    public function eligiblePopulation(int $id): array
    {
        $out = [];
        foreach (DB::table('hait_round_population')->where('round_id', $id)->where('eligible', 1)->whereNotNull('stratum_code')
            ->orderBy('id')->get(['id', 'stratum_code']) as $r) {
            $out[(string) $r->stratum_code][] = (int) $r->id;
        }

        return $out;
    }

    public function sampleCounts(int $id): array
    {
        return DB::table('hait_round_sample')->where('round_id', $id)->groupBy('status')
            ->selectRaw('status, COUNT(*) AS n')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();
    }

    public function replaceSample(int $id, array $ids, string $seed, string $drawnAt): void
    {
        DB::table('hait_round_sample')->where('round_id', $id)->delete();
        foreach ($ids as $code => $list) {
            foreach (array_chunk($list, self::CHUNK) as $chunk) {
                $rows = DB::table('hait_round_population')->where('round_id', $id)->whereIn('id', $chunk)->orderBy('id')->get();
                DB::table('hait_round_sample')->insert($rows->map(fn (object $p) => [
                    'round_id' => $id,
                    'population_id' => $p->id,
                    'hn' => $p->hn,
                    'vn' => $p->vn,
                    'an' => $p->an,
                    'stratum_code' => $code,
                    'status' => 'drawn',
                    'drawn_at' => $drawnAt,
                ])->all());
            }
        }
        DB::table('hait_rounds')->where('id', $id)->update(['seed' => $seed, 'drawn_at' => $drawnAt]);
    }

    public function clearSample(int $id): void
    {
        DB::table('hait_round_sample')->where('round_id', $id)->delete();
        DB::table('hait_rounds')->where('id', $id)->update(['drawn_at' => null, 'status' => 'draft']);
    }

    public function setStatus(int $id, string $status, ?string $closedAt): void
    {
        DB::table('hait_rounds')->where('id', $id)->update(['status' => $status, 'closed_at' => $closedAt]);
    }

    public function delete(int $id): void
    {
        foreach (['hait_round_sample', 'hait_round_population', 'hait_round_quota'] as $table) {
            DB::table($table)->where('round_id', $id)->delete();
        }
        DB::table('hait_rounds')->where('id', $id)->delete();
    }

    public function setSampleStatus(int $id, int $sampleId, string $status, ?string $reason): bool
    {
        return DB::table('hait_round_sample')->where('id', $sampleId)->where('round_id', $id)->where('status', '<>', 'audited')
            ->update(['status' => $status, 'skip_reason' => $reason]) > 0;
    }

    /**
     * As the legacy hait_round_sync_audited: OPD records match an A1 head, then an A2 head, of the round by HN and VN
     * (or by the visit date when either side has no VN); IPD records match an A3 head, then an A4 head, by AN.
     */
    public function syncAudited(HaitSamplingRound $round): int
    {
        $drawn = DB::table('hait_round_sample as s')
            ->leftJoin('hait_round_population as p', 'p.id', '=', 's.population_id')
            ->where('s.round_id', $round->id)->where('s.status', 'drawn')
            ->orderBy('s.id')
            ->get(['s.id', 's.hn', 's.vn', 's.an', 'p.visit_date']);
        if ($drawn->isEmpty()) {
            return 0;
        }
        $heads = $round->scope === HaitScope::Opd
            ? [
                DB::table('audit_hait_opd_head')->where('round_id', $round->id)->orderBy('session_id')->get(['session_id', 'hn', 'vn', 'visit_date']),
                DB::table('audit_hait_icd_head')->where('round_id', $round->id)
                    ->where(fn (Builder $q) => $q->where('scope', 'OPD')->orWhereNull('scope'))
                    ->orderBy('session_id')->get(['session_id', 'hn', 'vn', 'visit_date']),
            ]
            : [
                DB::table('audit_hait_ipd_head')->where('round_id', $round->id)->orderBy('session_id')->get(['session_id', 'an']),
                DB::table('audit_hait_icd_head')->where('round_id', $round->id)->where('scope', 'IPD')->orderBy('session_id')->get(['session_id', 'an']),
            ];
        $same = fn (?string $a, ?string $b): bool => $a !== null && $b !== null && strcasecmp(trim($a), trim($b)) === 0;
        $blank = fn (?string $v): bool => $v === null || trim($v) === '';
        $day = fn (?string $d): ?string => $d === null ? null : substr($d, 0, 10);
        $matches = fn (object $s, object $h): bool => $round->scope === HaitScope::Opd
            ? $same($s->hn, $h->hn) && (
                (! $blank($s->vn) && $same($s->vn, $h->vn))
                || (($blank($s->vn) || $blank($h->vn)) && $s->visit_date !== null && $day($h->visit_date) === $day($s->visit_date))
            )
            : ! $blank($s->an) && $same($s->an, $h->an);

        $marked = 0;
        foreach ($drawn as $sample) {
            foreach ($heads as $list) {
                $head = $list->first(fn (object $h) => $matches($sample, $h));
                if ($head !== null) {
                    $marked += DB::table('hait_round_sample')->where('id', $sample->id)->where('status', 'drawn')
                        ->update(['status' => 'audited', 'audit_session_id' => $head->session_id]);

                    break;
                }
            }
        }

        return $marked;
    }

    public function progress(HaitSamplingRound $round): array
    {
        $population = DB::table('hait_round_population')->where('round_id', $round->id)->where('eligible', 1)->whereNotNull('stratum_code')
            ->groupBy('stratum_code')->selectRaw('stratum_code, COUNT(*) AS n')->pluck('n', 'stratum_code');
        $samples = [];
        foreach (DB::table('hait_round_sample')->where('round_id', $round->id)->groupBy('stratum_code', 'status')
            ->selectRaw('stratum_code, status, COUNT(*) AS n')->get() as $r) {
            $samples[(string) $r->stratum_code][(string) $r->status] = (int) $r->n;
        }

        return DB::table('hait_round_quota as q')
            ->leftJoin('hait_strata as t', fn ($j) => $j->on('t.stratum_code', '=', 'q.stratum_code')->where('t.scope', '=', $round->scope->value))
            ->where('q.round_id', $round->id)
            ->orderByRaw('COALESCE(t.display_order, 99)')->orderBy('q.stratum_code')
            ->get(['q.stratum_code', 't.label', 'q.quota_pct', 'q.quota_n'])
            ->map(function (object $q) use ($population, $samples) {
                $code = (string) $q->stratum_code;
                $counts = $samples[$code] ?? [];

                return new HaitQuotaProgress(
                    code: $code,
                    label: (string) ($q->label ?? $code),
                    quotaPercent: (float) $q->quota_pct,
                    quota: (int) $q->quota_n,
                    population: (int) ($population[$code] ?? 0),
                    drawn: array_sum($counts),
                    audited: $counts['audited'] ?? 0,
                    skipped: $counts['skipped'] ?? 0,
                );
            })
            ->all();
    }

    public function samples(int $id, ?string $stratum, ?string $status, int $page, int $perPage): AuditListPage
    {
        $query = $this->sampleQuery($id)
            ->when($stratum !== null, fn (Builder $q) => $q->where('s.stratum_code', $stratum))
            ->when($status !== null, fn (Builder $q) => $q->where('s.status', $status));
        $total = (clone $query)->count();
        $items = $query->forPage($page, $perPage)->get()->map(fn (object $s) => $this->toSample($s))->all();

        return new AuditListPage($items, $total);
    }

    public function allSamples(int $id): array
    {
        return $this->sampleQuery($id)->get()->map(fn (object $s) => $this->toSample($s))->all();
    }

    private function rounds(): Builder
    {
        return DB::table('hait_rounds as r')
            ->select('r.*')
            ->selectSub(fn (Builder $q) => $q->from('hait_round_sample as s')->whereColumn('s.round_id', 'r.id')->selectRaw('COUNT(*)'), 'n_drawn')
            ->selectSub(fn (Builder $q) => $q->from('hait_round_sample as s')->whereColumn('s.round_id', 'r.id')->where('s.status', 'audited')->selectRaw('COUNT(*)'), 'n_audited');
    }

    private function sampleQuery(int $id): Builder
    {
        return DB::table('hait_round_sample as s')
            ->leftJoin('hait_round_population as p', 'p.id', '=', 's.population_id')
            ->where('s.round_id', $id)
            ->orderBy('s.stratum_code')->orderBy('s.id')
            ->select(['s.*', 'p.visit_date']);
    }

    private function toRound(object $r): HaitSamplingRound
    {
        return new HaitSamplingRound(
            id: (int) $r->id,
            name: (string) $r->name,
            scope: HaitScope::from((string) $r->scope),
            periodStart: substr((string) $r->period_start, 0, 10),
            periodEnd: substr((string) $r->period_end, 0, 10),
            populationVisits: (int) $r->population_visits,
            samplePercent: (float) $r->sample_pct,
            targetSize: (int) $r->target_n,
            status: (string) $r->status,
            seed: $r->seed !== null ? (string) $r->seed : null,
            drawnAt: $r->drawn_at !== null ? (string) $r->drawn_at : null,
            createdAt: $r->created_at !== null ? (string) $r->created_at : null,
            closedAt: $r->closed_at !== null ? (string) $r->closed_at : null,
            drawn: (int) ($r->n_drawn ?? 0),
            audited: (int) ($r->n_audited ?? 0),
        );
    }

    private function toSample(object $s): HaitRoundSample
    {
        return new HaitRoundSample(
            id: (int) $s->id,
            hn: (string) $s->hn,
            vn: $s->vn !== null && $s->vn !== '' ? (string) $s->vn : null,
            an: $s->an !== null && $s->an !== '' ? (string) $s->an : null,
            visitDate: $s->visit_date !== null ? substr((string) $s->visit_date, 0, 10) : null,
            stratum: (string) $s->stratum_code,
            status: (string) $s->status,
            skipReason: $s->skip_reason !== null ? (string) $s->skip_reason : null,
            auditSessionId: $s->audit_session_id !== null ? (int) $s->audit_session_id : null,
        );
    }
}
