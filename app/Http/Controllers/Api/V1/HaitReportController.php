<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Hait\HaitTrackingReports;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\Report\HaitReportRepository;
use App\Domain\Shared\Clock;
use App\Http\Controllers\Concerns\ReadsReportPeriod;
use App\Http\Controllers\Controller;
use App\Http\Resources\HaitQuotaProgressResource;
use App\Http\Resources\HaitSamplingRoundResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The HAIT reports; ?fy / ?start / ?end as the MRA reports. The agreement report sits behind the admin middleware. */
class HaitReportController extends Controller
{
    use ReadsReportPeriod;

    public function __construct(private Clock $clock, private HaitTrackingReports $reports) {}

    protected function clock(): Clock
    {
        return $this->clock;
    }

    /** The fiscal year to open on and every round, for the filter bars. */
    public function options(HaitReportRepository $repository): JsonResponse
    {
        $rounds = $repository->roundsOverlapping('0000-01-01', '9999-12-31', null, null, true);

        return response()->json(['data' => [
            'fiscal_year' => $this->reports->defaultFiscalYear(),
            'rounds' => array_map(fn (array $r) => ['id' => $r['id'], 'name' => $r['name'], 'scope' => $r['scope'], 'status' => $r['status']], $rounds),
        ]]);
    }

    public function roundProgress(Request $request): JsonResponse
    {
        $period = $this->period($request);
        $roundId = (int) $request->query('round_id') ?: null;
        $r = $this->reports->roundProgress($period->start, $period->end, $roundId);

        return response()->json(['data' => [
            'rounds' => array_map(fn (array $x) => ['id' => $x['id'], 'name' => $x['name'], 'scope' => $x['scope'], 'status' => $x['status']], $r['rounds']),
            'round' => $r['round'] === null ? null : new HaitSamplingRoundResource($r['round']),
            'progress' => HaitQuotaProgressResource::collection($r['progress']),
        ]]);
    }

    public function roundCompare(Request $request): JsonResponse
    {
        $period = $this->period($request);

        return response()->json(['data' => ['rounds' => $this->reports->roundCompare($period->start, $period->end, $this->scope($request))]]);
    }

    public function actionStatus(Request $request): JsonResponse
    {
        $period = $this->period($request);

        return response()->json(['data' => $this->reports->actionStatus($period->start, $period->end, $this->scope($request))]);
    }

    public function agreement(Request $request): JsonResponse
    {
        $period = $this->period($request);

        return response()->json(['data' => $this->reports->agreement(
            $this->scope($request) ?? HaitScope::Opd,
            $period->start,
            $period->end,
            (int) $request->query('round_id') ?: null,
        )]);
    }

    private function scope(Request $request): ?HaitScope
    {
        return HaitScope::tryFrom(strtoupper((string) $request->query('scope')));
    }
}
