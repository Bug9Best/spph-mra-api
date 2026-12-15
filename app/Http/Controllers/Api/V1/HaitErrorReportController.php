<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Hait\HaitErrorReports;
use App\Domain\Hait\HaitScope;
use App\Domain\Shared\Clock;
use App\Http\Controllers\Concerns\ReadsReportPeriod;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The HAIT error and trend reports; ?scope=OPD|IPD, ?fy / ?start / ?end, ?round_id. A breakdown by coder or doctor
 * names people, so only admins get it (403 for others, as the legacy rl_require_admin).
 */
class HaitErrorReportController extends Controller
{
    use ReadsReportPeriod;

    public function __construct(private Clock $clock, private HaitErrorReports $reports) {}

    protected function clock(): Clock
    {
        return $this->clock;
    }

    public function pareto(Request $request): JsonResponse
    {
        $by = $this->choice($request, 'by', ['period', 'dept', 'ward', 'coder'], 'period');
        $this->guardPersonal($request, $by);
        $period = $this->period($request);

        return response()->json(['data' => $this->reports->pareto($this->scope($request), $period->start, $period->end, $this->roundId($request), $by)]);
    }

    public function pairs(Request $request): JsonResponse
    {
        $period = $this->period($request);
        $kind = $this->choice($request, 'kind', ['all', 'dx', 'proc'], 'all');

        return response()->json(['data' => $this->reports->pairs($this->scope($request), $period->start, $period->end, $this->roundId($request), $kind)]);
    }

    public function items(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        $by = $this->choice($request, 'by', ['dept', 'ward', 'doctor'], $scope === HaitScope::Ipd ? 'ward' : 'dept');
        $this->guardPersonal($request, $by);
        $period = $this->period($request);

        return response()->json(['data' => $this->reports->items($scope, $period->start, $period->end, $this->roundId($request), $by)]);
    }

    public function trend(Request $request): JsonResponse
    {
        $period = $this->period($request);
        $grain = $this->choice($request, 'grain', ['month', 'quarter'], 'month');

        return response()->json(['data' => $this->reports->trend($this->scope($request), $period->start, $period->end, $this->roundId($request), $grain)]);
    }

    private function guardPersonal(Request $request, string $by): void
    {
        if (HaitErrorReports::personal($by) && $request->user()->role !== 'admin') {
            abort(403, 'รายงานระดับบุคคลเปิดได้เฉพาะผู้ดูแลระบบ');
        }
    }

    /** @param list<string> $allowed */
    private function choice(Request $request, string $key, array $allowed, string $default): string
    {
        $value = (string) $request->query($key, $default);

        return in_array($value, $allowed, true) ? $value : $default;
    }

    private function scope(Request $request): HaitScope
    {
        return HaitScope::tryFrom(strtoupper((string) $request->query('scope'))) ?? HaitScope::Opd;
    }

    private function roundId(Request $request): ?int
    {
        return ((int) $request->query('round_id')) ?: null;
    }
}
