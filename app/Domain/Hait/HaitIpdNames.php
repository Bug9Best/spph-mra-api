<?php

namespace App\Domain\Hait;

/** The names behind an IPD case's ids, for showing it. */
final class HaitIpdNames
{
    public function __construct(
        public ?string $department,
        public ?string $ward,
        public ?string $doctor,
        public ?string $auditor,
        public ?string $coder,
        public ?string $round,
        public ?string $recorder,
        public ?string $updater,
    ) {}
}
