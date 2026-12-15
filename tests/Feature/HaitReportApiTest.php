<?php

use App\Domain\Shared\Clock;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->app->instance(Clock::class, new class implements Clock
    {
        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable('2026-11-15 10:00:00');
        }
    });
    DB::table('hait_settings')->insert(['setting_key' => 'hait_enabled', 'setting_value' => '1']);
    DB::table('master_auditors')->insert([
        ['id' => 1, 'name' => 'ผู้ตรวจ ก', 'profession_id' => 1, 'is_active' => 1],
        ['id' => 2, 'name' => 'ผู้ตรวจ ข', 'profession_id' => 1, 'is_active' => 1],
    ]);
    DB::table('hait_rounds')->insert([
        ['id' => 1, 'name' => 'OPD ไตรมาส 2', 'scope' => 'OPD', 'status' => 'open', 'period_start' => '2026-01-01', 'period_end' => '2026-03-31', 'target_n' => 4],
        ['id' => 2, 'name' => 'OPD ไตรมาส 3', 'scope' => 'OPD', 'status' => 'draft', 'period_start' => '2026-04-01', 'period_end' => '2026-06-30', 'target_n' => 2],
        ['id' => 3, 'name' => 'IPD ปี 2568', 'scope' => 'IPD', 'status' => 'closed', 'period_start' => '2024-10-01', 'period_end' => '2025-09-30', 'target_n' => 0],
    ]);
    DB::table('hait_round_quota')->insert([
        ['round_id' => 1, 'stratum_code' => 'A', 'quota_pct' => 50, 'quota_n' => 2],
        ['round_id' => 1, 'stratum_code' => 'B', 'quota_pct' => 50, 'quota_n' => 2],
    ]);
    DB::table('hait_round_sample')->insert([
        ['round_id' => 1, 'stratum_code' => 'A', 'hn' => 'HN1', 'vn' => 'VN1', 'status' => 'drawn'],
        ['round_id' => 1, 'stratum_code' => 'A', 'hn' => 'HN2', 'vn' => 'VN2', 'status' => 'skipped'],
        ['round_id' => 1, 'stratum_code' => 'B', 'hn' => 'HN3', 'vn' => 'VN3', 'status' => 'drawn'],
    ]);
    // HN1 has an A1 of round 1, so reading the round marks it audited.
    DB::table('audit_hait_opd_head')->insert([
        ['session_id' => 1, 'hn' => 'HN1', 'vn' => 'VN1', 'pt_name' => 'ก', 'visit_date' => '2025-01-10', 'auditor_id' => 1, 'round_id' => 1, 'total_full_score' => 17, 'total_percent' => 80],
        ['session_id' => 2, 'hn' => 'HN9', 'vn' => 'VN9', 'pt_name' => 'ข', 'visit_date' => '2025-01-11', 'auditor_id' => 1, 'round_id' => 1, 'total_full_score' => 17, 'total_percent' => 60],
    ]);
    DB::table('audit_hait_icd_head')->insert([
        ['session_id' => 1, 'hn' => 'HN1', 'vn' => 'VN1', 'pt_name' => 'ก', 'visit_date' => '2025-01-10', 'auditor_id' => 1, 'recorder_id' => 1, 'round_id' => 1, 'scope' => 'OPD', 'total_codes' => 3, 'correct_codes' => 2, 'accuracy_percent' => 66.67],
    ]);
    DB::table('audit_hait_icd_detail')->insert([
        ['id' => 1, 'session_id' => 1, 'code_type' => 'PDX', 'icd_type' => '1', 'seq' => 1, 'doc_code' => 'E119', 'audit_code' => 'E118', 'assessment_code' => 'A', 'diagnosis_text' => 'x'],
        ['id' => 2, 'session_id' => 1, 'code_type' => 'SDX', 'icd_type' => '2', 'seq' => 2, 'doc_code' => 'I10', 'audit_code' => null, 'assessment_code' => 'Y', 'diagnosis_text' => 'x'],
        ['id' => 3, 'session_id' => 1, 'code_type' => 'SDX', 'icd_type' => '2', 'seq' => 3, 'doc_code' => 'E785', 'audit_code' => null, 'assessment_code' => 'Y', 'diagnosis_text' => 'x'],
    ]);
});

it('opens on the fiscal year of the latest audit when the current one has none', function () {
    signIn('staff');

    $this->getJson('/api/v1/hait/reports/options')->assertOk()
        ->assertJsonPath('data.fiscal_year', 2568)
        ->assertJsonPath('data.rounds.*.id', [3, 2, 1]);
});

it('shows the newest round of the period with its quota progress', function () {
    signIn('staff');

    $res = $this->getJson('/api/v1/hait/reports/round-progress?fy=2569&start=2026-01-01&end=2026-12-31')->assertOk();
    expect($res->json('data.rounds.*.id'))->toBe([2, 1])->and($res->json('data.round.id'))->toBe(2)->and($res->json('data.progress'))->toBe([]);

    $res = $this->getJson('/api/v1/hait/reports/round-progress?fy=2569&start=2026-01-01&end=2026-12-31&round_id=1')->assertOk();
    expect($res->json('data.round.id'))->toBe(1)
        ->and(array_map(fn ($p) => [$p['code'], $p['quota'], $p['drawn'], $p['audited'], $p['skipped'], $p['remaining']], $res->json('data.progress')))
        ->toBe([['A', 2, 2, 1, 1, 1], ['B', 2, 1, 0, 0, 2]]);
});

