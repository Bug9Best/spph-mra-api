<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Report\PsychAuditorReport;
use App\Application\Report\PsychRehabReport;
use App\Domain\Master\AuditorRepository;
use App\Domain\Report\FiscalYear;
use App\Domain\Report\PsychModule;
use App\Domain\Shared\Clock;
use App\Http\Controllers\Concerns\ReadsReportPeriod;
use App\Http\Controllers\Controller;
use App\Http\Resources\AuditorResource;
use App\Http\Resources\ProfessionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The Psych auditor and rehab reports; {module} is ipd or opd. Their periods follow the audit date, as legacy. */
class PsychReportController extends Controller
{
    use ReadsReportPeriod;

    public function __construct(private Clock $clock) {}

    protected function clock(): Clock
    {
        return $this->clock;
    }

    /** What the filter bars and the rehab search offer: the current fiscal year, the professions and the Psych auditors. */
    public function options(AuditorRepository $auditors): JsonResponse
    {
        return response()->json(['data' => [
            'fiscal_year' => FiscalYear::of($this->clock->now()->format('Y-m-d')),
            'professions' => ProfessionResource::collection($auditors->professions()),
            'auditors' => AuditorResource::collection($auditors->all()),
        ]]);
    }

    public function auditors(string $module, Request $request, PsychAuditorReport $report): JsonResponse
    {
        return $this->data($report->run(PsychModule::from($module), $this->period($request)));
    }

    public function rehabProfessions(string $module, Request $request, PsychRehabReport $report): JsonResponse
    {
        return $this->data($report->byProfession(PsychModule::from($module), $this->period($request)));
    }

    public function rehabAuditors(string $module, Request $request, PsychRehabReport $report): JsonResponse
    {
        return $this->data($report->byAuditor(PsychModule::from($module), $this->period($request)));
    }

    /** ?profession is required; ?auditor narrows it to one rehab auditor. */
    public function rehabDetail(string $module, Request $request, PsychRehabReport $report): JsonResponse
    {
        $request->validate(['profession' => ['required', 'integer', 'min:1'], 'auditor' => ['nullable', 'integer']], [
            'profession.required' => 'กรุณาเลือกวิชาชีพ',
        ]);
        $auditor = (int) $request->query('auditor');

        return $this->data($report->detail(PsychModule::from($module), $this->period($request), (int) $request->query('profession'), $auditor > 0 ? $auditor : null));
    }

    /** @param  array<string, mixed>  $result */
    private function data(array $result): JsonResponse
    {
        return response()->json(['data' => $result]);
    }
}
