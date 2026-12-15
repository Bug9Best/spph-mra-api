<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Import\DraftPatient;
use App\Domain\Import\ImportBatch;
use App\Domain\Import\ImportScope;
use App\Domain\Import\PatientImportStore;
use App\Domain\Shared\Clock;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** import_batches and the head rows with no full score yet (the legacy "drafts"). */
final class DbPatientImportStore implements PatientImportStore
{
    public function __construct(private Clock $clock) {}

    public function idsByName(string $table): array
    {
        $ids = [];
        foreach (DB::table($table)->orderBy('id')->get(['id', 'name']) as $row) {
            $ids[mb_strtolower(trim((string) $row->name))] ??= (int) $row->id;
        }

        return $ids;
    }

    public function createBatch(ImportScope $scope, string $filename, int $totalRows, int $userId): int
    {
        return DB::table('import_batches')->insertGetId([
            'system' => $scope->system(),
            'filename' => $filename,
            'total_rows' => $totalRows,
            'imported' => 0,
            'duplicates' => 0,
            'created_by' => $userId,
            'created_at' => $this->now(),
        ]);
    }

    public function finishBatch(int $batchId, int $imported, int $duplicates): void
    {
        DB::table('import_batches')->where('id', $batchId)->update(['imported' => $imported, 'duplicates' => $duplicates]);
    }

    public function keyExists(ImportScope $scope, string $key): bool
    {
        return DB::table($scope->headTable())->where($scope->keyColumn(), $key)->exists();
    }

    public function insertDraft(ImportScope $scope, array $row, int $batchId, int $userId): void
    {
        DB::table($scope->headTable())->insert([
            $scope->keyColumn() => $row['key'],
            'hn' => $row['hn'],
            'pt_name' => $row['name'],
            ...$row['dates'],
            $scope->unitColumn() => $row['unit_id'],
            'doctor_id' => $row['doctor_id'],
            'recorder_id' => $userId,
            'batch_id' => $batchId,
            'total_score' => 0,
            'total_full_score' => 0,
            'total_percent' => 0,
            'created_at' => $this->now(),
        ]);
    }

    public function batches(): array
    {
        $counts = [];
        foreach (ImportScope::cases() as $scope) {
            $rows = DB::table($scope->headTable())
                ->whereNotNull('batch_id')
                ->groupBy('batch_id')
                ->get(['batch_id', DB::raw('SUM(CASE WHEN COALESCE(total_full_score, 0) > 0 THEN 0 ELSE 1 END) as pending'), DB::raw('COUNT(*) as total')]);
            foreach ($rows as $r) {
                $counts[$scope->system()][(int) $r->batch_id] = ['pending' => (int) $r->pending, 'audited' => (int) $r->total - (int) $r->pending];
            }
        }

        return $this->batchQuery()->orderByDesc('b.created_at')->orderByDesc('b.id')->get()
            ->map(fn (object $b) => $this->batch($b, $counts[$b->system][(int) $b->id] ?? ['pending' => 0, 'audited' => 0]))
            ->all();
    }

    public function findBatch(int $batchId): ?ImportBatch
    {
        $b = $this->batchQuery()->where('b.id', $batchId)->first();
        if ($b === null) {
            return null;
        }
        $scope = ImportScope::fromSystem((string) $b->system);
        $counts = ['pending' => 0, 'audited' => 0];
        if ($scope !== null) {
            $rows = DB::table($scope->headTable())->where('batch_id', $batchId);
            $total = (clone $rows)->count();
            $counts['pending'] = $this->draftsOnly($rows)->count();
            $counts['audited'] = $total - $counts['pending'];
        }

        return $this->batch($b, $counts);
    }

    public function removeBatch(ImportBatch $batch): array
    {
        $deleted = 0;
        $kept = 0;
        if ($batch->scope !== null) {
            $table = $batch->scope->headTable();
            $ids = $this->draftsOnly(DB::table($table)->where('batch_id', $batch->id))->pluck('session_id')->all();
            $deleted = $this->deleteHeads($batch->scope, $ids);
            $kept = DB::table($table)->where('batch_id', $batch->id)->update(['batch_id' => null]);
        }
        DB::table('import_batches')->where('id', $batch->id)->delete();

        return ['deleted' => $deleted, 'kept' => $kept];
    }

