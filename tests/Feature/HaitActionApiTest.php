<?php

use App\Domain\Shared\Clock;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->app->instance(Clock::class, new class implements Clock
    {
        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable('2026-06-15 10:00:00');
        }
    });
    DB::table('hait_settings')->insert(['setting_key' => 'hait_enabled', 'setting_value' => '1']);
    DB::table('hait_rounds')->insert([
        ['id' => 1, 'name' => 'OPD รอบ 1', 'scope' => 'OPD', 'period_start' => '2026-01-01', 'period_end' => '2026-03-31'],
        ['id' => 2, 'name' => 'IPD รอบ 1', 'scope' => 'IPD', 'period_start' => '2026-01-01', 'period_end' => '2026-03-31'],
    ]);
    DB::table('hait_action_templates')->insert([
        ['id' => 1, 'source' => 'ICD', 'title' => 'ให้รหัสผิดพลาด (A)', 'problem' => 'รหัสผิด', 'cause' => null, 'action' => 'อบรม', 'display_order' => 2],
        ['id' => 2, 'source' => 'A1', 'title' => 'คะแนนต่ำ', 'problem' => 'คะแนนต่ำ', 'cause' => 'ไม่บันทึก', 'action' => 'ติดตาม', 'display_order' => 1],
    ]);
});

function haitActionBody(array $overrides = []): array
{
    return array_merge([
        'scope' => 'OPD', 'source' => 'ICD', 'problem' => ' รหัสไม่ครบ ', 'cause' => '', 'action' => 'ทบทวนกับผู้ให้รหัส',
        'owner_name' => 'งานเวชระเบียน', 'due_date' => '2026-06-30', 'status' => 'open', 'round_id' => 1, 'reaudit_round_id' => null, 'result_note' => null,
    ], $overrides);
}

function haitActionRow(array $overrides = []): int
{
    return DB::table('hait_actions')->insertGetId(array_merge([
        'scope' => 'OPD', 'source' => 'OTHER', 'problem' => 'ปัญหา', 'action' => 'แก้ไข', 'status' => 'open',
    ], $overrides));
}

it('creates a plan for anyone signed in and closes it when saved as done', function () {
    $user = signIn('staff');

    $id = $this->postJson('/api/v1/hait/actions', haitActionBody())->assertCreated()->json('data.id');
    $done = $this->postJson('/api/v1/hait/actions', haitActionBody(['status' => 'done']))->assertCreated()->json('data.id');

    $this->getJson("/api/v1/hait/actions/{$id}")->assertOk()
        ->assertJsonPath('data.problem', 'รหัสไม่ครบ')
        ->assertJsonPath('data.cause', null)
        ->assertJsonPath('data.round_id', 1)
        ->assertJsonPath('data.closed_at', null);
    expect(DB::table('hait_actions')->where('id', $done)->value('closed_at'))->toStartWith('2026-06-15 10:00:00');
    $this->assertDatabaseHas('audit_logs', ['module' => 'HAIT_ACTION', 'session_id' => $id, 'action' => 'create', 'user_id' => $user->id]);
});

it('refuses a plan without a problem or fix, or with an unknown round', function () {
    signIn('staff');

    $this->postJson('/api/v1/hait/actions', haitActionBody(['problem' => '  ', 'action' => '']))
        ->assertUnprocessable()->assertJsonValidationErrors(['problem' => 'กรุณากรอกปัญหาที่พบ', 'action' => 'กรุณากรอกแนวทางแก้ไข']);
    $this->postJson('/api/v1/hait/actions', haitActionBody(['reaudit_round_id' => 9]))
        ->assertUnprocessable()->assertJsonValidationErrors(['reaudit_round_id' => 'รอบตรวจซ้ำ ไม่ถูกต้อง']);
    $this->postJson('/api/v1/hait/actions', haitActionBody(['due_date' => '2026-02-30']))
        ->assertUnprocessable()->assertJsonValidationErrors('due_date');
});

