<?php

namespace App\Domain\Hait;

/** The IPD list's filter: a text search on AN / HN / name, the discharge date range, and a ward, doctor or round. */
final class HaitIpdFilter
{
    public function __construct(
        public ?string $search = null,
        public ?string $from = null,
        public ?string $to = null,
        public ?int $wardId = null,
        public ?int $doctorId = null,
        public ?int $roundId = null,
    ) {}
}
