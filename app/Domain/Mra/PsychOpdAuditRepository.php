<?php

namespace App\Domain\Mra;

interface PsychOpdAuditRepository
{
    /** Newest record first; $page counts from 1. @return AuditListPage<PsychOpdAuditSummary> */
    public function page(AuditListFilter $filter, int $page, int $perPage): AuditListPage;

    /** Every row the filter matches, in list order. @return list<PsychOpdAuditSummary> */
    public function export(AuditListFilter $filter): array;

    /** The audit with its scores, rehab rows and names. */
    public function find(int $id): ?PsychOpdAudit;

    /** Writes the head and replaces its score and rehab rows; returns the audit's id. */
    public function save(PsychOpdAudit $audit): int;

    public function delete(int $id): void;

    public function vnTaken(string $vn, ?int $exceptId): bool;

    /** Whether another audit has this HN on this visit date. */
    public function visitTaken(string $hn, string $visitDate, ?int $exceptId): bool;

    /** The Psych OPD form's topics (audit_psych_opd_topic_master). @return list<OpdTopic> */
    public function topics(): array;
}
