<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Report\PsychDashboard;
use App\Domain\Report\FiscalYear;
use App\Domain\Shared\Clock;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** The Psych dashboard: all Psych IPD and OPD audits; the fiscal-year comparison ends at the current year. */
class PsychDashboardController extends Controller
{
    public function __invoke(PsychDashboard $dashboard, Clock $clock): JsonResponse
    {
        $fiscalYear = FiscalYear::of($clock->now()->format('Y-m-d'));

        return response()->json(['data' => ['fiscal_year' => $fiscalYear, ...$dashboard->run($fiscalYear)]]);
    }
}
