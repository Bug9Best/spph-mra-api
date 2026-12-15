<?php

namespace App\Domain\Hait;

use App\Domain\Mra\AuditListPage;

interface HaitIpdRepository
{
    /** Latest change first; $page counts from 1. @return AuditListPage<HaitIpdSummary> */
    public function page(HaitIpdFilter $filter, int $page, int $perPage): AuditListPage;

    /** @return list<HaitIpdSummary> */
    public function export(HaitIpdFilter $filter): array;

    public function find(int $id): ?HaitIpdCase;

    /**
     * Writes the A3 head (its scores when $case->a3 is set) and the A4 head of $case->icdId (its rows when
     * $case->icd is set, else only its header). Returns the A3 head id; $case->icdId is set to the A4 head id.
     */
    public function save(HaitIpdCase $case): int;

    /** Removes the A3 form and its A4. */
    public function delete(HaitIpdCase $case): void;

    /** Whether another A3 has this AN. */
    public function anTaken(string $an, ?int $exceptId): bool;

    /** The A4 head of an AN, if any (the newest, as the legacy pages took). */
    public function icdIdForAn(string $an): ?int;
}
