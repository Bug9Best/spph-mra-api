<?php

namespace App\Domain\Report;

/**
 * Which audit set a report reads. The legacy report pages came in IPD / OPD pairs that differ only in
 * these tables and columns, so one report serves both; Psych IPD reads its own tables but the MRA IPD
 * topics, so the IPD criteria and defect reports serve it too. Names come from this fixed map, never from input.
 */
enum AuditModule: string
{
    case Ipd = 'ipd';
    case Opd = 'opd';
    case PsychIpd = 'psych-ipd';

    public function headTable(): string
    {
        return match ($this) {
            self::Ipd => 'audit_ipd_head',
            self::Opd => 'audit_opd_head',
            self::PsychIpd => 'audit_psych_head',
        };
    }

    public function detailTable(): string
    {
        return match ($this) {
            self::Ipd => 'audit_ipd_detail',
            self::Opd => 'audit_opd_detail',
            self::PsychIpd => 'audit_psych_detail',
        };
    }

    public function topicTable(): string
    {
        return $this === self::Opd ? 'audit_opd_topic_master' : 'audit_topic_master';
    }

    /** Inpatient audits: dated by discharge, keyed by AN, grouped by ward, scored on 9 criteria. */
    public function isInpatient(): bool
    {
        return $this !== self::Opd;
    }

    /** The date a case belongs to: discharge for IPD, visit for OPD. */
    public function dateColumn(): string
    {
        return $this->isInpatient() ? 'discharge_date' : 'visit_date';
    }

    /** The case number: AN for IPD, VN for OPD. */
    public function keyColumn(): string
    {
        return $this->isInpatient() ? 'an' : 'vn';
    }

    /** The unit a case is grouped by: the ward for IPD, the clinic for OPD. */
    public function unitColumn(): string
    {
        return $this->isInpatient() ? 'ward_id' : 'dept_id';
    }

    public function unitTable(): string
    {
        return $this->isInpatient() ? 'master_wards' : 'master_departments';
    }

    /** The head column of the case's auditor: on Psych IPD the record auditor (doctor or nurse). */
    public function auditorColumn(): string
    {
        return $this === self::PsychIpd ? 'doc_auditor_id' : 'auditor_id';
    }

    /** The audit_logs.module value of the module's saves. */
    public function logModule(): string
    {
        return match ($this) {
            self::Ipd => 'IPD',
            self::Opd => 'OPD',
            self::PsychIpd => 'PSYCH',
        };
    }

    /**
     * Rows with no full score were imported and never audited (the legacy OPD "draft"; on IPD, placeholders with
     * no topic rows; a saved IPD audit always has a full score, as topics 1-6 and 12 cannot be NA). Every report
     * leaves them out but the OPD backlog, which lists them; legacy IPD reports counted them as 0%. Psych IPD
     * reports keep every row, as before.
     */
    public function hasDrafts(): bool
    {
        return $this === self::Ipd || $this === self::Opd;
    }

    /**
     * Topics the IPD criteria summary treats as probably not applicable when they score 0 but were not marked NA
     * (old audits did not always mark them); the legacy OPD summary had no such rule.
     *
     * @return list<int>
     */
    public function optionalTopics(): array
    {
        return $this->isInpatient() ? [7, 8, 9, 10, 11] : [];
    }

    /** The most criteria a topic of the module has (c1-c9 on IPD, c1-c7 on OPD). */
    public function maxItems(): int
    {
        return $this->isInpatient() ? 9 : 7;
    }

    /** How the reports name a case with no ward or clinic. */
    public function noUnitName(): string
    {
        return $this->isInpatient() ? 'ไม่ระบุหอผู้ป่วย' : 'ไม่ระบุคลินิก/แผนก';
    }
}
