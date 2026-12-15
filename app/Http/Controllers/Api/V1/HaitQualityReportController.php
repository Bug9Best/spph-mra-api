<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Hait\HaitQualityReports;
use App\Domain\Hait\HaitScope;
use App\Domain\Shared\Clock;
use App\Http\Controllers\Concerns\ReadsReportPeriod;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The HAIT quality reports (units only, for everyone who may use HAIT); ?scope=OPD|IPD, ?fy / ?start / ?end, ?round_id. */
class HaitQualityReportController extends Controller
{
    use ReadsReportPeriod;

    public function __construct(private Clock $clock, private HaitQualityReports $reports) {}

    protected function clock(): Clock
    {
        return $this->clock;
    }

    public function accuracy(Request $request): JsonResponse
    {
        $period = $this->period($request);

        return response()->json(['data' => $this->reports->accuracy(
            $this->scope($request), $period->start, $period->end, $this->roundId($request), (string) $request->query('by', 'dept'),
        )]);
    }

    public function clinicCompare(Request $request): JsonResponse
    {
        $period = $this->period($request);

        return response()->json(['data' => $this->reports->clinicCompare(
            $this->scope($request), $period->start, $period->end, $this->roundId($request),
            (string) $request->query('by', 'dept'), (string) $request->query('sort', 'record'),
        )]);
    }

    /** No ?round_id opens on the default round; round_id=0 means every round. */
    public function summary(Request $request): JsonResponse
    {
        $period = $this->period($request);
        $asked = $request->query->has('round_id') ? (int) $request->query('round_id') : null;

        return response()->json(['data' => $this->reports->summary($this->scope($request), $period->start, $period->end, $asked)]);
    }

    public function saveNote(Request $request): Response
    {
        $max = HaitQualityReports::NOTE_MAX;
        $v = $request->validate([
            'scope' => ['required', 'in:OPD,IPD'],
            'round_id' => ['nullable', 'integer'],
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
            'problem' => ['nullable', 'string', "max:$max"],
            'cause' => ['nullable', 'string', "max:$max"],
            'solution' => ['nullable', 'string', "max:$max"],
        ]);
        $this->reports->saveNote(
            HaitScope::from($v['scope']), ((int) ($v['round_id'] ?? 0)) ?: null, $v['start'], $v['end'],
            (string) ($v['problem'] ?? ''), (string) ($v['cause'] ?? ''), (string) ($v['solution'] ?? ''), $request->user()->id,
        );

        return response()->noContent();
    }

    public function execSummary(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->reports->execSummary($this->scope($request), $this->roundId($request))]);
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
