<?php

namespace App\Domain\Hait\Rules;

/** One run of the rules over a batch (hait_rule_runs). foundActive sums the counts of the rules that were active. */
final class HaitRuleRun
{
    public function __construct(
        public int $id,
        public int $batchId,
        public string $batchName,
        public string $scope,
        public ?string $periodStart,
        public ?string $periodEnd,
        public string $runAt,
        public int $casesTotal,
        public ?string $note,
        public int $foundActive = 0,
    ) {}
}
