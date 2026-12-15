<?php

namespace App\Application\Shared;

final class ForbiddenException extends \RuntimeException
{
    public function __construct(string $message = 'ไม่มีสิทธิ์ดำเนินการนี้')
    {
        parent::__construct($message);
    }
}
