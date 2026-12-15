<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Hait\BrowseHaitRuleResults;
use App\Application\Hait\HaitDxBatches;
use App\Application\Hait\ManageHaitRules;
use App\Application\Hait\RunHaitRules;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\Rules\DxCsv;
use App\Domain\Hait\Rules\HaitDxBatch;
use App\Domain\Hait\Rules\HaitRule;
use App\Domain\Hait\Rules\HaitRuleResult;
use App\Domain\Hait\Rules\HaitRuleRun;
use App\Domain\Hait\Rules\HaitRuleType;
use App\Domain\Shared\DomainException;
use App\Http\Controllers\Controller;
use App\Infrastructure\Spreadsheet\XlsxToCsv;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * The data-center rule checks: rules, imported code batches and runs are for admins (the batches name patients);
 * the B1 report holds counts only and is open to everyone who may use HAIT.
 */
class HaitRuleController extends Controller
{
    public function rules(ManageHaitRules $manage): JsonResponse
    {
        return response()->json(['data' => array_map(fn (HaitRule $r) => $this->rule($r), $manage->list())]);
    }

    public function saveRule(int $id, Request $request, ManageHaitRules $manage): JsonResponse
    {
        $v = $request->validate([
            'mode' => ['required', Rule::in(HaitRule::MODES)],
            'severity' => ['required', Rule::in(HaitRule::SEVERITIES)],
            'params_json' => ['required', 'string', 'max:20000'],
        ]);

        return response()->json(['data' => $this->rule($manage->save($id, $v['mode'], $v['severity'], $v['params_json'], $request->user()->id))]);
    }

    public function batches(HaitDxBatches $batches): JsonResponse
    {
        return response()->json([
            'data' => array_map(fn (HaitDxBatch $b) => [
                'id' => $b->id, 'name' => $b->name, 'scope' => $b->scope, 'period_start' => $b->periodStart, 'period_end' => $b->periodEnd,
                'visit_count' => $b->visitCount, 'code_count' => $b->codeCount, 'note' => $b->note, 'created_at' => $b->createdAt, 'runs' => $b->runs,
            ], $batches->list()),
            'meta' => ['max_bytes' => min($this->iniBytes('upload_max_filesize'), $this->iniBytes('post_max_size'), DxCsv::MAX_BYTES), 'max_rows' => DxCsv::MAX_ROWS],
        ]);
    }

