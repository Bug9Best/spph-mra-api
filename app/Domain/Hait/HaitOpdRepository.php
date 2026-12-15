<?php

namespace App\Domain\Hait;

use App\Domain\Mra\AuditListPage;

interface HaitOpdRepository
{
    /** Latest change first; $page counts from 1. @return AuditListPage<HaitOpdVisitSummary> */
    public function page(HaitVisitFilter $filter, int $page, int $perPage): AuditListPage;

    /** @return list<HaitOpdVisitSummary> */
    public function export(HaitVisitFilter $filter): array;

    public function find(int $id): ?HaitOpdVisit;

    /**
     * Writes the session and the forms the visit carries (a null form is left as it is), each form replacing its rows.
     * Returns the session id; $visit->a1Id / icdId are set to the forms' head ids.
     */
    public function save(HaitOpdVisit $visit): int;

    /** Removes the session and both forms. */
    public function delete(int $id): void;

    public function vnTaken(string $vn, ?int $exceptId): bool;

    public function visitTaken(string $hn, string $visitDate, ?int $exceptId): bool;

    /** @return list<HaitTopic> */
    public function topics(HaitScope $scope): array;

    /** Standard problems per topic (master_hait_remarks). @return array<int, list<string>> */
    public function remarks(): array;

    /** Reason codes and texts per assessment letter (hait_error_reasons). @return array<string, list<array{code: string, text: string}>> */
    public function errorReasons(): array;

    /** Open rounds of the scope, newest first, plus $keepId when it is not open. @return list<HaitRound> */
    public function rounds(HaitScope $scope, ?int $keepId = null): array;

    public function round(int $id): ?HaitRound;
}
