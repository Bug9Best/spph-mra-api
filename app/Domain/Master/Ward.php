<?php

namespace App\Domain\Master;

/** A ward from `master_wards`, optionally linked to the department it belongs to. */
final class Ward
{
    public function __construct(
        public ?int $id,
        public string $name,
        public ?int $departmentId,
        public ?string $departmentName = null,
    ) {}
}
