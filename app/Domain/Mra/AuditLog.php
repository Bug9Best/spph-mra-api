<?php

namespace App\Domain\Mra;

/** The score history shared by every audit module; $module is e.g. IPD, OPD, PSYCH. */
interface AuditLog
{
    public function record(string $module, int $sessionId, int $userId, string $action, ?float $scoreBefore, ?float $scoreAfter): void;

    /** Newest first. @return list<AuditLogEntry> */
    public function forSession(string $module, int $sessionId): array;
}
