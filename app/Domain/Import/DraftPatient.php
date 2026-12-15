<?php

namespace App\Domain\Import;

/** An imported row still waiting for its audit (no full score yet). */
final class DraftPatient
{
    public function __construct(
        public int $id,
        public string $key,
        public ?string $hn,
        public ?string $name,
        public ?string $admitDate,
        public ?string $date,
        public ?string $unitName,
        public ?string $doctorName,
        public ?string $batchName,
        public ?string $createdAt,
    ) {}
}
