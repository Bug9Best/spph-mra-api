<?php

use App\Infrastructure\Persistence\Models\UserModel;
use Illuminate\Support\Facades\Hash;

it('is for admins only', function () {
    signIn('staff');

    $this->getJson('/api/v1/users')->assertForbidden();
});

it('lists admins first, then the newest accounts', function () {
    $admin = signIn('admin', 'boss');
    makeUser(['username' => 'old', 'created_at' => '2025-01-01 00:00:00']);
    makeUser(['username' => 'new', 'created_at' => '2026-01-01 00:00:00']);

    $this->getJson('/api/v1/users')
        ->assertOk()
        ->assertJsonPath('data.*.username', ['boss', 'new', 'old']);
});

it('creates a user with a hashed password', function () {
    signIn('admin');

    $this->postJson('/api/v1/users', ['username' => 'nurse1', 'password' => 'abc12345', 'full_name' => 'พยาบาล หนึ่ง', 'role' => 'staff'])
        ->assertCreated()
        ->assertJsonPath('data.username', 'nurse1')
        ->assertJsonPath('data.full_name', 'พยาบาล หนึ่ง');

    expect(Hash::check('abc12345', UserModel::firstWhere('username', 'nurse1')->password))->toBeTrue();
});

it('refuses a taken username and a weak password', function () {
    signIn('admin', 'boss');

    $this->postJson('/api/v1/users', ['username' => 'boss', 'password' => 'abc12345', 'full_name' => 'x', 'role' => 'staff'])
        ->assertStatus(422)->assertJsonValidationErrors('username');
    $this->postJson('/api/v1/users', ['username' => 'fresh', 'password' => 'abcdefgh', 'full_name' => 'x', 'role' => 'staff'])
        ->assertStatus(422)->assertJsonValidationErrors('password');
});

it('updates a user and keeps the password when none is given', function () {
    signIn('admin');
    $user = makeUser();

    $this->putJson("/api/v1/users/{$user->id}", ['username' => 'somchai2', 'full_name' => 'ชื่อใหม่', 'role' => 'admin', 'password' => ''])
        ->assertOk()
        ->assertJsonPath('data.role', 'admin');

    $fresh = $user->fresh();
    expect($fresh->username)->toBe('somchai2')
        ->and(Hash::check('secret123', $fresh->password))->toBeTrue();
});

it('deletes a user but never the account in use', function () {
    $admin = signIn('admin');
    $user = makeUser();

    $this->deleteJson("/api/v1/users/{$admin->id}")
        ->assertForbidden()
        ->assertJsonPath('message', 'ไม่สามารถลบบัญชีที่กำลังใช้งานอยู่ได้');
    $this->deleteJson("/api/v1/users/{$user->id}")->assertNoContent();

    expect(UserModel::find($user->id))->toBeNull();
});
