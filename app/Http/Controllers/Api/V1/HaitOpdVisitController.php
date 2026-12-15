<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Hait\BrowseHaitOpdVisits;
use App\Application\Hait\DeleteHaitOpdVisit;
use App\Application\Hait\HaitOpdFormOptions;
use App\Application\Hait\SaveHaitOpdVisit;
use App\Domain\Hait\HaitOpdVisit;
use App\Domain\Hait\HaitVisitFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\HaitOpdVisitRequest;
use App\Http\Resources\DepartmentResource;
use App\Http\Resources\HaitOpdVisitResource;
use App\Http\Resources\HaitOpdVisitSummaryResource;
use App\Http\Resources\HaitRoundResource;
use App\Http\Resources\HaitTopicResource;
use App\Http\Resources\StaffMemberResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** HAIT OPD visits: the A1 record-quality and A2 ICD forms of one outpatient visit. */
class HaitOpdVisitController extends Controller
{
    private const PER_PAGE = [25, 50, 100, 200];

    public function __construct(private BrowseHaitOpdVisits $browse) {}

    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->query('per_page', 25);
        $perPage = in_array($perPage, self::PER_PAGE, true) ? $perPage : 25;
        $page = max(1, (int) $request->query('page', 1));
        $result = $this->browse->page($this->filter($request), $page, $perPage);

        return response()->json([
            'data' => HaitOpdVisitSummaryResource::collection($result->items),
            'meta' => ['total' => $result->total, 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    public function export(Request $request): AnonymousResourceCollection
    {
        return HaitOpdVisitSummaryResource::collection($this->browse->export($this->filter($request)));
    }

    public function formOptions(Request $request, HaitOpdFormOptions $options): JsonResponse
    {
        $round = $request->query('round_id');
        $o = $options->get(is_numeric($round) ? (int) $round : null);

        return response()->json(['data' => [
            'topics' => HaitTopicResource::collection($o['topics']),
            'departments' => DepartmentResource::collection($o['departments']),
            'doctors' => StaffMemberResource::collection($o['doctors']),
            'nurses' => StaffMemberResource::collection($o['nurses']),
            'coders' => StaffMemberResource::collection($o['coders']),
            'rounds' => HaitRoundResource::collection($o['rounds']),
            'remarks' => (object) $o['remarks'],
            'icd_types' => $o['icd_types'],
            'reasons' => (object) $o['reasons'],
            'pass_percent' => $o['pass_percent'],
        ]]);
    }

    public function show(int $id): HaitOpdVisitResource
    {
        $visit = $this->browse->show($id);

        return new HaitOpdVisitResource($visit, $this->browse->history($visit));
    }

    public function store(HaitOpdVisitRequest $request, SaveHaitOpdVisit $save): JsonResponse
    {
        $visit = $save->execute(null, $request->toVisit(), $request->a1Scores(), $request->icdRows(), $request->user()->id);

        return $this->resource($visit)->response()->setStatusCode(201);
    }

    public function update(int $id, HaitOpdVisitRequest $request, SaveHaitOpdVisit $save): HaitOpdVisitResource
    {
        return $this->resource($save->execute($id, $request->toVisit(), $request->a1Scores(), $request->icdRows(), $request->user()->id));
    }

    public function destroy(int $id, Request $request, DeleteHaitOpdVisit $delete): Response
    {
        $delete->execute($id, $request->user()->id, $request->user()->role === 'admin');

        return response()->noContent();
    }

    private function resource(HaitOpdVisit $visit): HaitOpdVisitResource
    {
        return new HaitOpdVisitResource($visit, $this->browse->history($visit));
    }

    private function filter(Request $request): HaitVisitFilter
    {
        $date = fn (string $key) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) ? (string) $request->query($key) : null;
        $has = (string) $request->query('has', '');

        return new HaitVisitFilter(
            search: trim((string) $request->query('search', '')) ?: null,
            from: $date('from'),
            to: $date('to'),
            withA1: $has === 'a1',
            withIcd: $has === 'icd',
        );
    }
}
