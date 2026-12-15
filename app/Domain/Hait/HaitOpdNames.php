<?php

namespace App\Domain\Hait;

/** The display names joined to a HAIT OPD visit. */
final class HaitOpdNames
{
    public function __construct(
        public ?string $department = null,
        public ?string $doctor = null,
        public ?string $auditor = null,
        public ?string $coder = null,
        public ?string $round = null,
        public ?string $recorder = null,
        public ?string $updater = null,
    ) {}
}
