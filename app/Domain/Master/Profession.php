<?php

namespace App\Domain\Master;

final class Profession
{
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
    ) {}
}
