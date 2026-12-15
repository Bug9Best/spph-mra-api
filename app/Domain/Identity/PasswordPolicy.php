<?php

namespace App\Domain\Identity;

use App\Domain\Shared\DomainException;

final class PasswordPolicy
{
    public static function assertValid(string $plain): void
    {
        if (strlen($plain) < 8 || ! preg_match('/[A-Za-z]/', $plain) || ! preg_match('/\d/', $plain)) {
            throw new DomainException('รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร และประกอบด้วยตัวอักษรและตัวเลข', 'password');
        }
    }
}
