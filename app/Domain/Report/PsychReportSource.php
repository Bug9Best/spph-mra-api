<?php

namespace App\Domain\Report;

/** The rows the Psych auditor and rehab reports are worked out from, picked by audit date as the legacy reports did. */
interface PsychReportSource
{
    /** @return list<PsychAuditedCase> */
    public function cases(PsychModule $module, string $from, string $to): array;

    /** The rehab rows of the same audits, optionally of one profession. @return list<PsychRehabEntry> */
    public function rehab(PsychModule $module, string $from, string $to, ?int $professionId = null): array;
}
