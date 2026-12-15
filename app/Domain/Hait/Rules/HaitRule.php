<?php

namespace App\Domain\Hait\Rules;

/** A data-center rule (hait_rules). Mode active counts in the totals, watch is computed but not counted, off is skipped. */
final class HaitRule
{
    public const MODES = ['active', 'watch', 'off'];

    public const SEVERITIES = ['high', 'med', 'low'];

    public function __construct(
        public int $id,
        public string $code,
        public string $scope,
        public string $title,
        public ?string $description,
        public string $ruleType,
        public string $paramsJson,
        public ?string $sourceRef,
        public string $severity,
        public string $mode,
        public int $displayOrder,
    ) {}

    /** Whether a batch of the scope (OPD / IPD) runs this rule. */
    public function appliesTo(string $scope): bool
    {
        return $this->mode !== 'off' && ($this->scope === 'BOTH' || $this->scope === $scope);
    }
}
