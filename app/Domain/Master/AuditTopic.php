<?php

namespace App\Domain\Master;

final class AuditTopic
{
    public function __construct(
        public int $id,
        public string $name,
    ) {}
}
