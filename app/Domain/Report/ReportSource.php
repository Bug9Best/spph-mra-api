<?php

namespace App\Domain\Report;

use App\Domain\Master\StaffMember;

/** The rows the MRA reports are worked out from. */
interface ReportSource
{
    /**
     * The cases dated within the range, optionally of one unit; rows never audited (no full score) only when asked for.
     *
     * @return list<ReportCase>
     */
    public function cases(AuditModule $module, string $from, string $to, ?int $unitId = null, bool $withDrafts = false): array;

    /**
     * The topic rows of the same cases.
     *
     * @return list<ReportDetail>
     */
    public function details(AuditModule $module, string $from, string $to, ?int $unitId = null): array;

    /** @return list<ReportTopic> */
    public function topics(AuditModule $module): array;

    /** The wards (IPD) or clinics (OPD), sorted by name. @return list<StaffMember> */
    public function units(AuditModule $module): array;

    /**
     * The module's audit_logs rows saved within the dates, newest first.
     *
     * @return list<TrailEntry>
     */
    public function trail(AuditModule $module, string $from, string $to): array;

    /** Import file names by batch id, for the given import system (std_opd...). @return array<int, array{name: string, at: ?string}> */
    public function importBatches(string $system): array;
}
