<?php

namespace App\Http\Controllers\Concerns;

use App\Domain\Report\FiscalYear;
use App\Domain\Report\ReportPeriod;
use App\Domain\Shared\Clock;
use Illuminate\Http\Request;

/** The report filter bars' period, for controllers that hold a Clock. */
trait ReadsReportPeriod
{
    abstract protected function clock(): Clock;

    /** ?fy (Buddhist era, default the current one) and ?start / ?end (default the fiscal year's ends, swapped if reversed). */
    private function period(Request $request): ReportPeriod
    {
        $fy = (int) $request->query('fy');
        if ($fy < 2500 || $fy > 2700) {
            $fy = FiscalYear::of($this->clock()->now()->format('Y-m-d'));
        }
        $range = FiscalYear::range($fy);
        $date = fn (string $key, string $default) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) ? (string) $request->query($key) : $default;
        $start = $date('start', $range['start']);
        $end = $date('end', $range['end']);

        return $start <= $end ? new ReportPeriod($fy, $start, $end) : new ReportPeriod($fy, $end, $start);
    }
}
