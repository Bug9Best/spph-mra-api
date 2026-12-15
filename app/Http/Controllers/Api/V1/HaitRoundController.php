<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Hait\BrowseHaitRounds;
use App\Application\Hait\DrawHaitRound;
use App\Application\Hait\ImportHaitRoundPopulation;
use App\Application\Hait\SetUpHaitRound;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\Sampling\PopulationCsv;
use App\Domain\Shared\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Resources\HaitQuotaProgressResource;
use App\Http\Resources\HaitRoundSampleResource;
use App\Http\Resources\HaitSamplingRoundResource;
use App\Infrastructure\Spreadsheet\XlsxToCsv;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** HAIT audit rounds and their stratified sampling (admins only: the population and sample hold HN / AN). */
class HaitRoundController extends Controller
{
    private const PER_PAGE = [50, 100, 200];

    public function __construct(private BrowseHaitRounds $browse) {}

    public function index(Request $request): JsonResponse
    {
        $scope = HaitScope::tryFrom((string) $request->query('scope', ''));

        return response()->json([
            'data' => HaitSamplingRoundResource::collection($this->browse->list($scope)),
            'meta' => $this->settings(),
        ]);
    }

    public function store(Request $request, SetUpHaitRound $setUp): JsonResponse
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'scope' => ['required', Rule::enum(HaitScope::class)],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d'],
            'population_visits' => ['required', 'integer', 'min:0'],
            'sample_pct' => ['required', 'numeric'],
        ]);
        $id = $setUp->create($v['name'], HaitScope::from($v['scope']), $v['period_start'], $v['period_end'],
            (int) $v['population_visits'], (float) $v['sample_pct'], $request->user()->id);

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function show(int $id): JsonResponse
    {
        $detail = $this->browse->show($id);

        return response()->json(['data' => [
            'round' => new HaitSamplingRoundResource($detail['round']),
            'progress' => HaitQuotaProgressResource::collection($detail['progress']),
            'population' => [
                'total' => $detail['population']->total,
                'eligible' => $detail['population']->eligible,
                'ineligible' => $detail['population']->ineligible,
                'no_stratum' => $detail['population']->noStratum,
            ],
            ...$this->settings(),
        ]]);
    }

    public function destroy(int $id, Request $request, SetUpHaitRound $setUp): Response
    {
        $setUp->delete($id, $request->user()->id);

        return response()->noContent();
    }

    public function resize(int $id, Request $request, SetUpHaitRound $setUp): Response
    {
        if ($request->boolean('from_population')) {
            $setUp->resizeToPopulation($id, $request->user()->id);
        } else {
            $v = $request->validate(['population_visits' => ['required', 'integer', 'min:0'], 'sample_pct' => ['required', 'numeric']]);
            $setUp->resize($id, (int) $v['population_visits'], (float) $v['sample_pct'], $request->user()->id);
        }

        return response()->noContent();
    }

    public function quotas(int $id, Request $request, SetUpHaitRound $setUp): Response
    {
        $v = $request->validate(['quotas' => ['required', 'array']]);
        $setUp->saveQuotas($id, $v['quotas'], $request->user()->id);

        return response()->noContent();
    }

    /** A CSV or .xlsx file, or pasted CSV text. */
    public function importPopulation(int $id, Request $request, ImportHaitRoundPopulation $import): JsonResponse
    {
        $request->validate([
            'file' => ['nullable', 'file', 'max:'.(PopulationCsv::MAX_BYTES / 1024)],
            'text' => ['nullable', 'string'],
        ]);
        $text = (string) $request->input('text', '');
        $file = $request->file('file');
        if ($file !== null) {
            $path = (string) $file->getRealPath();
            $text = (string) file_get_contents($path);
            if (XlsxToCsv::looksLike($text)) {
                $text = XlsxToCsv::convert($path);
            }
        }
        if (trim($text) === '') {
            throw new DomainException('กรุณาเลือกไฟล์ CSV หรือวางข้อมูล', 'file');
        }

        return response()->json(['data' => $import->import($id, $text, $request->user()->id)]);
    }

    public function deletePopulation(int $id, Request $request, ImportHaitRoundPopulation $import): JsonResponse
    {
        return response()->json(['data' => ['deleted' => $import->delete($id, $request->user()->id)]]);
    }

    public function draw(int $id, Request $request, DrawHaitRound $draw): JsonResponse
    {
        $v = $request->validate(['seed' => ['nullable', 'string', 'max:40']]);

        return response()->json(['data' => $draw->draw($id, $v['seed'] ?? null, $request->user()->id)]);
    }

    public function clearDraw(int $id, Request $request, DrawHaitRound $draw): Response
    {
        $draw->clear($id, $request->user()->id);

        return response()->noContent();
    }

    public function status(int $id, Request $request, DrawHaitRound $draw): Response
    {
        $v = $request->validate(['status' => ['required', Rule::in(['open', 'closed'])]]);
        $draw->setStatus($id, $v['status'], $request->user()->id);

        return response()->noContent();
    }

    public function samples(int $id, Request $request): JsonResponse
    {
        $perPage = (int) $request->query('per_page', 100);
        $perPage = in_array($perPage, self::PER_PAGE, true) ? $perPage : 100;
        $page = max(1, (int) $request->query('page', 1));
        $status = in_array($request->query('status'), ['drawn', 'audited', 'skipped'], true) ? (string) $request->query('status') : null;
        $stratum = trim((string) $request->query('stratum', '')) ?: null;
        $result = $this->browse->samples($id, $stratum, $status, $page, $perPage);

        return response()->json([
            'data' => HaitRoundSampleResource::collection($result->items),
            'meta' => ['total' => $result->total, 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    public function exportSamples(int $id, Request $request): JsonResponse
    {
        return response()->json(['data' => HaitRoundSampleResource::collection($this->browse->export($id, $request->user()->id))]);
    }

    public function sample(int $id, int $sampleId, Request $request, DrawHaitRound $draw): Response
    {
        $v = $request->validate(['status' => ['required', 'string'], 'skip_reason' => ['nullable', 'string', 'max:255']]);
        $draw->setSampleStatus($id, $sampleId, $v['status'], (string) ($v['skip_reason'] ?? ''), $request->user()->id);

        return response()->noContent();
    }

    /** @return array{sample_percents: array{0: float, 1: float}, sample_min_n: int} */
    private function settings(): array
    {
        $s = $this->browse->settings();

        return ['sample_percents' => $s['percents'], 'sample_min_n' => $s['minimum']];
    }
}
