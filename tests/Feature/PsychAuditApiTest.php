<?php

use Illuminate\Support\Facades\DB;

beforeEach(function () {
    foreach (range(1, 12) as $id) {
        DB::table('audit_topic_master')->insert(['topic_id' => $id, 'topic_name' => "หัวข้อ $id", 'can_be_na' => in_array($id, [7, 8, 9, 10, 11])]);
    }
    $this->dept = DB::table('master_departments')->insertGetId(['code' => '01', 'name' => 'จิตเวช']);
    $this->ward = DB::table('master_wards')->insertGetId(['name' => 'หอจิตเวช', 'dept_id' => $this->dept]);
    $this->doctor = DB::table('master_doctors')->insertGetId(['name' => 'นพ.หนึ่ง', 'is_active' => true]);
    $this->nurse = DB::table('master_nurses')->insertGetId(['id' => 50, 'name' => 'พยาบาลสอง', 'is_active' => true]);
    $this->psy = DB::table('master_professions')->insertGetId(['code' => 'PSY', 'name_th' => 'นักจิตวิทยา', 'is_active' => true]);
    $this->sw = DB::table('master_professions')->insertGetId(['code' => 'SW', 'name_th' => 'นักสังคมสงเคราะห์', 'is_active' => true]);
    $this->psyAuditor = DB::table('master_auditors')->insertGetId(['id' => 70, 'name' => 'นักจิตฯ ก', 'profession_id' => $this->psy, 'is_active' => true]);
    $this->swAuditor = DB::table('master_auditors')->insertGetId(['id' => 71, 'name' => 'นักสังคมฯ ข', 'profession_id' => $this->sw, 'is_active' => true]);
    DB::table('master_auditors')->insert(['id' => 72, 'name' => 'ลาออกแล้ว', 'profession_id' => $this->sw, 'is_active' => false]);
});

function psychPayload(array $overrides = []): array
{
    return array_merge([
        'an' => '6900001',
        'hn' => '000123',
        'patient_name' => 'สมศรี มีสุข',
        'department_id' => test()->dept,
        'ward_id' => test()->ward,
        'doctor_id' => test()->doctor,
        'doc_auditor_id' => test()->nurse,
        'profession_id' => test()->psy,
        'co_auditor_id' => test()->psyAuditor,
        'admit_date' => '2026-01-01',
        'discharge_date' => '2026-01-05',
        'audit_date' => '2026-01-10',
        'alive' => true,
        'findings' => ['no_identifier'],
        'review_result' => 'no_issue',
        'issues' => ['ไม่ถูกส่ง'],
        'scores' => [
            ['topic_id' => 1, 'checked' => range(1, 9), 'remarks' => ['ข้อหนึ่ง']],
            ['topic_id' => 2, 'checked' => [1, 2, 3]],
            ['topic_id' => 7, 'na' => true],
            ['topic_id' => 11, 'checked' => [1, 2, 3, 4, 5, 6, 7, 8, 9]],
            ['topic_id' => 12, 'missing' => true],
        ],
        'rehab' => [
            ['profession_id' => test()->psy, 'auditor_id' => test()->psyAuditor, 'round_no' => 1, 'checked' => range(1, 8), 'na_columns' => [9], 'remark' => 'ครบ'],
            ['profession_id' => test()->sw, 'auditor_id' => test()->swAuditor, 'round_no' => 1, 'checked' => [1, 2, 3, 4, 5]],
            ['profession_id' => test()->sw, 'auditor_id' => test()->swAuditor, 'round_no' => 2, 'na' => true],
        ],
    ], $overrides);
}

it('offers the form its topics, masters, professions and active auditors', function () {
    signIn();

    $this->getJson('/api/v1/psych/ipd/form-options')
        ->assertOk()
        ->assertJsonCount(12, 'data.topics')
        ->assertJsonPath('data.professions.*.name', ['นักจิตวิทยา', 'นักสังคมสงเคราะห์'])
        ->assertJsonPath('data.auditors.*.name', ['นักจิตฯ ก', 'นักสังคมฯ ข'])
        ->assertJsonPath('data.auditors.0.profession_id', $this->psy)
        ->assertJsonPath('data.nurses.*.name', ['พยาบาลสอง']);
});

