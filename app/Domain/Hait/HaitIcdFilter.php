<?php

namespace App\Domain\Hait;

/** The ICD audit list's filter: a text search on HN / VN / AN / name, the visit (or discharge) date range, and OPD or IPD (null for both). */
final class HaitIcdFilter
{
    public function __construct(
        public ?string $search = null,
        public ?string $from = null,
        public ?string $to = null,
        public ?HaitScope $scope = null,
    ) {}
}
