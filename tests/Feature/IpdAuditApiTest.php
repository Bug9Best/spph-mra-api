<?php

use Illuminate\Support\Facades\DB;

beforeEach(function () {
    foreach (range(1, 12) as $id) {
        DB::table('audit_topic_master')->insert(['topic_id' => $id, 'topic_name' => "หัวข้อ $id", 'can_be_na' => in_array($id, [7, 8, 9, 10, 11])]);
    }
    $this->dept = DB::table('master_departments')->insertGetId(['code' => '01', 'name' => 'อายุรกรรม']);
    $this->ward = DB::table('master_wards')->insertGetId(['name' => 'หอ 1', 'dept_id' => $this->dept]);
    $this->doctor = DB::table('master_doctors')->insertGetId(['name' => 'นพ.หนึ่ง', 'is_active' => true]);
    // A nurse whose id no doctor has: the stored auditor id does not say which table it came from.
    DB::table('master_nurses')->insert(['id' => 1, 'name' => 'พยาบาลชั่วคราว', 'is_active' => false]);
    $this->nurse = DB::table('master_nurses')->insertGetId(['id' => 50, 'name' => 'พยาบาลสอง', 'is_active' => true]);
    DB::table('master_doctors')->insert(['name' => 'นพ.ลาออก', 'is_active' => false]);
    DB::table('master_standard_remarks')->insert([
        ['topic_id' => 1, 'remark_text' => 'ข้อสอง', 'display_order' => 2],
        ['topic_id' => 1, 'remark_text' => 'ข้อหนึ่ง', 'display_order' => 1],
    ]);
});

function ipdPayload(array $overrides = []): array
{
    return array_merge([
        'an' => '6700001',
        'hn' => '000123',
        'patient_name' => 'สมศรี มีสุข',
        'department_id' => test()->dept,
        'ward_id' => test()->ward,
        'doctor_id' => test()->doctor,
        'auditor_id' => test()->nurse,
        'admit_date' => '2026-01-01',
        'discharge_date' => '2026-01-05',
        'audit_date' => '2026-01-10',
        'findings' => ['sort_error'],
        'review_result' => 'has_issue',
        'issues' => ['ไม่มีลายเซ็น', ' ', 'เอกสารไม่ครบ'],
        'scores' => [
            ['topic_id' => 1, 'checked' => range(1, 9), 'remarks' => ['ข้อหนึ่ง', 'พิมพ์เอง']],
            ['topic_id' => 2, 'checked' => [1, 2, 3], 'na_columns' => [7]],
            ['topic_id' => 7, 'na' => true],
            ['topic_id' => 12, 'missing' => true],
        ],
    ], $overrides);
}

it('offers the form its topics, masters, active staff and remarks', function () {
    signIn();

    $this->getJson('/api/v1/mra/ipd/form-options')
        ->assertOk()
        ->assertJsonCount(12, 'data.topics')
        ->assertJsonPath('data.topics.1.max_criteria', 7)
        ->assertJsonPath('data.topics.6.can_be_na', true)
        ->assertJsonPath('data.doctors.*.name', ['นพ.หนึ่ง'])
        ->assertJsonPath('data.remarks.1', ['ข้อหนึ่ง', 'ข้อสอง']);
});

it('creates an audit, scores it like the legacy form and logs it', function () {
    $user = signIn();

    $id = $this->postJson('/api/v1/mra/ipd/audits', ipdPayload())
        ->assertCreated()
        // 9 (topic 1) + 3 of 6 (topic 2) + 0 of 9 (topic 12, missing) + 0 of 9 for each other blank topic.
        ->assertJsonPath('data.total_score', 12)
        ->assertJsonPath('data.total_full_score', 9 + 6 + 0 + 9 * 9)
        ->assertJsonPath('data.findings', ['sort_error', 'result_has_issue'])
        ->assertJsonPath('data.overall_remark', "ไม่มีลายเซ็น\nเอกสารไม่ครบ")
        ->json('data.id');

    $head = DB::table('audit_ipd_head')->where('session_id', $id)->first();
    expect((float) $head->total_percent)->toBe(12.5)
        ->and($head->recorder_id)->toBe($user->id);

    $topic2 = DB::table('audit_ipd_detail')->where(['session_id' => $id, 'topic_id' => 2])->first();
    expect($topic2->remark)->toBe('["[NA_C7]"]')
        ->and((bool) $topic2->c3)->toBeTrue()
        ->and((bool) $topic2->c4)->toBeFalse()
        ->and($topic2->max_score)->toBe(6);
    expect(DB::table('audit_ipd_detail')->where('session_id', $id)->count())->toBe(12);
    expect(DB::table('audit_logs')->where(['session_id' => $id, 'module' => 'IPD', 'action' => 'create'])->exists())->toBeTrue();
});

