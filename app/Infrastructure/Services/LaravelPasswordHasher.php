<?php

namespace App\Infrastructure\Services;

use App\Domain\Identity\PasswordHasher;
use Illuminate\Support\Facades\Hash;

final class LaravelPasswordHasher implements PasswordHasher
{
    public function make(string $plain): string
    {
        return Hash::make($plain);
    }

    public function check(string $plain, string $hash): bool
    {
        return Hash::check($plain, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return Hash::needsRehash($hash);
    }
}
