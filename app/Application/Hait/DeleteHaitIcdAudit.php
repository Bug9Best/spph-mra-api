<?php

namespace App\Application\Hait;

use App\Application\Shared\ForbiddenException;
use App\Application\Shared\NotFoundException;
use App\Domain\Hait\HaitIcdRepository;
use App\Domain\Mra\AuditLog;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\Transaction;

/**
 * Only admins delete a standalone ICD audit, as the legacy api/delete_hait_session.php; one that belongs to
 * an A1+A2 visit goes with that visit, and an A4 with its A3. The score history keeps a delete entry (the legacy app dropped the logs).
 */
final class DeleteHaitIcdAudit
{
    public function __construct(
        private HaitIcdRepository $audits,
        private AuditLog $log,
        private Transaction $transaction,
    ) {}

    public function execute(int $id, int $actorId, bool $actorIsAdmin): void
    {
        if (! $actorIsAdmin) {
            throw new ForbiddenException;
        }
        $audit = $this->audits->find($id) ?? throw new NotFoundException;
        if ($audit->sessionUid !== null) {
            throw new DomainException('รายการนี้ผูกกับการตรวจ A1+A2 ให้ลบจากหน้ารายการ HAIT (OPD + ICD)');
        }
        if ($audit->a3Id !== null) {
            throw new DomainException('รายการนี้ผูกกับการตรวจ A3 ให้ลบจากหน้ารายการ HAIT IPD');
        }
        $this->transaction->run(function () use ($audit, $id, $actorId) {
            $this->audits->delete($id);
            $this->log->record($audit->scope->icdModule(), $id, $actorId, 'delete', $audit->icd?->accuracy, 0.0);
        });
    }
}
