<?php

namespace App\Domain\Mra;

use App\Domain\Master\StaffMember;

interface IpdAuditRepository
{
    /** Newest discharge first, then newest record; $page counts from 1. @return AuditListPage<IpdAuditSummary> */
    public function page(AuditListFilter $filter, int $page, int $perPage): AuditListPage;

    /** Every row the filter matches, in list order. @return list<IpdAuditSummary> */
    public function export(AuditListFilter $filter): array;

    /** The audit with its scores and names. */
    public function find(int $id): ?IpdAudit;

    /** Writes the head and replaces its score rows; returns the audit's id. */
    public function save(IpdAudit $audit): int;

    public function delete(int $id): void;

    public function anTaken(string $an, ?int $exceptId): bool;

    /** The auditors that have audits, sorted by name. @return list<StaffMember> */
    public function auditorsInUse(): array;

    /** @return list<IpdTopic> */
    public function topics(): array;
}
