<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Mra\BrowsePsychOpdAudits;
use App\Application\Mra\DeletePsychOpdAudit;
use App\Application\Mra\PsychOpdFormOptions;
use App\Application\Mra\SavePsychOpdAudit;
use App\Domain\Mra\AuditListFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\PsychOpdAuditRequest;
use App\Http\Resources\AuditorResource;
use App\Http\Resources\DepartmentResource;
use App\Http\Resources\ProfessionResource;
use App\Http\Resources\PsychOpdAuditResource;
use App\Http\Resources\PsychOpdAuditSummaryResource;
use App\Http\Resources\ScoringTopicResource;
use App\Http\Resources\StaffMemberResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class PsychOpdAuditController extends Controller
{
    private const PER_PAGE = [25, 50, 100];

    public function __construct(private BrowsePsychOpdAudits $browse) {}

    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->query('per_page', 25);
        $perPage = in_array($perPage, self::PER_PAGE, true) ? $perPage : 25;
        $page = max(1, (int) $request->query('page', 1));
        $result = $this->browse->page($this->filter($request), $page, $perPage);

        return response()->json([
            'data' => PsychOpdAuditSummaryResource::collection($result->items),
            'meta' => ['total' => $result->total, 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    public function export(Request $request): AnonymousResourceCollection
    {
        return PsychOpdAuditSummaryResource::collection($this->browse->export($this->filter($request)));
    }

    public function formOptions(PsychOpdFormOptions $options): JsonResponse
    {
        $o = $options->get();

        return response()->json(['data' => [
            'topics' => ScoringTopicResource::collection($o['topics']),
            'departments' => DepartmentResource::collection($o['departments']),
            'doctors' => StaffMemberResource::collection($o['doctors']),
            'nurses' => StaffMemberResource::collection($o['nurses']),
            'coders' => StaffMemberResource::collection($o['coders']),
            'professions' => ProfessionResource::collection($o['professions']),
            'auditors' => AuditorResource::collection($o['auditors']),
            'remarks' => (object) $o['remarks'],
        ]]);
    }

    public function show(int $id): PsychOpdAuditResource
    {
        return new PsychOpdAuditResource($this->browse->show($id), $this->browse->topics(), $this->browse->history($id));
    }

    public function store(PsychOpdAuditRequest $request, SavePsychOpdAudit $save): JsonResponse
    {
        $audit = $save->execute(null, $request->toAudit(), $request->user()->id);

        return new PsychOpdAuditResource($audit, $this->browse->topics())->response()->setStatusCode(201);
    }

    public function update(int $id, PsychOpdAuditRequest $request, SavePsychOpdAudit $save): PsychOpdAuditResource
    {
        $audit = $save->execute($id, $request->toAudit(), $request->user()->id);

        return new PsychOpdAuditResource($audit, $this->browse->topics(), $this->browse->history($id));
    }

    public function destroy(int $id, Request $request, DeletePsychOpdAudit $delete): Response
    {
        $delete->execute($id, $request->user()->id, $request->user()->role === 'admin');

        return response()->noContent();
    }

    private function filter(Request $request): AuditListFilter
    {
        $auditor = $request->query('auditor_id');
        $date = fn (string $key) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) ? (string) $request->query($key) : null;

        return new AuditListFilter(
            search: trim((string) $request->query('search', '')) ?: null,
            from: $date('from'),
            to: $date('to'),
            auditorId: is_numeric($auditor) ? (int) $auditor : null,
        );
    }
}