it('shows an audit with its names, scores and history', function () {
    signIn();
    $id = $this->postJson('/api/v1/mra/ipd/audits', ipdPayload())->json('data.id');

    $this->getJson("/api/v1/mra/ipd/audits/$id")
        ->assertOk()
        ->assertJsonPath('data.ward_name', 'หอ 1')
        ->assertJsonPath('data.auditor_name', 'พยาบาลสอง')
        ->assertJsonPath('data.scores.0.remarks', ['ข้อหนึ่ง', 'พิมพ์เอง'])
        ->assertJsonPath('data.scores.1.na_columns', [7])
        ->assertJsonPath('data.history.0.action', 'create');
});

it('updates an audit and records the score before and after', function () {
    signIn();
    $id = $this->postJson('/api/v1/mra/ipd/audits', ipdPayload())->json('data.id');

    $this->putJson("/api/v1/mra/ipd/audits/$id", ipdPayload(['review_result' => 'no_issue', 'scores' => []]))
        ->assertOk()
        ->assertJsonPath('data.total_score', 0)
        ->assertJsonPath('data.overall_remark', '')
        ->assertJsonPath('data.history.0.action', 'update')
        ->assertJsonPath('data.history.0.score_before', 12.5);
});

it('refuses a duplicate AN and a discharge before admission', function () {
    signIn();
    $this->postJson('/api/v1/mra/ipd/audits', ipdPayload())->assertCreated();

    $this->postJson('/api/v1/mra/ipd/audits', ipdPayload())
        ->assertStatus(422)
        ->assertJsonPath('errors.an.0', 'เลข AN: 6700001 นี้มีการบันทึกในระบบเรียบร้อยแล้ว');
    $this->postJson('/api/v1/mra/ipd/audits', ipdPayload(['an' => '6700002', 'discharge_date' => '2025-12-31']))
        ->assertStatus(422)
        ->assertJsonValidationErrors('discharge_date');
    $this->postJson('/api/v1/mra/ipd/audits', ipdPayload(['an' => '', 'patient_name' => '']))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['an', 'patient_name']);
});

it('lists audits newest discharge first, filtered and paged', function () {
    signIn();
    $this->postJson('/api/v1/mra/ipd/audits', ipdPayload())->assertCreated();
    $this->postJson('/api/v1/mra/ipd/audits', ipdPayload(['an' => '6700002', 'patient_name' => 'สมชาย', 'discharge_date' => '2026-02-01']))->assertCreated();

    $this->getJson('/api/v1/mra/ipd/audits')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.*.an', ['6700002', '6700001'])
        ->assertJsonPath('data.0.auditor_name', 'พยาบาลสอง');
    $this->getJson('/api/v1/mra/ipd/audits?search=สมศรี')->assertJsonPath('data.*.an', ['6700001']);
    $this->getJson('/api/v1/mra/ipd/audits?from=2026-01-15&to=2026-02-28')->assertJsonPath('data.*.an', ['6700002']);
    $this->getJson('/api/v1/mra/ipd/audits/export?auditor_id=999')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/mra/ipd/auditors')->assertJsonPath('data.*.name', ['พยาบาลสอง']);
});

it('lets admins and the recorder delete an audit, but no one else', function () {
    signIn('staff', 'recorder');
    $id = $this->postJson('/api/v1/mra/ipd/audits', ipdPayload())->json('data.id');

    signIn('staff', 'other');
    $this->deleteJson("/api/v1/mra/ipd/audits/$id")->assertForbidden();

    signIn('admin', 'boss');
    $this->deleteJson("/api/v1/mra/ipd/audits/$id")->assertNoContent();
    expect(DB::table('audit_ipd_detail')->count())->toBe(0);
    $this->getJson("/api/v1/mra/ipd/audits/$id")->assertNotFound();
});

it('warns about a recorded AN and another name for the HN, naming it only to admins', function () {
    signIn();
    $id = $this->postJson('/api/v1/mra/ipd/audits', ipdPayload())->json('data.id');
    $query = '/api/v1/mra/ipd/duplicates?an=6700001&hn=000123&name=คนอื่น';

    $this->getJson($query)
        ->assertJsonPath('data.encounters', 1)
        ->assertJsonPath('data.repeat_hn', 1)
        ->assertJsonPath('data.other_names', ['']);
    $this->getJson("$query&exclude=$id")->assertJsonPath('data.encounters', 0);

    signIn('admin', 'boss');
    $this->getJson($query)->assertJsonPath('data.other_names', ['สมศรี มีสุข']);
});

it('refuses an auditor id a doctor and a nurse share, but still reads old audits doctor-first', function () {
    signIn();
    DB::table('master_nurses')->where('id', 1)->update(['is_active' => true]);

    $this->postJson('/api/v1/mra/ipd/audits', ipdPayload(['auditor_id' => 1]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['auditor_id']);

    $id = $this->postJson('/api/v1/mra/ipd/audits', ipdPayload())->json('data.id');
    DB::table('audit_ipd_head')->where('session_id', $id)->update(['auditor_id' => 1]);
    $this->getJson("/api/v1/mra/ipd/audits/$id")->assertJsonPath('data.auditor_name', 'นพ.หนึ่ง');
});

it('requires a session', function () {
    $this->getJson('/api/v1/mra/ipd/audits')->assertUnauthorized();
});
