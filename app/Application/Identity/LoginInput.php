<?php

namespace App\Application\Identity;

final readonly class LoginInput
{
    public function __construct(
        public string $username,
        public string $password,
        public string $ip,
    ) {}
}
