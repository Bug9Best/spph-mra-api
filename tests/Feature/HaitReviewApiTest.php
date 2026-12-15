<?php

use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::table('hait_settings')->insert([
        ['setting_key' => 'hait_enabled', 'setting_value' => '1'],
        ['setting_key' => 'review_pct', 'setting_value' => '25'],
    ]);
    DB::table('master_auditors')->insert([
        ['id' => 1, 'name' => 'ผู้ตรวจ ก', 'profession_id' => 1, 'is_active' => 1],
        ['id' => 2, 'name' => 'ผู้ตรวจ ข', 'profession_id' => 1, 'is_active' => 1],
        ['id' => 3, 'name' => 'ผู้ตรวจ ค', 'profession_id' => 1, 'is_active' => 1],
        ['id' => 4, 'name' => 'ผู้ตรวจที่เลิกใช้', 'profession_id' => 1, 'is_active' => 0],
    ]);
    DB::table('hait_rounds')->insert([
        ['id' => 1, 'name' => 'OPD รอบ 1', 'scope' => 'OPD', 'period_start' => '2026-01-01', 'period_end' => '2026-03-31'],
        ['id' => 2, 'name' => 'IPD รอบ 1', 'scope' => 'IPD', 'period_start' => '2026-01-01', 'period_end' => '2026-03-31'],
    ]);
    // 8 ICD audits of round 1 with two codes each (auditors 1 and 2 by turns), and one without codes that is never drawn.
    foreach (range(1, 9) as $i) {
        DB::table('audit_hait_icd_head')->insert([
            'session_id' => $i, 'hn' => "HN{$i}", 'vn' => "VN{$i}", 'pt_name' => "ผู้ป่วย {$i}", 'visit_date' => '2026-01-1'.($i % 10),
            'auditor_id' => $i % 2 ? 1 : 2, 'recorder_id' => 1, 'round_id' => 1, 'scope' => 'OPD',
        ]);
        if ($i < 9) {
            DB::table('audit_hait_icd_detail')->insert([
                ['session_id' => $i, 'code_type' => 'PDX', 'icd_type' => '1', 'seq' => 1, 'doc_code' => 'E119', 'audit_code' => 'E118', 'assessment_code' => 'A', 'diagnosis_text' => 'เบาหวาน'],
                ['session_id' => $i, 'code_type' => 'PROC', 'icd_type' => 'P', 'seq' => 2, 'doc_code' => '9904', 'audit_code' => null, 'assessment_code' => 'Y', 'diagnosis_text' => 'ฉีดยา'],
            ]);
        }
    }
});

function drawReviews(array $overrides = []): array
{
    return test()->postJson('/api/v1/hait/reviews/draw', array_merge([
        'round_id' => 1, 'scope' => 'OPD', 'seed' => 'abc 123!', 'pool' => [1, 2, 3],
    ], $overrides))->assertOk()->json('data');
}

it('keeps the round view and drawing for admins', function () {
    signIn('staff');

    $this->getJson('/api/v1/hait/reviews?scope=OPD')->assertForbidden();
    $this->postJson('/api/v1/hait/reviews/draw', [])->assertForbidden();
    $this->deleteJson('/api/v1/hait/reviews/rounds/1')->assertForbidden();
    $this->putJson('/api/v1/hait/reviews/cases/1/reviewer', ['reviewer_id' => 1])->assertForbidden();
});

it('draws review_pct of the audited records and never gives a record to its first auditor', function () {
    signIn('admin');

    $draw = drawReviews();

    expect($draw)->toMatchArray(['drawn' => 2, 'candidates' => 8, 'unassigned' => 0, 'seed' => 'abc123', 'target' => 2]);
    $view = $this->getJson('/api/v1/hait/reviews?scope=OPD')->assertOk()->json('data');
    expect($view['round_id'])->toBe(1)
        ->and($view['heads'])->toBe(8)
        ->and($view['review_pct'])->toEqual(25)
        ->and($view['draw']['seed'])->toBe('abc123')
        ->and($view['draw']['n'])->toBe('8')
        ->and(array_column($view['reviewers'], 'id'))->toBe([1, 2, 3])
        ->and($view['cases'])->toHaveCount(2);
    foreach ($view['cases'] as $case) {
        expect($case['reviewer_id'])->not->toBe($case['first_auditor_id'])
            ->and($case['codes'])->toBe(2)
            ->and($case['status'])->toBe('assigned');
    }
    $this->assertDatabaseHas('audit_logs', ['module' => 'HAIT_REVIEW', 'session_id' => 1, 'action' => 'draw']);
});

