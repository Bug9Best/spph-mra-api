<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Hait\BrowseHaitIcdAudits;
use App\Application\Hait\DeleteHaitIcdAudit;
use App\Application\Hait\HaitIcdFormOptions;
use App\Application\Hait\SaveHaitIcdAudit;
use App\Domain\Hait\HaitIcdAudit;
use App\Domain\Hait\HaitIcdFilter;
use App\Domain\Hait\HaitScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\HaitIcdAuditRequest;
use App\Http\Resources\DepartmentResource;
use App\Http\Resources\HaitIcdAuditResource;
use App\Http\Resources\HaitIcdSummaryResource;
use App\Http\Resources\HaitRoundResource;
use App\Http\Resources\StaffMemberResource;
use App\Http\Resources\WardResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The ICD audits on their own: every A2 and A4 in one list, and the standalone A2 / A4 form. */
class HaitIcdAuditController extends Controller
{
    private const PER_PAGE = [25, 50, 100, 200];

    public function __construct(private BrowseHaitIcdAudits $browse) {}

    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->query('per_page', 25);
        $perPage = in_array($perPage, self::PER_PAGE, true) ? $perPage : 25;
        $page = max(1, (int) $request->query('page', 1));
        $date = fn (string $key) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) ? (string) $request->query($key) : null;
        $result = $this->browse->page(new HaitIcdFilter(
            search: trim((string) $request->query('search', '')) ?: null,
            from: $date('from'),
            to: $date('to'),
            scope: HaitScope::tryFrom(strtoupper((string) $request->query('scope', ''))),
        ), $page, $perPage);

        return response()->json([
            'data' => HaitIcdSummaryResource::collection($result->items),
            'meta' => ['total' => $result->total, 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    public function formOptions(Request $request, HaitIcdFormOptions $options): JsonResponse
    {
        $round = $request->query('round_id');
        $scope = HaitScope::tryFrom(strtoupper((string) $request->query('scope', ''))) ?? HaitScope::Opd;
        $o = $options->get($scope, is_numeric($round) ? (int) $round : null);

        return response()->json(['data' => [
            'departments' => DepartmentResource::collection($o['departments']),
            'wards' => WardResource::collection($o['wards']),
            'doctors' => StaffMemberResource::collection($o['doctors']),
            'nurses' => StaffMemberResource::collection($o['nurses']),
            'coders' => StaffMemberResource::collection($o['coders']),
            'rounds' => HaitRoundResource::collection($o['rounds']),
            'icd_types' => $o['icd_types'],
            'reasons' => (object) $o['reasons'],
        ]]);
    }

    public function show(int $id): HaitIcdAuditResource
    {
        return $this->resource($this->browse->show($id));
    }

    public function store(HaitIcdAuditRequest $request, SaveHaitIcdAudit $save): JsonResponse
    {
        $audit = $save->execute(null, $request->toAudit(), $request->rows(), $request->user()->id);

        return $this->resource($audit)->response()->setStatusCode(201);
    }

    public function update(int $id, HaitIcdAuditRequest $request, SaveHaitIcdAudit $save): HaitIcdAuditResource
    {
        return $this->resource($save->execute($id, $request->toAudit(), $request->rows(), $request->user()->id));
    }

    public function destroy(int $id, Request $request, DeleteHaitIcdAudit $delete): Response
    {
        $delete->execute($id, $request->user()->id, $request->user()->role === 'admin');

        return response()->noContent();
    }

    private function resource(HaitIcdAudit $audit): HaitIcdAuditResource
    {
        return new HaitIcdAuditResource($audit, $this->browse->history($audit));
    }
}
