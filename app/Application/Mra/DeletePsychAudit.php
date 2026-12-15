<?php

namespace App\Application\Mra;

use App\Application\Shared\ForbiddenException;
use App\Application\Shared\NotFoundException;
use App\Domain\Mra\PsychAuditRepository;

/** Admins delete any Psych audit; other users only the ones they recorded. */
final class DeletePsychAudit
{
    public function __construct(private PsychAuditRepository $audits) {}

    public function execute(int $id, int $actorId, bool $actorIsAdmin): void
    {
        $audit = $this->audits->find($id) ?? throw new NotFoundException;
        if (! $actorIsAdmin && $audit->recorderId !== $actorId) {
            throw new ForbiddenException;
        }
        $this->audits->delete($id);
    }
}
