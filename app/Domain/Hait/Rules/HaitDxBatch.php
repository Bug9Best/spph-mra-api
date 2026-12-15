<?php

namespace App\Domain\Hait\Rules;

/** An imported batch of codes (hait_dx_batches); it names patients, so only admins see it. */
final class HaitDxBatch
{
    public function __construct(
        public int $id,
        public string $name,
        public string $scope,
        public ?string $periodStart,
        public ?string $periodEnd,
        public int $visitCount,
        public int $codeCount,
        public ?string $note,
        public ?string $createdAt,
        public int $runs = 0,
    ) {}
}
