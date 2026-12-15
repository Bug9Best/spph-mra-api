<?php

namespace App\Application\Hait;

use App\Application\Shared\NotFoundException;
use App\Domain\Hait\HaitIcdAudit;
use App\Domain\Hait\HaitIcdFilter;
use App\Domain\Hait\HaitIcdRepository;
use App\Domain\Hait\HaitIcdSummary;
use App\Domain\Mra\AuditListPage;
use App\Domain\Mra\AuditLog;
use App\Domain\Mra\AuditLogEntry;

/** The read side of the ICD audits: the list of every A2 and A4, one audit, and its accuracy history. */
final class BrowseHaitIcdAudits
{
    public function __construct(
        private HaitIcdRepository $audits,
        private AuditLog $log,
    ) {}

    /** @return AuditListPage<HaitIcdSummary> */
    public function page(HaitIcdFilter $filter, int $page, int $perPage): AuditListPage
    {
        return $this->audits->page($filter, max(1, $page), $perPage);
    }

    public function show(int $id): HaitIcdAudit
    {
        return $this->audits->find($id) ?? throw new NotFoundException;
    }

    /** @return list<AuditLogEntry> */
    public function history(HaitIcdAudit $audit): array
    {
        return $audit->id === null ? [] : $this->log->forSession($audit->scope->icdModule(), $audit->id);
    }
}
