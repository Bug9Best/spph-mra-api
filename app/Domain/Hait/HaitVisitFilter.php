<?php

namespace App\Domain\Hait;

/** The HAIT OPD lists' filters: visit dates, HN / VN / name text, and which forms the visit must have. */
final class HaitVisitFilter
{
    public function __construct(
        public ?string $search = null,
        public ?string $from = null,
        public ?string $to = null,
        public bool $withA1 = false,
        public bool $withIcd = false,
    ) {}
}