    public function drafts(ImportScope $scope, ?string $from, ?string $to, string $search, int $page, int $perPage, ?int $batchId = null): array
    {
        $key = $scope->keyColumn();
        $query = $this->draftsOnly(DB::table($scope->headTable().' as h'), 'h.')
            ->leftJoin($scope->unitTable().' as un', 'un.id', '=', 'h.'.$scope->unitColumn())
            ->leftJoin('master_doctors as doc', 'doc.id', '=', 'h.doctor_id')
            ->leftJoin('import_batches as b', 'b.id', '=', 'h.batch_id');
        if ($from !== null && $to !== null) {
            $query->where(function (Builder $q) use ($scope, $from, $to) {
                foreach ($scope->dateFields() as $field) {
                    $q->orWhereBetween("h.$field", [$from, $to]);
                }
            });
        }
        if ($batchId !== null) {
            $query->where('h.batch_id', $batchId);
        }
        if ($search !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
            $query->where(fn (Builder $q) => $q->where("h.$key", 'like', $like)->orWhere('h.hn', 'like', $like)->orWhere('h.pt_name', 'like', $like));
        }
        $total = (clone $query)->count();
        $dateColumn = $scope === ImportScope::Ipd ? 'h.discharge_date' : 'h.visit_date';
        $rows = $query->orderByDesc('h.created_at')->orderByDesc('h.session_id')
            ->forPage($page, $perPage)
            ->get([
                'h.session_id', "h.$key as case_key", 'h.hn', 'h.pt_name', $scope === ImportScope::Ipd ? 'h.admit_date' : DB::raw('NULL as admit_date'),
                "$dateColumn as case_date", 'un.name as unit_name', 'doc.name as doctor_name', 'b.filename', 'h.created_at',
            ])
            ->map(fn (object $r) => new DraftPatient(
                id: (int) $r->session_id,
                key: (string) $r->case_key,
                hn: $r->hn,
                name: $r->pt_name === '' ? null : $r->pt_name,
                admitDate: $r->admit_date ? substr((string) $r->admit_date, 0, 10) : null,
                date: $r->case_date ? substr((string) $r->case_date, 0, 10) : null,
                unitName: $r->unit_name,
                doctorName: $r->doctor_name,
                batchName: $r->filename,
                createdAt: $r->created_at ? substr((string) $r->created_at, 0, 19) : null,
            ))
            ->all();

        return ['total' => $total, 'rows' => $rows];
    }

    public function deleteDrafts(ImportScope $scope, array $ids): int
    {
        $ids = $this->draftsOnly(DB::table($scope->headTable())->whereIn('session_id', $ids))->pluck('session_id')->all();

        return $this->deleteHeads($scope, $ids);
    }

    /** Rows never audited: no full score (legacy: 0 or NULL). */
    private function draftsOnly(Builder $query, string $prefix = ''): Builder
    {
        return $query->where(fn (Builder $q) => $q->where($prefix.'total_full_score', 0)->orWhereNull($prefix.'total_full_score'));
    }

    /** @param  list<int|string>  $ids */
    private function deleteHeads(ImportScope $scope, array $ids): int
    {
        if ($ids === []) {
            return 0;
        }
        DB::table($scope->detailTable())->whereIn('session_id', $ids)->delete();

        return DB::table($scope->headTable())->whereIn('session_id', $ids)->delete();
    }

    private function batchQuery(): Builder
    {
        return DB::table('import_batches as b')
            ->leftJoin('users as u', 'u.id', '=', 'b.created_by')
            ->select(['b.*', 'u.fullname']);
    }

    /** @param  array{pending: int, audited: int}  $counts */
    private function batch(object $b, array $counts): ImportBatch
    {
        return new ImportBatch(
            id: (int) $b->id,
            scope: ImportScope::fromSystem((string) $b->system),
            filename: (string) $b->filename,
            totalRows: (int) $b->total_rows,
            imported: (int) $b->imported,
            duplicates: (int) $b->duplicates,
            createdBy: $b->fullname,
            createdAt: substr((string) $b->created_at, 0, 19),
            pending: $counts['pending'],
            audited: $counts['audited'],
        );
    }

    private function now(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
