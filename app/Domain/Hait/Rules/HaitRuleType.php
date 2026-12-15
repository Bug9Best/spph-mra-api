<?php

namespace App\Domain\Hait\Rules;

/** The kinds of data-center rule (MOPH manual 2558 pp.25-33, forms B1-B3 / C1). */
enum HaitRuleType: string
{
    case SexSpecific = 'sex_specific';
    case PdxInSet = 'pdx_in_set';
    case RequiredCompanion = 'required_companion';
    case ForbiddenCombo = 'forbidden_combo';
    case ProcInList = 'proc_in_list';
    case FormatLength = 'format_length';
    case CodeInList = 'code_in_list';

    public function label(): string
    {
        return match ($this) {
            self::SexSpecific => 'รหัสเฉพาะเพศ',
            self::PdxInSet => 'รหัสโรคหลักที่ห้ามใช้',
            self::RequiredCompanion => 'ต้องมีรหัสร่วม',
            self::ForbiddenCombo => 'ห้ามใช้ร่วมกัน',
            self::ProcInList => 'รหัสหัตถการที่ไม่ต้องให้',
            self::FormatLength => 'ความยาวรหัส',
            self::CodeInList => 'รหัสที่ไม่สมควรใช้',
        };
    }
}
