<?php

namespace App\Application\Hait;

use App\Application\Shared\ForbiddenException;
use App\Application\Shared\NotFoundException;
use App\Domain\Hait\HaitOpdRepository;
use App\Domain\Hait\HaitScope;
use App\Domain\Mra\AuditLog;
use App\Domain\Shared\Transaction;

/** Only admins delete a HAIT visit, as on the legacy lists; the score history keeps a delete entry per form. */
final class DeleteHaitOpdVisit
{
    public function __construct(
        private HaitOpdRepository $visits,
        private AuditLog $log,
        private Transaction $transaction,
    ) {}

    public function execute(int $id, int $actorId, bool $actorIsAdmin): void
    {
        if (! $actorIsAdmin) {
            throw new ForbiddenException;
        }
        $visit = $this->visits->find($id) ?? throw new NotFoundException;
        $this->transaction->run(function () use ($visit, $id, $actorId) {
            $this->visits->delete($id);
            if ($visit->a1Id !== null) {
                $this->log->record(HaitScope::Opd->recordModule(), $visit->a1Id, $actorId, 'delete', $visit->a1?->totalPercent, 0.0);
            }
            if ($visit->icdId !== null) {
                $this->log->record(HaitScope::Opd->icdModule(), $visit->icdId, $actorId, 'delete', $visit->icd?->accuracy, 0.0);
            }
        });
    }
}
