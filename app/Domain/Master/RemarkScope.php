<?php

namespace App\Domain\Master;

/** Which audit form a standard remark belongs to: each has its own topics and remark table. */
enum RemarkScope: string
{
    case Ipd = 'ipd';
    case Opd = 'opd';
}
