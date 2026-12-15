<?php

namespace App\Domain\Master;

/** A Psych Audit auditor (`master_auditors`); an inactive one stays on record for past audits. */
final class Auditor
{
    public function __construct(
        public ?int $id,
        public string $name,
        public int $professionId,
        public bool $active = true,
        public ?Profession $profession = null,
    ) {}
}
