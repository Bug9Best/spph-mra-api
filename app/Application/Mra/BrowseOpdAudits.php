<?php

namespace App\Application\Mra;

use App\Application\Shared\NotFoundException;
use App\Domain\Master\StaffMember;
use App\Domain\Mra\AuditListFilter;
use App\Domain\Mra\AuditListPage;
use App\Domain\Mra\AuditLog;
use App\Domain\Mra\AuditLogEntry;
use App\Domain\Mra\OpdAudit;
use App\Domain\Mra\OpdAuditRepository;
use App\Domain\Mra\OpdAuditSummary;
use App\Domain\Mra\OpdTopic;

/** The read side of the OPD audits: the list, its export, one audit with its history, and the topics. */
final class BrowseOpdAudits
{
    public function __construct(
        private OpdAuditRepository $audits,
        private AuditLog $log,
    ) {}

    /** @return AuditListPage<OpdAuditSummary> */
    public function page(AuditListFilter $filter, int $page, int $perPage): AuditListPage
    {
        return $this->audits->page($filter, max(1, $page), $perPage);
    }

    /** @return list<OpdAuditSummary> */
    public function export(AuditListFilter $filter): array
    {
        return $this->audits->export($filter);
    }

    /** @return list<StaffMember> */
    public function auditors(): array
    {
        return $this->audits->auditorsInUse();
    }

    /** @return list<OpdTopic> */
    public function topics(): array
    {
        return $this->audits->topics();
    }

    public function show(int $id): OpdAudit
    {
        return $this->audits->find($id) ?? throw new NotFoundException;
    }

    /** @return list<AuditLogEntry> */
    public function history(int $id): array
    {
        return $this->log->forSession(SaveOpdAudit::MODULE, $id);
    }
}
