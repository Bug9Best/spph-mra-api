<?php

namespace App\Domain\Report;

/** A report's fiscal year and the date range it reads (by default the whole fiscal year). */
final class ReportPeriod
{
    public function __construct(
        public int $fiscalYear,
        public string $start,
        public string $end,
    ) {}

    public static function wholeYear(int $fiscalYear): self
    {
        $range = FiscalYear::range($fiscalYear);

        return new self($fiscalYear, $range['start'], $range['end']);
    }
}
