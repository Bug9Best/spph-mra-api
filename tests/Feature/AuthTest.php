<?php

use App\Infrastructure\Persistence\Models\UserModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

it('logs in, returns the current user and logs out', function () {
    makeUser();
    $session = loginAs($this);

    withSession($this, $session)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.username', 'somchai')
        ->assertJsonPath('data.full_name', 'สมชาย ใจดี')
        ->assertJsonPath('data.role', 'staff')
        ->assertJsonMissingPath('data.password');

    withSession($this, $session)->postJson('/api/v1/auth/logout')->assertNoContent();
    withSession($this, $session)->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('rejects a wrong password on the username field and records the failure', function () {
    makeUser();

    $this->withHeaders(spa())->postJson('/api/v1/auth/login', ['username' => 'somchai', 'password' => 'bad'])
        ->assertStatus(422)
        ->assertJsonPath('message', 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง');

    expect(DB::table('login_attempts')->where(['username' => 'somchai', 'success' => 0])->count())->toBe(1);
});

it('locks a username after five failures, even for the right password', function () {
    makeUser();
    foreach (range(1, 5) as $_) {
        $this->withHeaders(spa())->postJson('/api/v1/auth/login', ['username' => 'somchai', 'password' => 'bad']);
    }

    $this->withHeaders(spa())->postJson('/api/v1/auth/login', ['username' => 'somchai', 'password' => 'secret123'])
        ->assertStatus(423)
        ->assertJsonPath('message', fn (string $m) => str_contains($m, 'กรุณาลองใหม่ใน 15 นาที'));
});

it('clears the failure streak after a successful login', function () {
    makeUser();
    foreach (range(1, 3) as $_) {
        $this->withHeaders(spa())->postJson('/api/v1/auth/login', ['username' => 'somchai', 'password' => 'bad']);
    }
    loginAs($this);

    expect(DB::table('login_attempts')->where(['username' => 'somchai', 'success' => 0])->count())->toBe(0);
});

it('accepts a hash made by the legacy PHP app and upgrades its cost', function () {
    makeUser(['password' => password_hash('legacy123', PASSWORD_BCRYPT, ['cost' => 10])]);

    loginAs($this, 'somchai', 'legacy123');

    expect(Hash::needsRehash(UserModel::firstWhere('username', 'somchai')->password))->toBeFalse();
});

it('changes the password when the current one is right', function () {
    makeUser();
    $session = loginAs($this);

    withSession($this, $session)->putJson('/api/v1/auth/password', [
        'current_password' => 'bad', 'password' => 'newpass123', 'password_confirmation' => 'newpass123',
    ])->assertStatus(422)->assertJsonValidationErrors('current_password');

    withSession($this, $session)->putJson('/api/v1/auth/password', [
        'current_password' => 'secret123', 'password' => 'short', 'password_confirmation' => 'short',
    ])->assertStatus(422)->assertJsonValidationErrors('password');

    withSession($this, $session)->putJson('/api/v1/auth/password', [
        'current_password' => 'secret123', 'password' => 'newpass123', 'password_confirmation' => 'newpass123',
    ])->assertNoContent();

    expect(Hash::check('newpass123', UserModel::firstWhere('username', 'somchai')->password))->toBeTrue();
    withSession($this, $session)->getJson('/api/v1/auth/me')->assertOk();
});

it('shows the hospital brand without signing in', function () {
    DB::table('hospital_settings')->insert(['id' => 1, 'hospital_name' => 'โรงพยาบาลทดสอบ']);

    $this->getJson('/api/v1/public/hospital')
        ->assertOk()
        ->assertJsonPath('data.name', 'โรงพยาบาลทดสอบ')
        ->assertJsonPath('data.logo_url', null);
});