it('draws the same records again with the same seed after a clear', function () {
    signIn('admin');
    drawReviews();
    $first = DB::table('hait_review_case')->orderBy('id')->pluck('icd_head_id')->all();

    $this->postJson('/api/v1/hait/reviews/draw', ['round_id' => 1, 'scope' => 'OPD', 'pool' => [1]])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'รอบนี้มีการสุ่มตรวจซ้ำแล้ว — ล้างรายการที่ยังไม่ตรวจก่อนหากต้องการสุ่มใหม่');
    $this->deleteJson('/api/v1/hait/reviews/rounds/1')->assertNoContent();
    expect(DB::table('hait_review_case')->count())->toBe(0)
        ->and(DB::table('hait_settings')->where('setting_key', 'review_seed_1')->exists())->toBeFalse();

    drawReviews();
    expect(DB::table('hait_review_case')->orderBy('id')->pluck('icd_head_id')->all())->toBe($first);
});

it('counts the records no one in the pool may review', function () {
    signIn('admin');
    DB::table('hait_settings')->where('setting_key', 'review_pct')->update(['setting_value' => '100']);

    $draw = drawReviews(['pool' => [1]]);

    expect($draw)->toMatchArray(['drawn' => 4, 'unassigned' => 4, 'target' => 8])
        ->and(DB::table('hait_review_case')->where('reviewer_id', 1)->count())->toBe(4);
});

it('refuses a draw for the wrong scope, an empty pool or a round without ICD audits', function () {
    signIn('admin');

    $this->postJson('/api/v1/hait/reviews/draw', ['round_id' => 1, 'scope' => 'IPD', 'pool' => [1]])
        ->assertUnprocessable()->assertJsonValidationErrors(['round_id' => 'รอบที่เลือกไม่ตรงกับประเภทผู้ป่วย']);
    $this->postJson('/api/v1/hait/reviews/draw', ['round_id' => 1, 'scope' => 'OPD', 'pool' => [4, 99]])
        ->assertUnprocessable()->assertJsonValidationErrors(['pool' => 'กรุณาเลือกผู้ตรวจซ้ำอย่างน้อย 1 คน']);
    $this->postJson('/api/v1/hait/reviews/draw', ['round_id' => 2, 'scope' => 'IPD', 'pool' => [1]])
        ->assertUnprocessable()->assertJsonPath('message', 'รอบนี้ยังไม่มีเวชระเบียนที่ตรวจรหัส ICD แล้ว');
});

it('reassigns a waiting case but not to its first auditor or to a reviewer who has it already', function () {
    signIn('admin');
    $case = DB::table('hait_review_case')->insertGetId(['icd_head_id' => 1, 'round_id' => 1, 'reviewer_id' => 2, 'status' => 'assigned']);
    DB::table('hait_review_case')->insert(['icd_head_id' => 1, 'round_id' => 1, 'reviewer_id' => 3, 'status' => 'assigned']);

    $this->putJson("/api/v1/hait/reviews/cases/{$case}/reviewer", ['reviewer_id' => 1])
        ->assertUnprocessable()->assertJsonValidationErrors(['reviewer_id' => 'ผู้ตรวจซ้ำต้องไม่ใช่ผู้ตรวจคนแรกของเวชระเบียนนี้']);
    $this->putJson("/api/v1/hait/reviews/cases/{$case}/reviewer", ['reviewer_id' => 3])
        ->assertUnprocessable()->assertJsonValidationErrors(['reviewer_id' => 'ผู้ตรวจคนนี้ถูกมอบหมายเวชระเบียนนี้แล้ว']);
    $this->putJson("/api/v1/hait/reviews/cases/{$case}/reviewer", ['reviewer_id' => 4])
        ->assertUnprocessable()->assertJsonValidationErrors(['reviewer_id' => 'ผู้ตรวจที่เลือกไม่ถูกต้อง']);

    DB::table('hait_review_case')->where('reviewer_id', 3)->delete();
    $this->putJson("/api/v1/hait/reviews/cases/{$case}/reviewer", ['reviewer_id' => 3])->assertNoContent();
    expect(DB::table('hait_review_case')->where('id', $case)->value('reviewer_id'))->toBe(3);
});

