<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Report\AuditorReport;
use App\Application\Report\AuditTrail;
use App\Application\Report\CriteriaScoreReport;
use App\Application\Report\DefectList;
use App\Application\Report\DepartmentComparison;
use App\Application\Report\DoctorReport;
use App\Application\Report\IssueRanking;
use App\Application\Report\ItemAnalysis;
use App\Application\Report\LeadTimeReport;
use App\Application\Report\MissingNoNaReport;
use App\Application\Report\OpdBacklog;
use App\Application\Report\OpdFindingsReport;
use App\Application\Report\OpdVisitTypeReport;
use App\Application\Report\QuarterlySummary;
use App\Application\Report\TrendReport;
use App\Application\Report\UnitReport;
use App\Domain\Report\AuditModule;
use App\Domain\Report\FiscalYear;
use App\Domain\Report\ReportSource;
use App\Domain\Shared\Clock;
use App\Http\Controllers\Concerns\ReadsReportPeriod;
use App\Http\Controllers\Controller;
use App\Http\Resources\StaffMemberResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The MRA report set; {module} is ipd or opd. Person-level reports sit behind the admin middleware (see routes). */
class MraReportController extends Controller
{
    use ReadsReportPeriod;

    public function __construct(private Clock $clock) {}

    protected function clock(): Clock
    {
        return $this->clock;
    }

    /** What the filter bars offer: the current fiscal year and the module's wards or clinics. */
    public function options(string $module, ReportSource $source): JsonResponse
    {
        return response()->json(['data' => [
            'fiscal_year' => FiscalYear::of($this->clock->now()->format('Y-m-d')),
            'units' => StaffMemberResource::collection($source->units(AuditModule::from($module))),
        ]]);
    }

    public function quarterly(string $module, Request $request, QuarterlySummary $report): JsonResponse
    {
        return $this->data($report->run(AuditModule::from($module), $this->period($request)->fiscalYear));
    }

    public function trend(string $module, Request $request, TrendReport $report): JsonResponse
    {
        return $this->data($report->run(AuditModule::from($module), $this->period($request)->fiscalYear, (int) $request->query('compare', 2)));
    }

    public function criteria(string $module, Request $request, CriteriaScoreReport $report): JsonResponse
    {
        return $this->data($report->run(AuditModule::from($module), $this->period($request)));
    }

    public function missingNoNa(string $module, Request $request, MissingNoNaReport $report): JsonResponse
    {
        return $this->data($report->run(AuditModule::from($module), $this->period($request), $this->unit($request), $this->isAdmin($request)));
    }

    /** ?basis=topic ranks whole topics instead of single issues. */
    public function issues(string $module, Request $request, IssueRanking $report): JsonResponse
    {
        return $this->data($report->run(AuditModule::from($module), $this->period($request), $this->unit($request), $request->query('basis') === 'topic'));
    }

    public function items(string $module, Request $request, ItemAnalysis $report): JsonResponse
    {
        return $this->data($report->run(AuditModule::from($module), $this->period($request), $this->unit($request)));
    }

    /** ?sort=pct_desc (default), pct_asc or cases. */
    public function units(string $module, Request $request, UnitReport $report): JsonResponse
    {
        $sort = in_array($request->query('sort'), UnitReport::SORTS, true) ? (string) $request->query('sort') : 'pct_desc';

        return $this->data($report->run(AuditModule::from($module), $this->period($request), $sort));
    }

    /** Admins only. ?min (1-50, default 5) cases before a doctor is rated; ?sort=pct_asc (default), pct_desc or cases. */
    public function doctors(string $module, Request $request, DoctorReport $report): JsonResponse
    {
        $sort = in_array($request->query('sort'), DoctorReport::SORTS, true) ? (string) $request->query('sort') : 'pct_asc';

        return $this->data($report->run(AuditModule::from($module), $this->period($request), $this->minCases($request), $sort));
    }

