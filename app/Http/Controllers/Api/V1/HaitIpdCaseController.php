<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Hait\BrowseHaitIpdCases;
use App\Application\Hait\DeleteHaitIpdCase;
use App\Application\Hait\HaitIpdFormOptions;
use App\Application\Hait\SaveHaitIpdCase;
use App\Domain\Hait\HaitIpdCase;
use App\Domain\Hait\HaitIpdFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\HaitIpdCaseRequest;
use App\Http\Resources\DepartmentResource;
use App\Http\Resources\HaitIpdCaseResource;
use App\Http\Resources\HaitIpdSummaryResource;
use App\Http\Resources\HaitRoundResource;
use App\Http\Resources\HaitTopicResource;
use App\Http\Resources\StaffMemberResource;
use App\Http\Resources\WardResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** HAIT IPD cases: the A3 record-quality and A4 ICD forms of one admission. */
class HaitIpdCaseController extends Controller
{
    private const PER_PAGE = [25, 50, 100, 200];

    public function __construct(private BrowseHaitIpdCases $browse) {}

    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->query('per_page', 25);
        $perPage = in_array($perPage, self::PER_PAGE, true) ? $perPage : 25;
        $page = max(1, (int) $request->query('page', 1));
        $result = $this->browse->page($this->filter($request), $page, $perPage);

        return response()->json([
            'data' => HaitIpdSummaryResource::collection($result->items),
            'meta' => ['total' => $result->total, 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    public function export(Request $request): AnonymousResourceCollection
    {
        return HaitIpdSummaryResource::collection($this->browse->export($this->filter($request)));
    }

    public function formOptions(Request $request, HaitIpdFormOptions $options): JsonResponse
    {
        $round = $request->query('round_id');
        $o = $options->get(is_numeric($round) ? (int) $round : null);

        return response()->json(['data' => [
            'topics' => HaitTopicResource::collection($o['topics']),
            'departments' => DepartmentResource::collection($o['departments']),
            'wards' => WardResource::collection($o['wards']),
            'doctors' => StaffMemberResource::collection($o['doctors']),
            'nurses' => StaffMemberResource::collection($o['nurses']),
            'coders' => StaffMemberResource::collection($o['coders']),
            'rounds' => HaitRoundResource::collection($o['rounds']),
            'icd_types' => $o['icd_types'],
            'reasons' => (object) $o['reasons'],
            'pass_percent' => $o['pass_percent'],
        ]]);
    }

    public function show(int $id): HaitIpdCaseResource
    {
        return $this->resource($this->browse->show($id));
    }

    public function store(HaitIpdCaseRequest $request, SaveHaitIpdCase $save): JsonResponse
    {
        $case = $save->execute(null, $request->toCase(), $request->a3Scores(), $request->icdRows(), $request->user()->id);

        return $this->resource($case)->response()->setStatusCode(201);
    }

    public function update(int $id, HaitIpdCaseRequest $request, SaveHaitIpdCase $save): HaitIpdCaseResource
    {
        return $this->resource($save->execute($id, $request->toCase(), $request->a3Scores(), $request->icdRows(), $request->user()->id));
    }

    public function destroy(int $id, Request $request, DeleteHaitIpdCase $delete): Response
    {
        $delete->execute($id, $request->user()->id, $request->user()->role === 'admin');

        return response()->noContent();
    }

    private function resource(HaitIpdCase $case): HaitIpdCaseResource
    {
        return new HaitIpdCaseResource($case, $this->browse->history($case));
    }

    private function filter(Request $request): HaitIpdFilter
    {
        $date = fn (string $key) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) ? (string) $request->query($key) : null;
        $id = fn (string $key) => (int) $request->query($key) > 0 ? (int) $request->query($key) : null;

        return new HaitIpdFilter(
            search: trim((string) $request->query('search', '')) ?: null,
            from: $date('from'),
            to: $date('to'),
            wardId: $id('ward_id'),
            doctorId: $id('doctor_id'),
            roundId: $id('round_id'),
        );
    }
}
