<?php

namespace App\Application\Identity;

final class AuthException extends \RuntimeException
{
    /** @param 'invalid'|'locked' $reason */
    public function __construct(public readonly string $reason, string $message = '')
    {
        parent::__construct($message !== '' ? $message : 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง');
    }

    public static function locked(int $seconds): self
    {
        $minutes = (int) ceil($seconds / 60);

        return new self('locked', "พยายามเข้าสู่ระบบผิดหลายครั้ง บัญชีถูกล็อกชั่วคราว กรุณาลองใหม่ใน {$minutes} นาที");
    }
}
