<?php

namespace App\Domain\Hait\Action;

/** Where the problem a corrective action fixes was found. */
enum HaitActionSource: string
{
    case Record = 'A1';
    case Icd = 'ICD';
    case Rule = 'RULE';
    case Other = 'OTHER';

    public function label(): string
    {
        return match ($this) {
            self::Record => 'A1/A3 คุณภาพการบันทึก',
            self::Icd => 'ตรวจรหัส ICD',
            self::Rule => 'กฎตรวจอัตโนมัติ',
            self::Other => 'อื่นๆ',
        };
    }
}
