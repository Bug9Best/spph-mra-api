<?php

namespace App\Domain\Mra;

use App\Domain\Master\StaffMember;

interface OpdAuditRepository
{
    /** Newest visit first, then newest record; $page counts from 1. @return AuditListPage<OpdAuditSummary> */
    public function page(AuditListFilter $filter, int $page, int $perPage): AuditListPage;

    /** Every row the filter matches, in list order. @return list<OpdAuditSummary> */
    public function export(AuditListFilter $filter): array;

    /** The audit with its scores and names. */
    public function find(int $id): ?OpdAudit;

    /** Writes the head and replaces its score rows; returns the audit's id. */
    public function save(OpdAudit $audit): int;

    public function delete(int $id): void;

    /** The auditors that have audits, sorted by name. @return list<StaffMember> */
    public function auditorsInUse(): array;

    /** @return list<OpdTopic> */
    public function topics(): array;
}
