<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Identity\Role;
use App\Domain\Identity\User;
use App\Domain\Identity\UserRepository;
use App\Infrastructure\Persistence\Models\UserModel;

final class EloquentUserRepository implements UserRepository
{
    public function findById(int $id): ?User
    {
        return ($m = UserModel::find($id)) ? $this->toEntity($m) : null;
    }

    public function findByUsername(string $username): ?User
    {
        return ($m = UserModel::where('username', $username)->first()) ? $this->toEntity($m) : null;
    }

    public function save(User $user): User
    {
        $m = $user->id !== null ? UserModel::findOrFail($user->id) : new UserModel;
        $m->fill([
            'username' => $user->username,
            'password' => $user->passwordHash,
            'fullname' => $user->fullName,
            'role' => $user->role->value,
        ])->save();

        return $this->toEntity($m->refresh());
    }

    public function delete(int $id): void
    {
        UserModel::whereKey($id)->delete();
    }

    public function usernameTaken(string $username, ?int $exceptId = null): bool
    {
        return UserModel::where('username', $username)
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->exists();
    }

    public function all(): array
    {
        return UserModel::orderBy('role')->orderByDesc('created_at')->orderByDesc('id')->get()
            ->map(fn (UserModel $m) => $this->toEntity($m))->all();
    }

    private function toEntity(UserModel $m): User
    {
        return new User(
            id: $m->id,
            username: $m->username,
            passwordHash: $m->password,
            fullName: $m->fullname,
            role: Role::from($m->role),
            createdAt: $m->created_at?->toDateTimeImmutable(),
        );
    }
}
