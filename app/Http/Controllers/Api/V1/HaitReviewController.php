<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Hait\AssignHaitReviews;
use App\Application\Hait\BrowseHaitReviews;
use App\Application\Hait\SaveHaitReview;
use App\Domain\Hait\HaitScope;
use App\Domain\Hait\Review\HaitReviewCase;
use App\Domain\Hait\Review\HaitReviewRow;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * The second, blind review of ICD audits. Drawing, clearing, reassigning and the round view (with HN / AN) are for admins;
 * every signed-in user sees the waiting cases and fills the blind form, which never carries the first auditor's results.
 */
class HaitReviewController extends Controller
{
    public function __construct(private BrowseHaitReviews $browse) {}

    public function index(Request $request): JsonResponse
    {
        $scope = HaitScope::tryFrom((string) $request->query('scope', '')) ?? HaitScope::Opd;
        $roundId = $request->filled('round_id') ? (int) $request->query('round_id') : null;
        $view = $this->browse->round($scope, $roundId);

        return response()->json(['data' => [
            'scope' => $view['scope']->value,
            'rounds' => $view['rounds'],
            'round_id' => $view['round_id'],
            'cases' => array_map(fn (HaitReviewCase $c) => $this->adminCase($c), $view['cases']),
            'heads' => $view['heads'],
            'draw' => $view['draw'],
            'review_pct' => $view['review_pct'],
            'reviewers' => $this->reviewers($view['reviewers']),
        ]]);
    }

    public function waiting(): JsonResponse
    {
        return response()->json(['data' => array_map(fn (HaitReviewCase $c) => $this->waitingCase($c), $this->browse->waiting())]);
    }

    public function draw(Request $request, AssignHaitReviews $assign): JsonResponse
    {
        $v = $request->validate([
            'round_id' => ['required', 'integer'],
            'scope' => ['required', Rule::enum(HaitScope::class)],
            'seed' => ['nullable', 'string', 'max:40'],
            'pool' => ['required', 'array', 'min:1'],
            'pool.*' => ['integer'],
        ], [
            'pool.required' => 'กรุณาเลือกผู้ตรวจซ้ำอย่างน้อย 1 คน',
            'pool.min' => 'กรุณาเลือกผู้ตรวจซ้ำอย่างน้อย 1 คน',
        ]);

        return response()->json(['data' => $assign->draw((int) $v['round_id'], HaitScope::from($v['scope']), $v['seed'] ?? null,
            array_map('intval', $v['pool']), $request->user()->id)]);
    }

    public function clear(int $roundId, Request $request, AssignHaitReviews $assign): Response
    {
        $assign->clear($roundId, $request->user()->id);

        return response()->noContent();
    }

    public function reassign(int $id, Request $request, AssignHaitReviews $assign): Response
    {
        $v = $request->validate(['reviewer_id' => ['required', 'integer']]);
        $assign->reassign($id, (int) $v['reviewer_id'], $request->user()->id);

        return response()->noContent();
    }

    public function show(int $id, Request $request): JsonResponse
    {
        $form = $this->browse->show($id, $this->isAdmin($request));
        $case = $form['case'];

        return response()->json(['data' => [
            'case' => [
                ...$this->waitingCase($case),
                'status' => $case->status,
                'reviewer_id' => $case->reviewerId,
                'reviewed_at' => $case->reviewedAt,
            ],
            'rows' => array_map(fn (HaitReviewRow $r) => [
                'detail_id' => $r->detailId,
                'seq' => $r->seq,
                'type' => $r->type->value,
                'doc_code' => $r->docCode,
                'diagnosis_text' => $r->diagnosisText,
                'options' => array_map(fn ($code, $label) => ['code' => $code, 'label' => $label],
                    array_keys($r->type->assessments()), $r->type->assessments()),
                'assessment' => $r->assessment,
                'audit_code' => $r->auditCode,
            ], $form['rows']),
            'locked' => $form['locked'],
        ]]);
    }

    public function update(int $id, Request $request, SaveHaitReview $save): JsonResponse
    {
        $v = $request->validate([
            'reviewer_id' => ['required', 'integer'],
            'answers' => ['present', 'array'],
            'answers.*.detail_id' => ['required', 'integer'],
            'answers.*.assessment' => ['nullable', 'string', 'max:1'],
            'answers.*.audit_code' => ['nullable', 'string', 'max:30'],
        ], ['reviewer_id.required' => 'กรุณายืนยันตัวตนผู้ตรวจ ("ฉันคือผู้ตรวจ")']);
        $answers = [];
        foreach ($v['answers'] as $a) {
            $answers[(int) $a['detail_id']] = ['assessment' => $a['assessment'] ?? null, 'audit_code' => $a['audit_code'] ?? null];
        }
        $case = $save->save($id, (int) $v['reviewer_id'], $answers, $this->isAdmin($request), $request->user()->id);

        return response()->json(['data' => ['round_id' => $case->roundId, 'scope' => $case->scope->value]]);
    }

    private function isAdmin(Request $request): bool
    {
        return $request->user()?->role === 'admin';
    }

    /** What anyone may see of a case: no HN / AN, no first auditor. @return array<string, mixed> */
    private function waitingCase(HaitReviewCase $c): array
    {
        return [
            'id' => $c->id,
            'round_id' => $c->roundId,
            'round_name' => $c->roundName,
            'scope' => $c->scope->value,
            'codes' => $c->codes,
            'reviewer_name' => $c->reviewerName,
            'assigned_at' => $c->assignedAt,
        ];
    }

    /** @return array<string, mixed> */
    private function adminCase(HaitReviewCase $c): array
    {
        return [
            ...$this->waitingCase($c),
            'icd_head_id' => $c->icdHeadId,
            'reviewer_id' => $c->reviewerId,
            'status' => $c->status,
            'reviewed_at' => $c->reviewedAt,
            'hn' => $c->hn,
            'vn' => $c->vn,
            'an' => $c->an,
            'visit_date' => $c->visitDate,
            'first_auditor_id' => $c->firstAuditorId,
            'first_auditor_name' => $c->firstAuditorName,
        ];
    }

    /** @param  array<int, string>  $reviewers @return list<array{id: int, name: string}> */
    private function reviewers(array $reviewers): array
    {
        return array_map(fn ($id, $name) => ['id' => $id, 'name' => $name], array_keys($reviewers), $reviewers);
    }
}
