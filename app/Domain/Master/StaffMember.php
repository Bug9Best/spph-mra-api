<?php

namespace App\Domain\Master;

final class StaffMember
{
    public function __construct(
        public ?int $id,
        public string $name,
    ) {}
}
