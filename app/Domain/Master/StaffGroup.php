<?php

namespace App\Domain\Master;

/** The three plain name lists behind the "บุคลากรทางการแพทย์" page, one table each. */
enum StaffGroup: string
{
    case Doctors = 'doctors';
    case Nurses = 'nurses';
    case Coders = 'coders';

    public function label(): string
    {
        return match ($this) {
            self::Doctors => 'แพทย์',
            self::Nurses => 'พยาบาล',
            self::Coders => 'เวชสถิติ (Coder)',
        };
    }
}
