<?php

namespace App\Domain\Hait\Action;

/** A corrective action moves forward open → doing → done → verified; only admins move it back. */
enum HaitActionStatus: string
{
    case Open = 'open';
    case Doing = 'doing';
    case Done = 'done';
    case Verified = 'verified';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'เปิดรอบ',
            self::Doing => 'กำลังดำเนินการ',
            self::Done => 'ดำเนินการแล้ว',
            self::Verified => 'ตรวจซ้ำยืนยันผลแล้ว',
        };
    }

    public function rank(): int
    {
        return array_search($this, self::cases(), true);
    }

    public function next(): ?self
    {
        return self::cases()[$this->rank() + 1] ?? null;
    }

    /** Done and verified plans carry a closing time. */
    public function isClosed(): bool
    {
        return $this === self::Done || $this === self::Verified;
    }

    /** Only open and in-progress plans can be late. */
    public function canBeLate(): bool
    {
        return ! $this->isClosed();
    }
}
