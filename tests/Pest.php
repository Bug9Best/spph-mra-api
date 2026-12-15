<?php

use App\Infrastructure\Persistence\Models\UserModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

/** Headers that make Sanctum treat the request as coming from the SPA. */
function spa(): array
{
    return ['Origin' => 'http://localhost:4210', 'Referer' => 'http://localhost:4210/'];
}

function makeUser(array $overrides = []): UserModel
{
    return UserModel::create(array_merge([
        'username' => 'somchai',
        'password' => Hash::make('secret123'),
        'fullname' => 'สมชาย ใจดี',
        'role' => 'staff',
    ], $overrides));
}

/** Logs in through the real endpoint and returns the session cookie for later calls. */
function loginAs(TestCase $t, string $username = 'somchai', string $password = 'secret123'): array
{
    $res = $t->withHeaders(spa())->postJson('/api/v1/auth/login', compact('username', 'password'));
    $res->assertOk();
    $cookie = collect($res->headers->getCookies())->first(fn ($c) => str_ends_with($c->getName(), 'session'));

    return [$cookie->getName(), $cookie->getValue()];
}

/** Sends a request as the holder of a session cookie, re-reading the session like a new request. */
function withSession(TestCase $t, array $cookie): TestCase
{
    app('auth')->forgetGuards();

    return $t->withHeaders(spa())->withUnencryptedCookie($cookie[0], $cookie[1]);
}

function signIn(string $role = 'staff', string $username = 'tester'): UserModel
{
    $user = makeUser(['username' => $username, 'role' => $role, 'fullname' => 'ผู้ทดสอบ '.$username]);
    test()->actingAs($user);

    return $user;
}
