<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Hait\Action\HaitAction;
use App\Domain\Hait\Action\HaitActionRepository;
use App\Domain\Hait\Action\HaitActionSource;
use App\Domain\Hait\Action\HaitActionStatus;
use App\Domain\Hait\Action\HaitActionTemplate;
use App\Domain\Hait\HaitScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EloquentHaitActionRepository implements HaitActionRepository
{
    public function list(?HaitScope $scope, ?int $roundId): array
    {
        return DB::table('hait_actions')
            ->when($scope !== null, fn (Builder $q) => $q->where('scope', $scope->value))
            ->when($roundId !== null, fn (Builder $q) => $q->where('round_id', $roundId))
            ->orderByDesc('id')
            ->get()
            ->map(fn (object $a) => $this->toAction($a))
            ->all();
    }

    public function find(int $id): ?HaitAction
    {
        $a = DB::table('hait_actions')->where('id', $id)->first();

        return $a ? $this->toAction($a) : null;
    }

    public function create(HaitAction $action, int $userId, string $now): int
    {
        return (int) DB::table('hait_actions')->insertGetId([
            ...$this->columns($action),
            'created_by' => $userId,
            'updated_by' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
            'closed_at' => $action->status->isClosed() ? $now : null,
        ]);
    }

    public function update(HaitAction $action, int $userId, string $now): void
    {
        DB::table('hait_actions')->where('id', $action->id)->update([
            ...$this->columns($action),
            'updated_by' => $userId,
            'updated_at' => $now,
            'closed_at' => $action->status->isClosed() ? ($action->closedAt ?? $now) : null,
        ]);
    }

    public function delete(int $id): bool
    {
        return DB::table('hait_actions')->where('id', $id)->delete() > 0;
    }

    public function templates(): array
    {
        return DB::table('hait_action_templates')->orderBy('display_order')->orderBy('id')->get()
            ->map(fn (object $t) => new HaitActionTemplate(
                (int) $t->id,
                HaitActionSource::tryFrom((string) $t->source) ?? HaitActionSource::Other,
                (string) $t->title,
                (string) $t->problem,
                $t->cause,
                (string) $t->action,
            ))
            ->all();
    }

    public function rounds(): array
    {
        return DB::table('hait_rounds')->orderByDesc('id')->get(['id', 'name', 'scope'])
            ->mapWithKeys(fn (object $r) => [(int) $r->id => ['name' => (string) $r->name, 'scope' => (string) $r->scope]])
            ->all();
    }

    /** @return array<string, mixed> */
    private function columns(HaitAction $a): array
    {
        return [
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
        ];
    }

    private function toAction(object $a): HaitAction
    {
        return new HaitAction(
            (int) $a->id,
            $a->round_id !== null ? (int) $a->round_id : null,
            HaitScope::tryFrom((string) $a->scope) ?? HaitScope::Opd,
            HaitActionSource::tryFrom((string) $a->source) ?? HaitActionSource::Other,
            (string) $a->problem,
            $a->cause,
            (string) $a->action,
            $a->owner_name,
            $a->due_date !== null ? substr((string) $a->due_date, 0, 10) : null,
            HaitActionStatus::tryFrom((string) $a->status) ?? HaitActionStatus::Open,
            $a->reaudit_round_id !== null ? (int) $a->reaudit_round_id : null,
            $a->result_note,
            $a->closed_at !== null ? (string) $a->closed_at : null,
        );
    }
}
