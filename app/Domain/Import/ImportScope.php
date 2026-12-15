<?php

namespace App\Domain\Import;

/**
 * Which audit set a patient import feeds: the legacy import_batches.system value and the head table
 * the imported rows land in, waiting for an audit. Names come from this fixed map, never from input.
 */
enum ImportScope: string
{
    case Ipd = 'ipd';
    case Opd = 'opd';

    public static function fromSystem(string $system): ?self
    {
        return match ($system) {
            'std_ipd' => self::Ipd,
            'std_opd' => self::Opd,
            default => null,
        };
    }

    public function system(): string
    {
        return $this === self::Ipd ? 'std_ipd' : 'std_opd';
    }

    public function headTable(): string
    {
        return $this === self::Ipd ? 'audit_ipd_head' : 'audit_opd_head';
    }

    public function detailTable(): string
    {
        return $this === self::Ipd ? 'audit_ipd_detail' : 'audit_opd_detail';
    }

    /** AN for IPD, VN for OPD. */
    public function keyColumn(): string
    {
        return $this === self::Ipd ? 'an' : 'vn';
    }

    /** The ward for IPD, the clinic for OPD. */
    public function unitColumn(): string
    {
        return $this === self::Ipd ? 'ward_id' : 'dept_id';
    }

    public function unitTable(): string
    {
        return $this === self::Ipd ? 'master_wards' : 'master_departments';
    }

    /** The file's unit column. */
    public function unitField(): string
    {
        return $this === self::Ipd ? 'ward_name' : 'dept_name';
    }

    /**
     * The date columns of the file, which are the head columns too.
     *
     * @return list<string>
     */
    public function dateFields(): array
    {
        return $this === self::Ipd ? ['admit_date', 'discharge_date'] : ['visit_date'];
    }

    /** The longest AN / VN and HN the head table holds. */
    public function maxKeyLength(): int
    {
        return $this === self::Ipd ? 15 : 20;
    }

    /** Dates a row cannot do without: an OPD visit must have its date (the column is NOT NULL). @return list<string> */
    public function requiredDates(): array
    {
        return $this === self::Ipd ? [] : ['visit_date'];
    }
}
