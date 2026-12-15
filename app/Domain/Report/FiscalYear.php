<?php

namespace App\Domain\Report;

/** The Thai fiscal year: 1 October - 30 September, named by its Buddhist-era end year. */
final class FiscalYear
{
    /** Months in fiscal order, October first. */
    public const MONTHS = [10, 11, 12, 1, 2, 3, 4, 5, 6, 7, 8, 9];

    public static function of(string $date): int
    {
        $year = (int) substr($date, 0, 4);
        $month = (int) substr($date, 5, 2);

        return ($month >= 10 ? $year + 1 : $year) + 543;
    }

    /** @return array{start: string, end: string} */
    public static function range(int $fiscalYear): array
    {
        $end = $fiscalYear - 543;

        return ['start' => ($end - 1).'-10-01', 'end' => $end.'-09-30'];
    }

    /** 1 for October-December ... 4 for July-September. */
    public static function quarter(string $date): int
    {
        $month = (int) substr($date, 5, 2);

        return $month >= 10 ? 1 : intdiv($month - 1, 3) + 2;
    }

    /** 0 for October ... 11 for September. */
    public static function monthIndex(string $date): int
    {
        return (int) array_search((int) substr($date, 5, 2), self::MONTHS, true);
    }
}
