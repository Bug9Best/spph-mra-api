<?php

namespace App\Domain\Report;

/** One topic row of a case (a detail row) as the reports read it. */
final class ReportDetail
{
    /** @param  list<int>  $checked  criteria ticked, 1-9 */
    public function __construct(
        public int $caseId,
        public int $topicId,
        public bool $na,
        public bool $missing,
        public bool $noRecord,
        public array $checked,
        public float $rawScore,
        public float $maxScore,
        public ?string $remark,
    ) {}
}
