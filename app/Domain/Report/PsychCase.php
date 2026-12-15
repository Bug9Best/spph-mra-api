<?php

namespace App\Domain\Report;

/** One Psych audit (IPD or OPD head row) as the Psych dashboard reads it. */
final class PsychCase
{
    /** @param  list<string>  $findings */
    public function __construct(
        public int $id,
        public string $key,
        public ?string $date,
        public float $percent,
        public ?string $wardName = null,
        public array $findings = [],
    ) {}
}
