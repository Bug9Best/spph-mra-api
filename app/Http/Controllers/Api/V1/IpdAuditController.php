<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Mra\BrowseIpdAudits;
use App\Application\Mra\CheckDuplicates;
use App\Application\Mra\DeleteIpdAudit;
use App\Application\Mra\IpdFormOptions;
use App\Application\Mra\SaveIpdAudit;
use App\Domain\Mra\AuditListFilter;
use App\Domain\Mra\DuplicateSystem;
use App\Http\Controllers\Controller;
use App\Http\Requests\IpdAuditRequest;
use App\Http\Resources\DepartmentResource;
use App\Http\Resources\IpdAuditResource;
use App\Http\Resources\IpdAuditSummaryResource;
use App\Http\Resources\ScoringTopicResource;
use App\Http\Resources\StaffMemberResource;
use App\Http\Resources\WardResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class IpdAuditController extends Controller
{
    private const PER_PAGE = [25, 50, 100];

    public function __construct(private BrowseIpdAudits $browse) {}

    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->query('per_page', 25);
        $perPage = in_array($perPage, self::PER_PAGE, true) ? $perPage : 25;
        $page = max(1, (int) $request->query('page', 1));
        $result = $this->browse->page($this->filter($request), $page, $perPage);

        return response()->json([
            'data' => IpdAuditSummaryResource::collection($result->items),
            'meta' => ['total' => $result->total, 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    public function export(Request $request): AnonymousResourceCollection
    {
        return IpdAuditSummaryResource::collection($this->browse->export($this->filter($request)));
    }

    public function auditors(): AnonymousResourceCollection
    {
        return StaffMemberResource::collection($this->browse->auditors());
    }

    public function topics(): AnonymousResourceCollection
    {
        return ScoringTopicResource::collection($this->browse->topics());
    }

    public function formOptions(IpdFormOptions $options): JsonResponse
    {
        $o = $options->get();

        return response()->json(['data' => [
            'topics' => ScoringTopicResource::collection($o['topics']),
            'departments' => DepartmentResource::collection($o['departments']),
            'wards' => WardResource::collection($o['wards']),
            'doctors' => StaffMemberResource::collection($o['doctors']),
            'nurses' => StaffMemberResource::collection($o['nurses']),
            'remarks' => (object) $o['remarks'],
        ]]);
    }

    public function duplicates(Request $request, CheckDuplicates $check): JsonResponse
    {
        $report = $check->execute(
            DuplicateSystem::MraIpd,
            (string) $request->query('hn', ''),
            (string) $request->query('an', ''),
            (string) $request->query('name', ''),
            (int) $request->query('exclude', 0),
            $request->user()->role === 'admin',
        );

        return response()->json(['data' => [
            'encounters' => $report->encounters,
            'repeat_hn' => $report->repeatHn,
            'other_names' => $report->otherNames,
        ]]);
    }

    public function show(int $id): IpdAuditResource
    {
        return new IpdAuditResource($this->browse->show($id), $this->browse->topics(), $this->browse->history($id));
    }

    public function store(IpdAuditRequest $request, SaveIpdAudit $save): JsonResponse
    {
        $audit = $save->execute(null, $request->toAudit(), $request->user()->id);

        return new IpdAuditResource($audit, $this->browse->topics())->response()->setStatusCode(201);
    }

    public function update(int $id, IpdAuditRequest $request, SaveIpdAudit $save): IpdAuditResource
    {
        $audit = $save->execute($id, $request->toAudit(), $request->user()->id);

        return new IpdAuditResource($audit, $this->browse->topics(), $this->browse->history($id));
    }

    public function destroy(int $id, Request $request, DeleteIpdAudit $delete): Response
    {
        $delete->execute($id, $request->user()->id, $request->user()->role === 'admin');

        return response()->noContent();
    }

    private function filter(Request $request): AuditListFilter
    {
        $date = fn (string $key) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) ? (string) $request->query($key) : null;
        $auditor = $request->query('auditor_id');

        return new AuditListFilter(
            search: trim((string) $request->query('search', '')) ?: null,
            from: $date('from'),
            to: $date('to'),
            auditorId: is_numeric($auditor) ? (int) $auditor : null,
        );
    }
}
