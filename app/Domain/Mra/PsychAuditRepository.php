<?php

namespace App\Domain\Mra;

interface PsychAuditRepository
{
    /** Newest record first; $page counts from 1. @return AuditListPage<PsychAuditSummary> */
    public function page(AuditListFilter $filter, int $page, int $perPage): AuditListPage;

    /** Every row the filter matches, in list order. @return list<PsychAuditSummary> */
    public function export(AuditListFilter $filter): array;

    /** The audit with its scores, rehab rows and names. */
    public function find(int $id): ?PsychAudit;

    /** Writes the head and replaces its score and rehab rows; returns the audit's id. */
    public function save(PsychAudit $audit): int;

    public function delete(int $id): void;

    public function anTaken(string $an, ?int $exceptId): bool;

    /** The IPD form's topics, which the Psych form shares. @return list<IpdTopic> */
    public function topics(): array;
}
