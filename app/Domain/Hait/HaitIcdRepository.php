<?php

namespace App\Domain\Hait;

use App\Domain\Mra\AuditListPage;

interface HaitIcdRepository
{
    /** Latest change first; $page counts from 1. @return AuditListPage<HaitIcdSummary> */
    public function page(HaitIcdFilter $filter, int $page, int $perPage): AuditListPage;

    public function find(int $id): ?HaitIcdAudit;

    /** Writes the head and replaces its rows; returns the head id. */
    public function save(HaitIcdAudit $audit): int;

    /** Removes the head and its rows. */
    public function delete(int $id): void;

    /** Whether another OPD ICD audit has this VN. */
    public function vnTaken(string $vn, ?int $exceptId): bool;

    /** Whether another OPD ICD audit has this HN on this date. */
    public function visitTaken(string $hn, string $visitDate, ?int $exceptId): bool;

    /** Whether another IPD ICD audit has this AN. */
    public function anTaken(string $an, ?int $exceptId): bool;
}
