<?php

namespace App\Application\Identity;

use App\Application\Shared\ForbiddenException;
use App\Application\Shared\NotFoundException;
use App\Domain\Identity\PasswordHasher;
use App\Domain\Identity\PasswordPolicy;
use App\Domain\Identity\Role;
use App\Domain\Identity\User;
use App\Domain\Identity\UserRepository;
use App\Domain\Shared\DomainException;

final class ManageUsers
{
    public function __construct(private UserRepository $users, private PasswordHasher $hasher) {}

    /** @return list<User> */
    public function list(): array
    {
        return $this->users->all();
    }

    public function create(string $username, string $password, string $fullName, Role $role): User
    {
        $username = trim($username);
        $this->assertUsernameFree($username);
        PasswordPolicy::assertValid($password);

        return $this->users->save(new User(
            id: null,
            username: $username,
            passwordHash: $this->hasher->make($password),
            fullName: trim($fullName),
            role: $role,
        ));
    }

    /** An empty password keeps the current one. */
    public function update(int $id, string $username, string $fullName, Role $role, string $password = ''): User
    {
        $user = $this->users->findById($id) ?? throw new NotFoundException;
        $username = trim($username);
        $this->assertUsernameFree($username, $id);

        $user->username = $username;
        $user->fullName = trim($fullName);
        $user->role = $role;
        if ($password !== '') {
            PasswordPolicy::assertValid($password);
            $user->passwordHash = $this->hasher->make($password);
        }

        return $this->users->save($user);
    }

    public function delete(int $id, int $actorId): void
    {
        if ($id === $actorId) {
            throw new ForbiddenException('ไม่สามารถลบบัญชีที่กำลังใช้งานอยู่ได้');
        }
        $this->users->findById($id) ?? throw new NotFoundException;
        $this->users->delete($id);
    }

    private function assertUsernameFree(string $username, ?int $exceptId = null): void
    {
        if ($this->users->usernameTaken($username, $exceptId)) {
            throw new DomainException('Username นี้มีอยู่ในระบบแล้ว', 'username');
        }
    }
}
