<?php

namespace App\Domain\Identity;

interface PasswordHasher
{
    public function make(string $plain): string;

    public function check(string $plain, string $hash): bool;

    /** True for hashes made with an older cost, which are upgraded at the next sign-in as the legacy app did. */
    public function needsRehash(string $hash): bool;
}
