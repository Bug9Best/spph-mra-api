<?php

namespace App\Domain\Hait\Action;

use App\Domain\Hait\HaitScope;

/** A corrective action (hait_actions, manual p.33: audit → find the cause → fix → re-audit). */
final class HaitAction
{
    public function __construct(
        public int $id,
        public ?int $roundId,
        public HaitScope $scope,
        public HaitActionSource $source,
        public string $problem,
        public ?string $cause,
        public string $action,
        public ?string $ownerName,
        public ?string $dueDate,
        public HaitActionStatus $status,
        public ?int $reauditRoundId,
        public ?string $resultNote,
        public ?string $closedAt = null,
    ) {}

    /** Days past the due date while not finished; null when not late. */
    public function daysLate(string $today): ?int
    {
        if ($this->dueDate === null || ! $this->status->canBeLate() || $this->dueDate >= $today) {
            return null;
        }

        return (int) (new \DateTimeImmutable($this->dueDate))->diff(new \DateTimeImmutable($today))->days;
    }
}
