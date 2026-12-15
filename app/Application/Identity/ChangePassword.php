<?php

namespace App\Application\Identity;

use App\Domain\Identity\PasswordHasher;
use App\Domain\Identity\PasswordPolicy;
use App\Domain\Identity\UserRepository;

final class ChangePassword
{
    public function __construct(private UserRepository $users, private PasswordHasher $hasher) {}

    public function execute(int $userId, string $current, string $new): void
    {
        $user = $this->users->findById($userId) ?? throw new AuthException('invalid');

        if (! $this->hasher->check($current, $user->passwordHash)) {
            throw new AuthException('invalid', 'รหัสผ่านปัจจุบันไม่ถูกต้อง');
        }
        PasswordPolicy::assertValid($new);

        $user->passwordHash = $this->hasher->make($new);
        $this->users->save($user);
    }
}
