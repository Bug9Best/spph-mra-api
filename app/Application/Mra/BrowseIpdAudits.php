<?php

namespace App\Application\Mra;

use App\Application\Shared\NotFoundException;
use App\Domain\Master\StaffMember;
use App\Domain\Mra\AuditListFilter;
use App\Domain\Mra\AuditListPage;
use App\Domain\Mra\AuditLog;
use App\Domain\Mra\AuditLogEntry;
use App\Domain\Mra\IpdAudit;
use App\Domain\Mra\IpdAuditRepository;
use App\Domain\Mra\IpdAuditSummary;
use App\Domain\Mra\IpdTopic;

/** The read side of the IPD audits: the list, its export, one audit with its history, and the topics. */
final class BrowseIpdAudits
{
    public function __construct(
        private IpdAuditRepository $audits,
        private AuditLog $log,
    ) {}

    /** @return AuditListPage<IpdAuditSummary> */
    public function page(AuditListFilter $filter, int $page, int $perPage): AuditListPage
    {
        return $this->audits->page($filter, max(1, $page), $perPage);
    }

    /** @return list<IpdAuditSummary> */
    public function export(AuditListFilter $filter): array
    {
        return $this->audits->export($filter);
    }

    /** @return list<StaffMember> */
    public function auditors(): array
    {
        return $this->audits->auditorsInUse();
    }

    /** @return list<IpdTopic> */
    public function topics(): array
    {
        return $this->audits->topics();
    }

    public function show(int $id): IpdAudit
    {
        return $this->audits->find($id) ?? throw new NotFoundException;
    }

    /** @return list<AuditLogEntry> */
    public function history(int $id): array
    {
        return $this->log->forSession(SaveIpdAudit::MODULE, $id);
    }
}
