<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Hait\HaitOpdReports;
use App\Domain\Shared\Clock;
use App\Http\Controllers\Concerns\ReadsReportPeriod;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The older OPD pages; ?fy / ?start / ?end. The two code lists show HN and names, so only admins get them
 * (403 for others, as the legacy rl_require_admin).
 */
class HaitOpdReportController extends Controller
{
    use ReadsReportPeriod;

    private const PER_PAGE = [25, 50, 100];

    private const RESULTS = ['Y', 'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];

    public function __construct(private Clock $clock, private HaitOpdReports $reports) {}

    protected function clock(): Clock
    {
        return $this->clock;
    }

    public function dashboard(Request $request): JsonResponse
    {
        $period = $this->period($request);

        return response()->json(['data' => $this->reports->dashboard($period->start, $period->end)]);
    }

    public function codeSheet(Request $request): JsonResponse
    {
        $this->guardAdmin($request);
        $period = $this->period($request);

        return response()->json(['data' => $this->reports->codeSheet($period->start, $period->end)]);
    }

    /** ?search (HN, VN, name), ?result (Y or a letter), ?page, ?per_page 25 / 50 / 100 / all. */
    public function codes(Request $request): JsonResponse
    {
        $this->guardAdmin($request);
        $period = $this->period($request);
        $all = $request->query('per_page') === 'all';
        $perPage = (int) $request->query('per_page', 25);
        $perPage = $all ? null : (in_array($perPage, self::PER_PAGE, true) ? $perPage : 25);
        $page = $all ? 1 : max(1, (int) $request->query('page', 1));
        $result = strtoupper((string) $request->query('result', ''));
        $out = $this->reports->codes(
            $period->start,
            $period->end,
            trim((string) $request->query('search', '')) ?: null,
            in_array($result, self::RESULTS, true) ? $result : null,
            $page,
            $perPage,
        );

        return response()->json([
            'data' => $out['rows'],
            'meta' => ['total' => $out['total'], 'page' => $page, 'per_page' => $perPage ?? 'all'],
        ]);
    }

    private function guardAdmin(Request $request): void
    {
        if ($request->user()->role !== 'admin') {
            abort(403, 'รายการรายเคสมี HN และชื่อผู้ป่วย เปิดได้เฉพาะผู้ดูแลระบบ');
        }
    }
}
