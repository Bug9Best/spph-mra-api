<?php

namespace App\Domain\Import;

/** The import batches, the rows they create and the rows still waiting for an audit. */
interface PatientImportStore
{
    /** @return array<string, int> ids by trimmed lower-case name, from a master table (wards, departments, doctors) */
    public function idsByName(string $table): array;

    public function createBatch(ImportScope $scope, string $filename, int $totalRows, int $userId): int;

    public function finishBatch(int $batchId, int $imported, int $duplicates): void;

    public function keyExists(ImportScope $scope, string $key): bool;

    /**
     * Adds a row with no score, so it waits for an audit.
     *
     * @param  array{key: string, hn: string, name: string, dates: array<string, ?string>, unit_id: ?int, doctor_id: ?int}  $row
     */
    public function insertDraft(ImportScope $scope, array $row, int $batchId, int $userId): void;

    /** Newest first. @return list<ImportBatch> */
    public function batches(): array;

    public function findBatch(int $batchId): ?ImportBatch;

    /**
     * Deletes the batch and the rows of it still waiting; rows audited since stay, no longer tied to it.
     *
     * @return array{deleted: int, kept: int}
     */
    public function removeBatch(ImportBatch $batch): array;

    /**
     * Rows waiting for an audit, newest import first. Dates (IPD: admit or discharge, OPD: visit) apply only as a pair;
     * a batch id narrows the list to the rows of that import.
     *
     * @return array{total: int, rows: list<DraftPatient>}
     */
    public function drafts(ImportScope $scope, ?string $from, ?string $to, string $search, int $page, int $perPage, ?int $batchId = null): array;

    /** Deletes the given rows that are still waiting; audited ones are left alone. */
    public function deleteDrafts(ImportScope $scope, array $ids): int;
}
