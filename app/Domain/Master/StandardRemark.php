<?php

namespace App\Domain\Master;

/** A ready-made remark that auditors pick from the Remark drop-down of one audit topic. */
final class StandardRemark
{
    public function __construct(
        public ?int $id,
        public int $topicId,
        public string $text,
        public ?string $topicName = null,
    ) {}
}
