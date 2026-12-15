<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Report\MraDashboard;
use App\Domain\Report\FiscalYear;
use App\Domain\Shared\Clock;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The home dashboard: MRA IPD and OPD audits of ?fy (a Buddhist-era fiscal year; 0 for every year; default the current one). */
class MraDashboardController extends Controller
{
    public function __invoke(Request $request, MraDashboard $dashboard, Clock $clock): JsonResponse
    {
        $current = FiscalYear::of($clock->now()->format('Y-m-d'));
        $request->validate(['fy' => ['nullable', 'integer', 'min:0', 'max:3000']]);
        $fy = $request->has('fy') ? (int) $request->query('fy') : $current;

        return response()->json(['data' => [
            'fiscal_year' => $current,
            'selected' => $fy,
            ...$dashboard->run($fy > 0 ? $fy : null, $current),
        ]]);
    }
}
