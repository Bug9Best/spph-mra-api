<?php

namespace App\Application\Hait;

use App\Application\Shared\NotFoundException;
use App\Domain\Hait\HaitIpdCase;
use App\Domain\Hait\HaitIpdFilter;
use App\Domain\Hait\HaitIpdRepository;
use App\Domain\Hait\HaitIpdSummary;
use App\Domain\Hait\HaitScope;
use App\Domain\Mra\AuditListPage;
use App\Domain\Mra\AuditLog;
use App\Domain\Mra\AuditLogEntry;

/** The read side of the IPD cases: the list, its export, one case and both forms' history. */
final class BrowseHaitIpdCases
{
    public function __construct(
        private HaitIpdRepository $cases,
        private AuditLog $log,
    ) {}

    /** @return AuditListPage<HaitIpdSummary> */
    public function page(HaitIpdFilter $filter, int $page, int $perPage): AuditListPage
    {
        return $this->cases->page($filter, max(1, $page), $perPage);
    }

    /** @return list<HaitIpdSummary> */
    public function export(HaitIpdFilter $filter): array
    {
        return $this->cases->export($filter);
    }

    public function show(int $id): HaitIpdCase
    {
        return $this->cases->find($id) ?? throw new NotFoundException;
    }

    /** Both forms' changes, newest first, each tagged a3 or icd. @return list<array{part: string, entry: AuditLogEntry}> */
    public function history(HaitIpdCase $case): array
    {
        $entries = [];
        foreach ($this->log->forSession(HaitScope::Ipd->recordModule(), (int) $case->id) as $entry) {
            $entries[] = ['part' => 'a3', 'entry' => $entry];
        }
        if ($case->icdId !== null) {
            foreach ($this->log->forSession(HaitScope::Ipd->icdModule(), $case->icdId) as $entry) {
                $entries[] = ['part' => 'icd', 'entry' => $entry];
            }
        }
        usort($entries, fn (array $a, array $b) => strcmp($b['entry']->timestamp, $a['entry']->timestamp));

        return $entries;
    }
}
