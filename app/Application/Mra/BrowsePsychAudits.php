<?php

namespace App\Application\Mra;

use App\Application\Shared\NotFoundException;
use App\Domain\Mra\AuditListFilter;
use App\Domain\Mra\AuditListPage;
use App\Domain\Mra\AuditLog;
use App\Domain\Mra\AuditLogEntry;
use App\Domain\Mra\IpdTopic;
use App\Domain\Mra\PsychAudit;
use App\Domain\Mra\PsychAuditRepository;
use App\Domain\Mra\PsychAuditSummary;

/** The read side of the Psych IPD audits: the list, its export, one audit with its history, and the topics. */
final class BrowsePsychAudits
{
    public function __construct(
        private PsychAuditRepository $audits,
        private AuditLog $log,
    ) {}

    /** @return AuditListPage<PsychAuditSummary> */
    public function page(AuditListFilter $filter, int $page, int $perPage): AuditListPage
    {
        return $this->audits->page($filter, max(1, $page), $perPage);
    }

    /** @return list<PsychAuditSummary> */
    public function export(AuditListFilter $filter): array
    {
        return $this->audits->export($filter);
    }

    /** @return list<IpdTopic> */
    public function topics(): array
    {
        return $this->audits->topics();
    }

    public function show(int $id): PsychAudit
    {
        return $this->audits->find($id) ?? throw new NotFoundException;
    }

    /** @return list<AuditLogEntry> */
    public function history(int $id): array
    {
        return $this->log->forSession(SavePsychAudit::MODULE, $id);
    }
}