it('creates an audit with the living-patient rule and the rehab average, and logs it', function () {
    $user = signIn();

    $id = $this->postJson('/api/v1/psych/ipd/audits', psychPayload())
        ->assertCreated()
        // Topic 1: 8 of 8 (criterion 7 is out for a living patient); topic 2: 3 of 7; topic 11: round((8 + 5) / 2) = 7 of 9;
        // topic 7 NA; topic 12 missing 0 of 9; seven blank topics 0 of 9.
        ->assertJsonPath('data.total_score', 8 + 3 + 7)
        ->assertJsonPath('data.total_full_score', 8 + 7 + 9 + 9 + 7 * 9)
        ->assertJsonPath('data.alive', true)
        ->assertJsonPath('data.rehab_average', 7)
        ->assertJsonPath('data.scores.0.na_columns', [7])
        ->assertJsonPath('data.scores.10.raw_score', 7)
        ->assertJsonPath('data.rehab.0.profession_name', 'นักจิตวิทยา')
        ->assertJsonPath('data.rehab.0.max_score', 8)
        ->assertJsonPath('data.rehab.0.remark', 'ครบ')
        ->assertJsonPath('data.doc_auditor_name', 'พยาบาลสอง')
        ->assertJsonPath('data.co_auditor_name', 'นักจิตฯ ก')
        ->assertJsonPath('data.findings', ['no_identifier', 'result_no_issue'])
        ->assertJsonPath('data.overall_remark', '')
        ->json('data.id');

    $head = DB::table('audit_psych_head')->where('session_id', $id)->first();
    expect((float) $head->total_percent)->toBe(round(18 / 96 * 100, 2))
        ->and($head->recorder_id)->toBe($user->id)
        ->and($head->auditor_id)->toBe($this->psyAuditor);

    $topic1 = DB::table('audit_psych_detail')->where(['session_id' => $id, 'topic_id' => 1])->first();
    expect($topic1->remark)->toBe('["ข้อหนึ่ง","[ALIVE]"]')
        ->and((bool) $topic1->c7)->toBeFalse()
        ->and($topic1->raw_score)->toBe(8)
        ->and($topic1->max_score)->toBe(8);
    $topic11 = DB::table('audit_psych_detail')->where(['session_id' => $id, 'topic_id' => 11])->first();
    expect($topic11->raw_score)->toBe(7)
        ->and((bool) $topic11->c1)->toBeFalse();
    $rehab = DB::table('audit_psych_rehab')->where('session_id', $id)->orderBy('rehab_id')->get();
    expect($rehab)->toHaveCount(3)
        ->and($rehab[0]->remark)->toBe('ครบ [NA_C9]')
        ->and($rehab[0]->raw_score)->toBe(8)
        ->and($rehab[2]->max_score)->toBe(0);
    expect(DB::table('audit_logs')->where(['session_id' => $id, 'module' => 'PSYCH', 'action' => 'create'])->exists())->toBeTrue();
});

it('reads a legacy audit back, splitting the tags out of the remarks', function () {
    signIn();
    $id = $this->postJson('/api/v1/psych/ipd/audits', psychPayload())->json('data.id');
    DB::table('audit_psych_rehab')->where('session_id', $id)->where('round_no', 2)->update(['remark' => 'ขาด  [NA_C2] [NA_C3]']);

    $this->getJson("/api/v1/psych/ipd/audits/$id")
        ->assertOk()
        ->assertJsonPath('data.scores.0.remarks', ['ข้อหนึ่ง'])
        ->assertJsonPath('data.scores.0.max_score', 8)
        ->assertJsonPath('data.rehab.2.remark', 'ขาด')
        ->assertJsonPath('data.rehab.2.na_columns', [2, 3])
        ->assertJsonPath('data.history.0.action', 'create');
});

it('scores topic 11 zero when it is missing, and without the alive rule topic 1 has 9 criteria', function () {
    signIn();
    $scores = [
        ['topic_id' => 1, 'checked' => range(1, 9)],
        ['topic_id' => 11, 'missing' => true],
    ];

    $this->postJson('/api/v1/psych/ipd/audits', psychPayload(['alive' => false, 'scores' => $scores]))
        ->assertCreated()
        ->assertJsonPath('data.total_score', 9)
        ->assertJsonPath('data.scores.10.raw_score', 0)
        ->assertJsonPath('data.scores.10.max_score', 9);
});

