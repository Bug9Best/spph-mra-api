<?php

namespace App\Infrastructure\Services;

use App\Domain\Shared\Clock;

final class SystemClock implements Clock
{
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone(config('app.timezone')));
    }
}
