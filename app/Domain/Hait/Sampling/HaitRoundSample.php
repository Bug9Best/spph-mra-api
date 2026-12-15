<?php

namespace App\Domain\Hait\Sampling;

/** A drawn record to pull and audit: drawn (waiting), audited (an audit of the round matches it) or skipped with a reason. */
final class HaitRoundSample
{
    public function __construct(
        public int $id,
        public string $hn,
        public ?string $vn,
        public ?string $an,
        public ?string $visitDate,
        public string $stratum,
        public string $status,
        public ?string $skipReason,
        public ?int $auditSessionId,
    ) {}
}
