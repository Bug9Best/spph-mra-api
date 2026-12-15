<?php

namespace App\Domain\Report;

use App\Domain\Mra\PsychRehab;

/** One Rehabilitation record row with the audit it belongs to. */
final class PsychRehabEntry
{
    public function __construct(
        public PsychAuditedCase $case,
        public PsychRehab $rehab,
    ) {}
}
