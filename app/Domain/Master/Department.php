<?php

namespace App\Domain\Master;

/** A clinic code (01–99) and its name, from `master_departments`. */
final class Department
{
    public function __construct(
        public ?int $id,
        public string $code,
        public string $name,
    ) {}
}