    public function template(): Response
    {
        return response(DxCsv::template(), 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="hait_dx_template.csv"',
        ]);
    }

    public function import(Request $request, HaitDxBatches $batches): JsonResponse
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'scope' => ['required', Rule::enum(HaitScope::class)],
            'note' => ['nullable', 'string', 'max:255'],
            'file' => ['required', 'file'],
        ], [
            'name.required' => 'กรุณาระบุชื่อชุดข้อมูล',
            'file.required' => 'กรุณาเลือกไฟล์ CSV',
            'file.file' => 'อัปโหลดไฟล์ไม่สำเร็จ (ไฟล์อาจใหญ่เกินที่เซิร์ฟเวอร์กำหนด)',
        ]);
        $file = $request->file('file');
        if (! preg_match('/\.(csv|txt|xlsx)$/i', (string) $file->getClientOriginalName())) {
            throw new DomainException('รองรับเฉพาะไฟล์ .csv หรือ .xlsx', 'file');
        }
        if ($file->getSize() > DxCsv::MAX_BYTES) {
            throw new DomainException('ไฟล์ใหญ่เกิน 25 MB', 'file');
        }
        $path = (string) $file->getRealPath();
        $text = (string) file_get_contents($path);
        if (XlsxToCsv::looksLike($text)) {
            $text = XlsxToCsv::convert($path);
        }

        return response()->json(['data' => $batches->import($text, $v['name'], HaitScope::from($v['scope']), $v['note'] ?? null, $request->user()->id)], 201);
    }

    public function deleteBatch(int $id, Request $request, HaitDxBatches $batches): Response
    {
        $batches->delete($id, $request->user()->id);

        return response()->noContent();
    }

    public function runs(BrowseHaitRuleResults $browse): JsonResponse
    {
        return response()->json(['data' => array_map(fn (HaitRuleRun $r) => $this->runData($r), $browse->runs(100))]);
    }

    /** @return array<string, mixed> */
    private function runData(HaitRuleRun $run): array
    {
        return [
            'id' => $run->id, 'batch_id' => $run->batchId, 'batch_name' => $run->batchName, 'scope' => $run->scope,
            'period_start' => $run->periodStart, 'period_end' => $run->periodEnd, 'run_at' => $run->runAt,
            'cases_total' => $run->casesTotal, 'note' => $run->note, 'found_active' => $run->foundActive,
        ];
    }

    public function startRun(Request $request, RunHaitRules $runner): JsonResponse
    {
        $v = $request->validate([
            'batch_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['batch_id.required' => 'กรุณาเลือกชุดข้อมูล']);

        return response()->json(['data' => $runner->run((int) $v['batch_id'], $v['note'] ?? null, $request->user()->id)], 201);
    }

    public function deleteRun(int $id, Request $request, RunHaitRules $runner): Response
    {
        $runner->deleteRun($id, $request->user()->id);

        return response()->noContent();
    }

    public function report(Request $request, BrowseHaitRuleResults $browse): JsonResponse
    {
        $runId = (int) $request->query('run_id', '0');
        $report = $browse->report($runId > 0 ? $runId : null);
        if ($report === null) {
            return response()->json(['data' => null]);
        }
        $results = $report['results'];

        return response()->json(['data' => [
            'run' => $this->runData($report['run']),
            'runs' => array_map(fn (HaitRuleRun $r) => $this->runData($r), $report['runs']),
            'results' => array_map(fn (HaitRuleResult $r) => $this->result($r), $results),
            'headline' => $report['headline'],
            'depts' => array_map(fn ($dept, $d) => [
                'dept' => (string) $dept,
                'total' => $d['total'],
                'found' => array_map(fn (HaitRuleResult $r) => $d['found'][$r->ruleId] ?? 0, $results),
            ], array_keys($report['depts']), $report['depts']),
            'trend_runs' => array_map(fn (HaitRuleRun $r) => $this->runData($r), $report['trend_runs']),
            'trend' => array_map(fn (HaitRuleResult $r) => [
                'rule_id' => $r->ruleId,
                'code' => $r->code,
                'values' => array_map(function (HaitRuleRun $run) use ($report, $r) {
                    $t = $report['trend'][$r->ruleId][$run->id] ?? null;

                    return $t === null ? null : [
                        'percent' => $t['total'] > 0 ? round($t['found'] / $t['total'] * 100, 2) : 0.0,
                        'active' => $t['mode'] === 'active',
                    ];
                }, $report['trend_runs']),
            ], $results),
        ]]);
    }

    public function cases(int $runId, int $ruleId, BrowseHaitRuleResults $browse): JsonResponse
    {
        $c = $browse->cases($runId, $ruleId);

        return response()->json(['data' => [
            'run' => $this->runData($c['run']),
            'result' => $this->result($c['result']),
            'cases' => $c['cases'],
        ]]);
    }

    /** @return array<string, mixed> */
    private function result(HaitRuleResult $r): array
    {
        return [
            'rule_id' => $r->ruleId, 'code' => $r->code, 'title' => $r->title, 'severity' => $r->severity, 'mode' => $r->mode,
            'found' => $r->found, 'total' => $r->total, 'percent' => $r->percent(), 'description' => $r->description, 'source_ref' => $r->sourceRef,
        ];
    }

    /** @return array<string, mixed> */
    private function rule(HaitRule $r): array
    {
        return [
            'id' => $r->id, 'code' => $r->code, 'scope' => $r->scope, 'title' => $r->title, 'description' => $r->description,
            'rule_type' => $r->ruleType, 'type_label' => HaitRuleType::tryFrom($r->ruleType)?->label() ?? $r->ruleType,
            'params_json' => $r->paramsJson, 'source_ref' => $r->sourceRef, 'severity' => $r->severity, 'mode' => $r->mode,
        ];
    }

    private function iniBytes(string $key): int
    {
        $v = trim((string) ini_get($key));
        $n = (int) $v;

        return match (strtolower(substr($v, -1))) {
            'g' => $n * 1073741824,
            'm' => $n * 1048576,
            'k' => $n * 1024,
            default => $n,
        } ?: PHP_INT_MAX;
    }
}
