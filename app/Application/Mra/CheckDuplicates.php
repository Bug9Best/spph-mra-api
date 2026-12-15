<?php

namespace App\Application\Mra;

use App\Domain\Mra\DuplicateChecker;
use App\Domain\Mra\DuplicateReport;
use App\Domain\Mra\DuplicateSystem;

/** Warns about a duplicate while a case is typed. Only admins see the other names an HN was saved under. */
final class CheckDuplicates
{
    public function __construct(private DuplicateChecker $checker) {}

    public function execute(DuplicateSystem $system, string $hn, string $key, string $name, int $excludeId, bool $actorIsAdmin): DuplicateReport
    {
        $report = $this->checker->check($system, mb_substr(trim($hn), 0, 40), mb_substr(trim($key), 0, 40), mb_substr(trim($name), 0, 255), $excludeId);
        if (! $actorIsAdmin) {
            $report->otherNames = array_fill(0, count($report->otherNames), '');
        }

        return $report;
    }
}
