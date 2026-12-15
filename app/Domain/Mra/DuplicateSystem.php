<?php

namespace App\Domain\Mra;

/** The audit systems the duplicate check knows; a patient's name is compared across all of them. */
enum DuplicateSystem: string
{
    case MraIpd = 'mra_ipd';
    case MraOpd = 'mra_opd';
    case PsychIpd = 'psych_ipd';
    case PsychOpd = 'psych_opd';
    case HaitIpd = 'hait_ipd';
    case HaitOpd = 'hait_opd';
    case HaitIcdOpd = 'hait_icd_o';
    case HaitIcdIpd = 'hait_icd_i';
}