    /** Admins only. ?min as for doctors. */
    public function auditors(string $module, Request $request, AuditorReport $report): JsonResponse
    {
        return $this->data($report->run(AuditModule::from($module), $this->period($request), $this->minCases($request)));
    }

    /**
     * Admins only. Dated by when the audit was saved: ?start / ?end default to the last 12 months.
     * ?action=create|update, ?user, ?changed=1, ?q (AN/VN or HN), ?page; ?all=1 returns up to 10,000 rows for an export.
     */
    public function trail(string $module, Request $request, AuditTrail $report): JsonResponse
    {
        $today = $this->clock->now();
        $valid = fn (string $key) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) === 1;
        $start = $valid('start') ? (string) $request->query('start') : $today->modify('-12 months')->format('Y-m-d');
        $end = $valid('end') ? (string) $request->query('end') : $today->format('Y-m-d');
        if ($start > $end) {
            [$start, $end] = [$end, $start];
        }
        $action = in_array($request->query('action'), ['create', 'update'], true) ? (string) $request->query('action') : null;
        $user = (int) $request->query('user');

        return $this->data($report->run(AuditModule::from($module), $start, $end, [
            'action' => $action,
            'user_id' => $user > 0 ? $user : null,
            'changed_only' => $request->query('changed') === '1',
            'search' => mb_substr((string) $request->query('q'), 0, 50),
        ], (int) $request->query('page', 1), $request->query('all') === '1'));
    }

    /** OPD only: the four overall findings; the per-doctor table only for admins. */
    public function findings(Request $request, OpdFindingsReport $report): JsonResponse
    {
        return $this->data($report->run($this->period($request), $this->unit($request), $this->isAdmin($request)));
    }

    /** OPD only: first visits against follow-ups. */
    public function visitType(Request $request, OpdVisitTypeReport $report): JsonResponse
    {
        return $this->data($report->run($this->period($request), $this->unit($request)));
    }

    /** OPD only: imported visits not audited yet; ?all=1 lists every one for an export. */
    public function backlog(Request $request, OpdBacklog $report): JsonResponse
    {
        return $this->data($report->run($this->period($request), $this->unit($request), $request->query('all') === '1'));
    }

    /** IPD only: each record and topic with issues in its remark; ?page, ?per_page=25 (default), 50, 100 or all. */
    public function defects(Request $request, DefectList $report): JsonResponse
    {
        $perPage = $request->query('per_page') === 'all' ? null : (int) $request->query('per_page', 25);
        if ($perPage !== null && ! in_array($perPage, DefectList::PER_PAGE, true)) {
            $perPage = 25;
        }

        return $this->data($report->run($this->period($request), (int) $request->query('page', 1), $perPage));
    }

    /** Days from discharge (IPD) or visit (OPD) to the audit. */
    public function leadTime(string $module, Request $request, LeadTimeReport $report): JsonResponse
    {
        return $this->data($report->run(AuditModule::from($module), $this->period($request)));
    }

    /** Departments over IPD and OPD: ?source=all (default), ipd or opd; ?q narrows to an AN/VN, HN or patient name. */
    public function departments(Request $request, DepartmentComparison $report): JsonResponse
    {
        $source = in_array($request->query('source'), DepartmentComparison::SOURCES, true) ? (string) $request->query('source') : 'all';

        return $this->data($report->run($this->period($request), $source, trim(mb_substr((string) $request->query('q'), 0, 50))));
    }

    /** @param  array<string, mixed>  $result */
    private function data(array $result): JsonResponse
    {
        return response()->json(['data' => $result]);
    }

    private function unit(Request $request): ?int
    {
        $unit = (int) $request->query('unit');

        return $unit > 0 ? $unit : null;
    }

    private function minCases(Request $request): int
    {
        $min = (int) $request->query('min', 5);

        return $min >= 1 && $min <= 50 ? $min : 5;
    }

    private function isAdmin(Request $request): bool
    {
        return $request->user()->role === 'admin';
    }
}