it('shows staff the waiting cases and a blind form without the first auditor\'s results', function () {
    signIn('staff');
    $case = DB::table('hait_review_case')->insertGetId(['icd_head_id' => 1, 'round_id' => 1, 'reviewer_id' => 2, 'status' => 'assigned']);

    $waiting = $this->getJson('/api/v1/hait/reviews/waiting')->assertOk()->json('data');
    expect($waiting)->toHaveCount(1)
        ->and($waiting[0])->toMatchArray(['id' => $case, 'round_name' => 'OPD รอบ 1', 'codes' => 2, 'reviewer_name' => 'ผู้ตรวจ ข'])
        ->and($waiting[0])->not->toHaveKeys(['hn', 'an', 'first_auditor_id']);

    $form = $this->getJson("/api/v1/hait/reviews/cases/{$case}")->assertOk()->json('data');
    expect($form['case'])->not->toHaveKeys(['hn', 'vn', 'an', 'first_auditor_id', 'first_auditor_name'])
        ->and($form['locked'])->toBeFalse()
        ->and(array_column($form['rows'], 'doc_code'))->toBe(['E119', '9904'])
        ->and($form['rows'][0]['audit_code'])->toBeNull()
        ->and($form['rows'][0]['assessment'])->toBeNull()
        ->and(array_column($form['rows'][1]['options'], 'code'))->toBe(['Y', 'A', 'B', 'D', 'F', 'G', 'H']);
    $this->getJson('/api/v1/hait/reviews/cases/999')->assertNotFound();
});

it('saves a review once for staff and lets an admin redo it', function () {
    $user = signIn('staff');
    $case = DB::table('hait_review_case')->insertGetId(['icd_head_id' => 1, 'round_id' => 1, 'reviewer_id' => 2, 'status' => 'assigned']);
    $details = DB::table('audit_hait_icd_detail')->where('session_id', 1)->orderBy('seq')->pluck('id')->all();
    $answers = [
        ['detail_id' => $details[0], 'assessment' => 'a', 'audit_code' => 'e11.8'],
        ['detail_id' => $details[1], 'assessment' => 'Y', 'audit_code' => ''],
    ];

    $this->putJson("/api/v1/hait/reviews/cases/{$case}", ['reviewer_id' => 3, 'answers' => $answers])
        ->assertUnprocessable()->assertJsonValidationErrors('reviewer_id');
    $this->putJson("/api/v1/hait/reviews/cases/{$case}", ['reviewer_id' => 2, 'answers' => [$answers[0]]])
        ->assertUnprocessable()->assertJsonValidationErrors(['answers' => 'กรุณาเลือกผลการประเมินให้ครบทุกรายการ (รายการ 2 9904)']);
    $this->putJson("/api/v1/hait/reviews/cases/{$case}", ['reviewer_id' => 2, 'answers' => [$answers[0], [...$answers[1], 'assessment' => 'C']]])
        ->assertUnprocessable()->assertJsonValidationErrors('answers');

    $this->putJson("/api/v1/hait/reviews/cases/{$case}", ['reviewer_id' => 2, 'answers' => $answers])
        ->assertOk()->assertJsonPath('data', ['round_id' => 1, 'scope' => 'OPD']);

    expect(DB::table('hait_icd_review')->orderBy('detail_id')->get(['assessment_code', 'audit_code'])->map(fn ($r) => (array) $r)->all())
        ->toBe([['assessment_code' => 'A', 'audit_code' => 'E118'], ['assessment_code' => 'Y', 'audit_code' => null]])
        ->and(DB::table('hait_review_case')->where('id', $case)->value('status'))->toBe('done');
    $this->assertDatabaseHas('audit_logs', ['module' => 'HAIT_REVIEW', 'session_id' => $case, 'action' => 'review', 'user_id' => $user->id]);
    $this->getJson("/api/v1/hait/reviews/cases/{$case}")->assertJsonPath('data.locked', true)->assertJsonPath('data.rows.0.audit_code', 'E118');
    $this->putJson("/api/v1/hait/reviews/cases/{$case}", ['reviewer_id' => 2, 'answers' => $answers])
        ->assertUnprocessable()->assertJsonPath('message', 'เคสนี้ตรวจซ้ำเสร็จแล้ว');

    signIn('admin', 'boss');
    $this->putJson("/api/v1/hait/reviews/cases/{$case}", ['reviewer_id' => 2, 'answers' => [[...$answers[0], 'assessment' => 'Y'], $answers[1]]])->assertOk();
    expect(DB::table('hait_icd_review')->count())->toBe(2)
        ->and(DB::table('hait_icd_review')->where('detail_id', $details[0])->value('assessment_code'))->toBe('Y');
    $this->deleteJson('/api/v1/hait/reviews/rounds/1')
        ->assertUnprocessable()->assertJsonPath('message', 'มีเคสที่ตรวจซ้ำเสร็จแล้ว ไม่สามารถล้างได้');
});