it('compares the rounds of the period oldest first', function () {
    signIn('staff');

    $res = $this->getJson('/api/v1/hait/reports/round-compare?fy=2569&start=2025-09-01&end=2026-12-31&scope=opd')->assertOk();

    expect($res->json('data.rounds.*.id'))->toBe([1, 2])
        ->and($res->json('data.rounds.0'))->toMatchArray([
            'drawn' => 3, 'audited' => 1, 'record_n' => 2, 'record_pct' => 70, 'icd_n' => 1, 'icd_pct' => 66.67,
            'codes' => 3, 'correct' => 2, 'correct_pct' => 66.67, 'letters' => [1, 0, 0, 0, 0, 0, 0, 0],
        ])
        ->and($res->json('data.rounds.1.record_pct'))->toBeNull();
});

it('sums up the plans, the late ones and the before and after of verified plans', function () {
    signIn('staff');
    $plan = fn (array $a) => DB::table('hait_actions')->insert(array_merge(['round_id' => null, 'reaudit_round_id' => null, 'due_date' => null, 'closed_at' => null, 'action' => 'แก้ไข'], $a));
    $plan(['id' => 1, 'scope' => 'OPD', 'source' => 'ICD', 'problem' => 'รหัสผิด', 'status' => 'doing', 'due_date' => '2026-11-01', 'created_at' => '2024-05-01 09:00:00']);
    $plan(['id' => 2, 'scope' => 'OPD', 'source' => 'A1', 'problem' => 'บันทึกไม่ครบ', 'status' => 'verified', 'due_date' => '2026-01-01', 'round_id' => 1, 'reaudit_round_id' => 2, 'created_at' => '2025-11-01 09:00:00', 'closed_at' => '2025-11-11 15:00:00']);
    $plan(['id' => 3, 'scope' => 'IPD', 'source' => 'RULE', 'problem' => 'เก่า', 'status' => 'done', 'created_at' => '2024-05-01 09:00:00', 'closed_at' => '2024-05-02 09:00:00']);

    $res = $this->getJson('/api/v1/hait/reports/action-status?fy=2569')->assertOk();

    expect($res->json('data'))->toMatchArray([
        'total' => 2,
        'by_status' => ['open' => 0, 'doing' => 1, 'done' => 0, 'verified' => 1],
        'closed_count' => 1,
        'avg_close_days' => 10,
    ])
        ->and($res->json('data.by_source.A1.verified'))->toBe(1)
        ->and($res->json('data.overdue'))->toBe([['id' => 1, 'scope' => 'OPD', 'source' => 'ICD', 'status' => 'doing', 'problem' => 'รหัสผิด', 'owner_name' => null, 'due_date' => '2026-11-01', 'days_late' => 14]])
        ->and($res->json('data.before_after.0'))->toMatchArray([
            'id' => 2, 'round' => 'OPD ไตรมาส 2', 'reaudit_round' => 'OPD ไตรมาส 3',
            'before' => ['record' => 70, 'icd' => 66.67], 'after' => ['record' => null, 'icd' => null],
        ]);
});

it('compares the two auditors for admins only', function () {
    signIn('staff');
    $this->getJson('/api/v1/hait/reports/agreement?scope=opd')->assertForbidden();

    signIn('admin', 'boss');
    $case = DB::table('hait_review_case')->insertGetId(['icd_head_id' => 1, 'round_id' => 1, 'reviewer_id' => 2, 'status' => 'done']);
    DB::table('hait_icd_review')->insert([
        ['review_case_id' => $case, 'detail_id' => 1, 'assessment_code' => 'A', 'audit_code' => 'E118'],
        ['review_case_id' => $case, 'detail_id' => 2, 'assessment_code' => 'C', 'audit_code' => 'I109'],
        ['review_case_id' => $case, 'detail_id' => 3, 'assessment_code' => 'Y', 'audit_code' => null],
    ]);

    $res = $this->getJson('/api/v1/hait/reports/agreement?scope=opd&round_id=1')->assertOk();

    expect($res->json('data'))->toMatchArray([
        'n' => 3, 'cases' => 1, 'pct_exact' => 66.67, 'labels' => ['Y', 'A', 'C'],
        'matrix' => [[1, 0, 1], [0, 1, 0], [0, 0, 0]],
    ])
        ->and($res->json('data.disagreements'))->toHaveCount(1)
        ->and($res->json('data.disagreements.0'))->toMatchArray(['case_id' => $case, 'doc_code' => 'I10', 'a' => 'Y', 'b' => 'C', 'b_code' => 'I109', 'first_name' => 'ผู้ตรวจ ก', 'reviewer_name' => 'ผู้ตรวจ ข']);
    $this->getJson('/api/v1/hait/reports/agreement?scope=opd&fy=2569')->assertJsonPath('data.n', 0);
});
