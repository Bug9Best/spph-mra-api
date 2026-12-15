<?php

namespace App\Domain\Identity;

interface UserRepository
{
    public function findById(int $id): ?User;

    public function findByUsername(string $username): ?User;

    public function save(User $user): User;

    public function delete(int $id): void;

    public function usernameTaken(string $username, ?int $exceptId = null): bool;

    /** Admins first, then the newest accounts, as the legacy list shows them. @return list<User> */
    public function all(): array;
}
