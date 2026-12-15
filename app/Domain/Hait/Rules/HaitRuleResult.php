<?php

namespace App\Domain\Hait\Rules;

/** A rule's count in one run, with the mode it had then (watch results do not count in the totals). */
final class HaitRuleResult
{
    public function __construct(
        public int $ruleId,
        public string $code,
        public string $title,
        public string $severity,
        public string $mode,
        public int $found,
        public int $total,
        public ?string $description = null,
        public ?string $sourceRef = null,
    ) {}

    public function percent(): float
    {
        return $this->total > 0 ? round($this->found / $this->total * 100, 2) : 0.0;
    }
}
