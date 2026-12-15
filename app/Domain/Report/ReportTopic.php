<?php

namespace App\Domain\Report;

/** A topic as the reports name it, with its criteria count from the master table. */
final class ReportTopic
{
    public function __construct(
        public int $id,
        public string $name,
        public int $maxCriteria,
        public bool $canBeNa,
    ) {}
}
