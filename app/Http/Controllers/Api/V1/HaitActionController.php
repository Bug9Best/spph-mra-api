<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Hait\BrowseHaitActions;
use App\Application\Hait\SaveHaitAction;
use App\Domain\Hait\Action\HaitAction;
use App\Domain\Hait\Action\HaitActionSource;
use App\Domain\Hait\Action\HaitActionStatus;
use App\Domain\Hait\Action\HaitActionTemplate;
use App\Domain\Hait\HaitScope;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** HAIT corrective actions: everyone signed in plans and moves them forward; admins reopen and delete. */
class HaitActionController extends Controller
{
    public function __construct(private BrowseHaitActions $browse) {}

    public function index(Request $request): JsonResponse
    {
        $round = (int) $request->query('round_id', '0');
        $list = $this->browse->list(
            HaitScope::tryFrom((string) $request->query('scope', '')),
            $round > 0 ? $round : null,
            HaitActionStatus::tryFrom((string) $request->query('status', '')),
            $request->boolean('overdue'),
        );

        return response()->json([
            'data' => array_map(fn (array $r) => [...$this->action($r['action']), 'days_late' => $r['days_late']], $list['actions']),
            'meta' => ['counts' => $list['counts'], 'overdue' => $list['overdue']],
        ]);
    }

    public function options(): JsonResponse
    {
        $options = $this->browse->options();

        return response()->json(['data' => [
            'rounds' => array_map(fn ($id, $r) => ['id' => $id, ...$r], array_keys($options['rounds']), $options['rounds']),
            'templates' => array_map(fn (HaitActionTemplate $t) => [
                'id' => $t->id,
                'source' => $t->source->value,
                'title' => $t->title,
                'problem' => $t->problem,
                'cause' => $t->cause,
                'action' => $t->action,
            ], $options['templates']),
        ]]);
    }

    public function show(int $id): JsonResponse
    {
        return response()->json(['data' => $this->action($this->browse->find($id))]);
    }

    public function store(Request $request, SaveHaitAction $save): JsonResponse
    {
        $id = $save->create($this->fromRequest($request, 0), $request->user()->id);

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function update(int $id, Request $request, SaveHaitAction $save): Response
    {
        $save->update($this->fromRequest($request, $id), $request->user()->id, $this->isAdmin($request));

        return response()->noContent();
    }

    public function advance(int $id, Request $request, SaveHaitAction $save): JsonResponse
    {
        $status = $save->advance($id, $request->user()->id);

        return response()->json(['data' => ['status' => $status->value, 'label' => $status->label()]]);
    }

    public function reopen(int $id, Request $request, SaveHaitAction $save): Response
    {
        $save->reopen($id, $request->user()->id, $this->isAdmin($request));

        return response()->noContent();
    }

    public function destroy(int $id, Request $request, SaveHaitAction $save): Response
    {
        $save->delete($id, $request->user()->id, $this->isAdmin($request));

        return response()->noContent();
    }

    private function fromRequest(Request $request, int $id): HaitAction
    {
        $v = $request->validate([
            'scope' => ['required', Rule::enum(HaitScope::class)],
            'source' => ['required', Rule::enum(HaitActionSource::class)],
            'problem' => ['required', 'string', 'max:4000'],
            'cause' => ['nullable', 'string', 'max:4000'],
            'action' => ['required', 'string', 'max:4000'],
            'owner_name' => ['nullable', 'string', 'max:120'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['required', Rule::enum(HaitActionStatus::class)],
            'round_id' => ['nullable', 'integer'],
            'reaudit_round_id' => ['nullable', 'integer'],
            'result_note' => ['nullable', 'string', 'max:4000'],
        ], [
            'scope.required' => 'กรุณาเลือกประเภทผู้ป่วยและแหล่งที่มาของปัญหา',
            'source.required' => 'กรุณาเลือกประเภทผู้ป่วยและแหล่งที่มาของปัญหา',
            'problem.required' => 'กรุณากรอกปัญหาที่พบ',
            'action.required' => 'กรุณากรอกแนวทางแก้ไข',
            'due_date.date_format' => 'รูปแบบวันที่ไม่ถูกต้อง',
        ]);
        $text = fn (?string $s) => ($s = trim((string) $s)) === '' ? null : $s;
        $round = fn ($r) => (int) $r > 0 ? (int) $r : null;

        return new HaitAction(
            $id,
            $round($v['round_id'] ?? null),
            HaitScope::from($v['scope']),
            HaitActionSource::from($v['source']),
            trim($v['problem']),
            $text($v['cause'] ?? null),
            trim($v['action']),
            $text($v['owner_name'] ?? null),
            $v['due_date'] ?? null,
            HaitActionStatus::from($v['status']),
            $round($v['reaudit_round_id'] ?? null),
            $text($v['result_note'] ?? null),
        );
    }

    /** @return array<string, mixed> */
    private function action(HaitAction $a): array
    {
        return [
            'id' => $a->id,
            'round_id' => $a->roundId,
            'scope' => $a->scope->value,
            'source' => $a->source->value,
            'problem' => $a->problem,
            'cause' => $a->cause,
            'action' => $a->action,
            'owner_name' => $a->ownerName,
            'due_date' => $a->dueDate,
            'status' => $a->status->value,
            'reaudit_round_id' => $a->reauditRoundId,
            'result_note' => $a->resultNote,
            'closed_at' => $a->closedAt,
        ];
    }

    private function isAdmin(Request $request): bool
    {
        return $request->user()?->role === 'admin';
    }
}
