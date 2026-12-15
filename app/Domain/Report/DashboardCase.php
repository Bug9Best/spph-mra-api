<?php

namespace App\Domain\Report;

/** One scored MRA audit (IPD or OPD head row) as the home dashboard reads it. */
final class DashboardCase
{
    /** @param  list<string>  $findings */
    public function __construct(
        public int $id,
        public ?string $date,
        public float $percent,
        public ?string $wardName = null,
        public array $findings = [],
    ) {}
}
