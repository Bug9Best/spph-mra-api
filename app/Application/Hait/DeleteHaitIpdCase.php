<?php

namespace App\Application\Hait;

use App\Application\Shared\ForbiddenException;
use App\Application\Shared\NotFoundException;
use App\Domain\Hait\HaitIpdRepository;
use App\Domain\Hait\HaitScope;
use App\Domain\Mra\AuditLog;
use App\Domain\Shared\Transaction;

/** Only admins delete an IPD case, its A4 included, as the legacy api/delete_hait_ipd.php; each form's history keeps a delete entry. */
final class DeleteHaitIpdCase
{
    public function __construct(
        private HaitIpdRepository $cases,
        private AuditLog $log,
        private Transaction $transaction,
    ) {}

    public function execute(int $id, int $actorId, bool $actorIsAdmin): void
    {
        if (! $actorIsAdmin) {
            throw new ForbiddenException;
        }
        $case = $this->cases->find($id) ?? throw new NotFoundException;
        $this->transaction->run(function () use ($case, $id, $actorId) {
            $this->cases->delete($case);
            $this->log->record(HaitScope::Ipd->recordModule(), $id, $actorId, 'delete', $case->a3?->totalPercent, 0.0);
            if ($case->icdId !== null) {
                $this->log->record(HaitScope::Ipd->icdModule(), $case->icdId, $actorId, 'delete', $case->icd?->accuracy, 0.0);
            }
        });
    }
}
