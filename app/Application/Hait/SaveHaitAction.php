<?php

namespace App\Application\Hait;

use App\Application\Shared\ForbiddenException;
use App\Application\Shared\NotFoundException;
use App\Domain\Hait\Action\HaitAction;
use App\Domain\Hait\Action\HaitActionRepository;
use App\Domain\Hait\Action\HaitActionStatus;
use App\Domain\Mra\AuditLog;
use App\Domain\Shared\Clock;
use App\Domain\Shared\DomainException;

/**
 * Creating and changing corrective actions: anyone signed in may create, edit and move a plan forward;
 * moving it back (reopening) and deleting are for admins (legacy hait_actions.php).
 */
final class SaveHaitAction
{
    public function __construct(
        private HaitActionRepository $actions,
        private AuditLog $log,
        private Clock $clock,
    ) {}

    public function create(HaitAction $action, int $userId): int
    {
        $this->check($action);
        $id = $this->actions->create($action, $userId, $this->now());
        $this->log->record(BrowseHaitActions::MODULE, $id, $userId, 'create', null, null);

        return $id;
    }

    public function update(HaitAction $action, int $userId, bool $isAdmin): void
    {
        $this->check($action);
        $old = $this->existing($action->id);
        $reopen = $action->status->rank() < $old->status->rank();
        if ($reopen && ! $isAdmin) {
            throw new DomainException('การย้อนสถานะ (เปิดใหม่) ทำได้เฉพาะผู้ดูแลระบบ', 'status');
        }
        $action->closedAt = $old->closedAt;
        $this->actions->update($action, $userId, $this->now());
        $this->log->record(BrowseHaitActions::MODULE, $action->id, $userId, 'update', null, null);
        if ($action->status !== $old->status) {
            $this->log->record(BrowseHaitActions::MODULE, $action->id, $userId, ($reopen ? 'reopen:' : 'status:').$action->status->value, null, null);
        }
    }

    /** One step forward. */
    public function advance(int $id, int $userId): HaitActionStatus
    {
        $action = $this->existing($id);
        $next = $action->status->next() ?? throw new DomainException('แผนนี้อยู่ในสถานะสุดท้ายแล้ว');
        $action->status = $next;
        $this->actions->update($action, $userId, $this->now());
        $this->log->record(BrowseHaitActions::MODULE, $id, $userId, 'status:'.$next->value, null, null);

        return $next;
    }

    public function reopen(int $id, int $userId, bool $isAdmin): void
    {
        if (! $isAdmin) {
            throw new ForbiddenException('การเปิดใหม่ทำได้เฉพาะผู้ดูแลระบบ');
        }
        $action = $this->existing($id);
        if ($action->status === HaitActionStatus::Open) {
            return;
        }
        $action->status = HaitActionStatus::Open;
        $this->actions->update($action, $userId, $this->now());
        $this->log->record(BrowseHaitActions::MODULE, $id, $userId, 'reopen:open', null, null);
    }

    public function delete(int $id, int $userId, bool $isAdmin): void
    {
        if (! $isAdmin) {
            throw new ForbiddenException('การลบทำได้เฉพาะผู้ดูแลระบบ');
        }
        if (! $this->actions->delete($id)) {
            throw new NotFoundException('ไม่พบแผนแก้ไขที่ต้องการ');
        }
        $this->log->record(BrowseHaitActions::MODULE, $id, $userId, 'delete', null, null);
    }

    private function check(HaitAction $action): void
    {
        if (trim($action->problem) === '') {
            throw new DomainException('กรุณากรอกปัญหาที่พบ', 'problem');
        }
        if (trim($action->action) === '') {
            throw new DomainException('กรุณากรอกแนวทางแก้ไข', 'action');
        }
        $rounds = $this->actions->rounds();
        if ($action->roundId !== null && ! isset($rounds[$action->roundId])) {
            throw new DomainException('รอบการตรวจ ไม่ถูกต้อง', 'round_id');
        }
        if ($action->reauditRoundId !== null && ! isset($rounds[$action->reauditRoundId])) {
            throw new DomainException('รอบตรวจซ้ำ ไม่ถูกต้อง', 'reaudit_round_id');
        }
    }

    private function existing(int $id): HaitAction
    {
        return $this->actions->find($id) ?? throw new NotFoundException('ไม่พบแผนแก้ไขที่ต้องการ');
    }

    private function now(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
