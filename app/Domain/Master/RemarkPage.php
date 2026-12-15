<?php

namespace App\Domain\Master;

final readonly class RemarkPage
{
    /** @param list<StandardRemark> $items */
    public function __construct(
        public array $items,
        public int $total,
    ) {}
}
