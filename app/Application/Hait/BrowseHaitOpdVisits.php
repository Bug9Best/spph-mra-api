<?php

namespace App\Application\Hait;

use App\Application\Shared\NotFoundException;
use App\Domain\Hait\HaitOpdRepository;
use App\Domain\Hait\HaitOpdVisit;
use App\Domain\Hait\HaitOpdVisitSummary;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\HaitTopic;
use App\Domain\Hait\HaitVisitFilter;
use App\Domain\Mra\AuditListPage;
use App\Domain\Mra\AuditLog;
use App\Domain\Mra\AuditLogEntry;

/** The read side of the HAIT OPD visits: the lists, their export, one visit, its forms' history and the A1 topics. */
final class BrowseHaitOpdVisits
{
    public function __construct(
        private HaitOpdRepository $visits,
        private AuditLog $log,
    ) {}

    /** @return AuditListPage<HaitOpdVisitSummary> */
    public function page(HaitVisitFilter $filter, int $page, int $perPage): AuditListPage
    {
        return $this->visits->page($filter, max(1, $page), $perPage);
    }

    /** @return list<HaitOpdVisitSummary> */
    public function export(HaitVisitFilter $filter): array
    {
        return $this->visits->export($filter);
    }

    public function show(int $id): HaitOpdVisit
    {
        return $this->visits->find($id) ?? throw new NotFoundException;
    }

    /** @return list<HaitTopic> */
    public function topics(): array
    {
        return $this->visits->topics(HaitScope::Opd);
    }

    /** Both forms' changes, newest first, each tagged a1 or icd. @return list<array{part: string, entry: AuditLogEntry}> */
    public function history(HaitOpdVisit $visit): array
    {
        $entries = [];
        if ($visit->a1Id !== null) {
            foreach ($this->log->forSession(HaitScope::Opd->recordModule(), $visit->a1Id) as $entry) {
                $entries[] = ['part' => 'a1', 'entry' => $entry];
            }
        }
        if ($visit->icdId !== null) {
            foreach ($this->log->forSession(HaitScope::Opd->icdModule(), $visit->icdId) as $entry) {
                $entries[] = ['part' => 'icd', 'entry' => $entry];
            }
        }
        usort($entries, fn (array $a, array $b) => strcmp($b['entry']->timestamp, $a['entry']->timestamp));

        return $entries;
    }
}
