<?php

namespace App\Application\Shared;

final class NotFoundException extends \RuntimeException
{
    public function __construct(string $message = 'ไม่พบข้อมูลที่ต้องการ')
    {
        parent::__construct($message);
    }
}
