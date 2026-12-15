<?php

namespace App\Application\Identity;

use App\Domain\Identity\LoginAttempts;
use App\Domain\Identity\PasswordHasher;
use App\Domain\Identity\User;
use App\Domain\Identity\UserRepository;

final class LoginUser
{
    public function __construct(
        private UserRepository $users,
        private PasswordHasher $hasher,
        private LoginAttempts $attempts,
    ) {}

    public function execute(LoginInput $in): User
    {
        $wait = $this->attempts->lockedForSeconds($in->username, $in->ip);
        if ($wait > 0) {
            throw AuthException::locked($wait);
        }

        $user = $this->users->findByUsername($in->username);
        if ($user === null || ! $this->hasher->check($in->password, $user->passwordHash)) {
            $this->attempts->record($in->username, $in->ip, false);
            throw new AuthException('invalid');
        }

        $this->attempts->record($in->username, $in->ip, true);
        if ($this->hasher->needsRehash($user->passwordHash)) {
            $user->passwordHash = $this->hasher->make($in->password);
            $user = $this->users->save($user);
        }

        return $user;
    }
}
