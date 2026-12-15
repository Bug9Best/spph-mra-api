<?php

namespace App\Domain\Report;

/** One audit_logs row with the case it is about (null when the case was deleted). */
final class TrailEntry
{
    public function __construct(
        public int $id,
        public string $timestamp,
        public string $action,
        public ?float $scoreBefore,
        public ?float $scoreAfter,
        public int $userId,
        public ?string $userName,
        public ?string $caseKey,
        public ?string $hn,
        public ?string $unitName,
    ) {}

    /** The score change of an edit, in points; a new audit has none. */
    public function delta(): ?float
    {
        return $this->action === 'update' ? round(($this->scoreAfter ?? 0) - ($this->scoreBefore ?? 0), 2) : null;
    }
}
