<?php

namespace App\Domain\Report;

use App\Domain\Mra\PsychAudit;
use App\Domain\Mra\PsychOpdAudit;
use App\Domain\Mra\PsychRehab;

/** Which Psych audit set the Psych auditor and rehab reports read. Names come from this fixed map, never from input. */
enum PsychModule: string
{
    case Ipd = 'ipd';
    case Opd = 'opd';

    public function headTable(): string
    {
        return $this === self::Ipd ? 'audit_psych_head' : 'audit_psych_opd_head';
    }

    public function rehabTable(): string
    {
        return $this === self::Ipd ? 'audit_psych_rehab' : 'audit_psych_opd_rehab';
    }

    /** The case number: AN for IPD, VN for OPD. */
    public function keyColumn(): string
    {
        return $this === self::Ipd ? 'an' : 'vn';
    }

    /** The head column of the case's auditor: the record auditor on IPD, the auditor on OPD. */
    public function auditorColumn(): string
    {
        return $this === self::Ipd ? 'doc_auditor_id' : 'auditor_id';
    }

    public function rehabTopic(): int
    {
        return $this === self::Ipd ? PsychAudit::REHAB_TOPIC : PsychOpdAudit::REHAB_TOPIC;
    }

    public function rehabCriteria(): int
    {
        return $this === self::Ipd ? PsychRehab::CRITERIA : PsychRehab::OPD_CRITERIA;
    }

    /**
     * Who a rehab row is credited to in the "by auditor" report: its own auditor on IPD; on OPD the audit's
     * auditor, as the legacy OPD report did at the users' request (the OPD rehab auditor is optional).
     */
    public function rehabByHeadAuditor(): bool
    {
        return $this === self::Opd;
    }
}