it('lists late plans first and counts by status for the scope and round', function () {
    signIn('staff');
    $late = haitActionRow(['status' => 'doing', 'due_date' => '2026-06-01']);
    $openNoDue = haitActionRow();
    $openSoon = haitActionRow(['due_date' => '2026-07-01']);
    $done = haitActionRow(['status' => 'done', 'due_date' => '2026-01-01']);
    haitActionRow(['scope' => 'IPD', 'due_date' => '2026-01-01']);

    $res = $this->getJson('/api/v1/hait/actions?scope=OPD')->assertOk();

    expect($res->json('data.*.id'))->toBe([$late, $openSoon, $openNoDue, $done])
        ->and($res->json('data.0.days_late'))->toBe(14)
        ->and($res->json('data.3.days_late'))->toBeNull()
        ->and($res->json('meta'))->toBe(['counts' => ['open' => 2, 'doing' => 1, 'done' => 1, 'verified' => 0], 'overdue' => 1]);
    $this->getJson('/api/v1/hait/actions?overdue=1')->assertJsonPath('data.*.id', [5, $late])->assertJsonPath('meta.overdue', 2);
    $this->getJson('/api/v1/hait/actions?status=done&scope=OPD')->assertJsonPath('data.*.id', [$done])->assertJsonPath('meta.counts.open', 2);
});

it('moves a plan forward for anyone but back only for admins', function () {
    signIn('staff');
    $id = haitActionRow(['status' => 'doing']);

    $this->postJson("/api/v1/hait/actions/{$id}/advance")->assertOk()->assertJsonPath('data', ['status' => 'done', 'label' => 'ดำเนินการแล้ว']);
    expect(DB::table('hait_actions')->where('id', $id)->value('closed_at'))->toStartWith('2026-06-15');
    $this->putJson("/api/v1/hait/actions/{$id}", haitActionBody(['status' => 'doing']))
        ->assertUnprocessable()->assertJsonValidationErrors(['status' => 'การย้อนสถานะ (เปิดใหม่) ทำได้เฉพาะผู้ดูแลระบบ']);
    $this->putJson("/api/v1/hait/actions/{$id}", haitActionBody(['status' => 'verified', 'result_note' => 'ดีขึ้น']))->assertNoContent();
    expect(DB::table('hait_actions')->where('id', $id)->value('closed_at'))->toStartWith('2026-06-15');
    $this->postJson("/api/v1/hait/actions/{$id}/advance")->assertUnprocessable()->assertJsonPath('message', 'แผนนี้อยู่ในสถานะสุดท้ายแล้ว');
    $this->postJson("/api/v1/hait/actions/{$id}/reopen")->assertForbidden();
    $this->deleteJson("/api/v1/hait/actions/{$id}")->assertForbidden();
    $this->assertDatabaseHas('audit_logs', ['module' => 'HAIT_ACTION', 'session_id' => $id, 'action' => 'status:verified']);

    signIn('admin', 'boss');
    $this->postJson("/api/v1/hait/actions/{$id}/reopen")->assertNoContent();
    expect(DB::table('hait_actions')->where('id', $id)->first())->status->toBe('open')->closed_at->toBeNull();
    $this->assertDatabaseHas('audit_logs', ['module' => 'HAIT_ACTION', 'session_id' => $id, 'action' => 'reopen:open']);
    $this->deleteJson("/api/v1/hait/actions/{$id}")->assertNoContent();
    $this->deleteJson("/api/v1/hait/actions/{$id}")->assertNotFound();
});

it('keeps the first closing time while a plan stays closed', function () {
    signIn('admin');
    $id = haitActionRow(['status' => 'done', 'closed_at' => '2026-04-02 11:00:00']);

    $this->putJson("/api/v1/hait/actions/{$id}", haitActionBody(['status' => 'verified']))->assertNoContent();

    expect(DB::table('hait_actions')->where('id', $id)->value('closed_at'))->toStartWith('2026-04-02 11:00:00');
});

it('gives the rounds and the templates in their order', function () {
    signIn('staff');

    $this->getJson('/api/v1/hait/actions/options')->assertOk()
        ->assertJsonPath('data.rounds.*.id', [2, 1])
        ->assertJsonPath('data.rounds.0.scope', 'IPD')
        ->assertJsonPath('data.templates.*.title', ['คะแนนต่ำ', 'ให้รหัสผิดพลาด (A)']);
});
