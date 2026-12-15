<?php

namespace App\Domain\Hait;

/** HAIT audits come in an outpatient (forms A1 / A2) and an inpatient (forms A3 / A4) scope, as hait_topic_master.scope says. */
enum HaitScope: string
{
    case Opd = 'OPD';
    case Ipd = 'IPD';

    /** The audit_logs.module of the record-quality form (never 'OPD' / 'IPD', which belong to the MRA audits). */
    public function recordModule(): string
    {
        return $this === self::Opd ? 'HAIT_OPD' : 'HAIT_IPD';
    }

    /** The audit_logs.module of the ICD audit form. */
    public function icdModule(): string
    {
        return $this === self::Opd ? 'HAIT_ICD' : 'HAIT_IPD_ICD';
    }
}
