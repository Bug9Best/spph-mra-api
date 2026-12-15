<?php

namespace App\Domain\Identity;

final class User
{
    public function __construct(
        public ?int $id,
        public string $username,
        public string $passwordHash,
        public string $fullName,
        public Role $role,
        public ?\DateTimeImmutable $createdAt = null,
    ) {}
}
