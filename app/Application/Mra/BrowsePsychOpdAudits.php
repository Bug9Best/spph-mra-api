<?php

namespace App\Application\Mra;

use App\Application\Shared\NotFoundException;
use App\Domain\Mra\AuditListFilter;
use App\Domain\Mra\AuditListPage;
use App\Domain\Mra\AuditLog;
use App\Domain\Mra\AuditLogEntry;
use App\Domain\Mra\OpdTopic;
use App\Domain\Mra\PsychOpdAudit;
use App\Domain\Mra\PsychOpdAuditRepository;
use App\Domain\Mra\PsychOpdAuditSummary;

/** The read side of the Psych OPD audits: the list, its export, one audit with its history, and the topics. */
final class BrowsePsychOpdAudits
{
    public function __construct(
        private PsychOpdAuditRepository $audits,
        private AuditLog $log,
    ) {}

    /** @return AuditListPage<PsychOpdAuditSummary> */
    public function page(AuditListFilter $filter, int $page, int $perPage): AuditListPage
    {
        return $this->audits->page($filter, max(1, $page), $perPage);
    }

    /** @return list<PsychOpdAuditSummary> */
    public function export(AuditListFilter $filter): array
    {
        return $this->audits->export($filter);
    }

    /** @return list<OpdTopic> */
    public function topics(): array
    {
        return $this->audits->topics();
    }

    public function show(int $id): PsychOpdAudit
    {
        return $this->audits->find($id) ?? throw new NotFoundException;
    }

    /** @return list<AuditLogEntry> */
    public function history(int $id): array
    {
        return $this->log->forSession(SavePsychOpdAudit::MODULE, $id);
    }
}