it('updates an audit, replaces its rehab rows and records the score before and after', function () {
    signIn();
    $id = $this->postJson('/api/v1/psych/ipd/audits', psychPayload())->json('data.id');
    $admin = signIn('admin', 'boss');

    $this->putJson("/api/v1/psych/ipd/audits/$id", psychPayload(['rehab' => [], 'review_result' => 'has_issue']))
        ->assertOk()
        ->assertJsonPath('data.rehab', [])
        ->assertJsonPath('data.rehab_average', 0)
        ->assertJsonPath('data.overall_remark', 'ไม่ถูกส่ง')
        ->assertJsonPath('data.history.0.action', 'update');

    $head = DB::table('audit_psych_head')->where('session_id', $id)->first();
    expect($head->updated_by)->toBe($admin->id);
    expect(DB::table('audit_psych_rehab')->where('session_id', $id)->count())->toBe(0);
});

it('refuses a duplicate AN, a repeated rehab row, an unknown profession and a discharge before admission', function () {
    signIn();
    $this->postJson('/api/v1/psych/ipd/audits', psychPayload())->assertCreated();

    $this->postJson('/api/v1/psych/ipd/audits', psychPayload())
        ->assertStatus(422)
        ->assertJsonPath('errors.an.0', 'เลข AN 6900001 มีการบันทึกการตรวจสอบไปแล้ว (ห้ามซ้ำ)');
    $row = ['profession_id' => $this->sw, 'auditor_id' => $this->swAuditor, 'round_no' => 1];
    $this->postJson('/api/v1/psych/ipd/audits', psychPayload(['an' => '6900002', 'rehab' => [$row, $row]]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('rehab');
    $this->postJson('/api/v1/psych/ipd/audits', psychPayload(['an' => '6900002', 'profession_id' => 999]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('profession_id');
    $this->postJson('/api/v1/psych/ipd/audits', psychPayload(['an' => '6900002', 'discharge_date' => '2025-12-31']))
        ->assertStatus(422)
        ->assertJsonValidationErrors('discharge_date');
    $this->postJson('/api/v1/psych/ipd/audits', psychPayload(['an' => '6900002', 'rehab' => [['profession_id' => $this->sw, 'round_no' => 1]]]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('rehab.0.auditor_id');
});

it('refuses an auditor id that a doctor and a nurse share', function () {
    signIn();
    DB::table('master_doctors')->insert(['id' => 50, 'name' => 'นพ.รหัสซ้ำ', 'is_active' => true]);

    $this->postJson('/api/v1/psych/ipd/audits', psychPayload())
        ->assertStatus(422)
        ->assertJsonValidationErrors('doc_auditor_id');
});

it('lists audits newest first with their rehab professions, filtered and paged', function () {
    signIn();
    $this->postJson('/api/v1/psych/ipd/audits', psychPayload())->assertCreated();
    $this->postJson('/api/v1/psych/ipd/audits', psychPayload(['an' => '6900002', 'patient_name' => 'สมชาย', 'discharge_date' => '2026-02-05', 'rehab' => []]))->assertCreated();

    $this->getJson('/api/v1/psych/ipd/audits?per_page=25')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.an', '6900002')
        ->assertJsonPath('data.1.rehab_professions', ['นักจิตวิทยา', 'นักสังคมสงเคราะห์'])
        ->assertJsonPath('data.1.auditor_name', 'พยาบาลสอง')
        ->assertJsonPath('data.1.profession_name', 'นักจิตวิทยา');
    $this->getJson('/api/v1/psych/ipd/audits?search='.urlencode('สมชาย'))->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/psych/ipd/audits?from=2026-01-01&to=2026-01-31')->assertJsonPath('data.*.an', ['6900001']);
    $this->getJson('/api/v1/psych/ipd/audits/export?to=2026-01-31')->assertJsonCount(1, 'data');
});

it('lets admins and the recorder delete an audit, rehab rows included, but no one else', function () {
    signIn('staff', 'owner');
    $id = $this->postJson('/api/v1/psych/ipd/audits', psychPayload())->json('data.id');

    signIn('staff', 'other');
    $this->deleteJson("/api/v1/psych/ipd/audits/$id")->assertForbidden();
    signIn('admin', 'boss');
    $this->deleteJson("/api/v1/psych/ipd/audits/$id")->assertNoContent();

    expect(DB::table('audit_psych_rehab')->where('session_id', $id)->count())->toBe(0)
        ->and(DB::table('audit_psych_detail')->where('session_id', $id)->count())->toBe(0);
    $this->getJson("/api/v1/psych/ipd/audits/$id")->assertNotFound();
});

it('requires a session', function () {
    $this->getJson('/api/v1/psych/ipd/audits')->assertUnauthorized();
});
