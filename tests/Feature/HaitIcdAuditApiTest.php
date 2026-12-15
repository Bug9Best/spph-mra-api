<?php

use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::table('hait_settings')->insert(['setting_key' => 'hait_enabled', 'setting_value' => '1']);
    DB::table('hait_error_reasons')->insert([
        ['code' => 'C_NO_TYPE', 'assessment_code' => 'C', 'reason_text' => 'ไม่ระบุชนิด', 'display_order' => 1],
    ]);
    DB::table('icd10')->insert([
        ['Code' => 'J069', 'Description' => 'Acute upper respiratory infection, unspecified'],
        ['Code' => 'I10', 'Description' => 'Essential hypertension'],
        ['Code' => 'A099', 'Description' => 'Gastroenteritis'],
    ]);
    $this->dept = DB::table('master_departments')->insertGetId(['code' => '01', 'name' => 'อายุรกรรม']);
    $this->ward = DB::table('master_wards')->insertGetId(['name' => 'หอผู้ป่วยชาย', 'dept_id' => $this->dept]);
    $this->doctor = DB::table('master_doctors')->insertGetId(['name' => 'นพ.หนึ่ง', 'is_active' => true]);
    $this->nurse = DB::table('master_nurses')->insertGetId(['id' => 40, 'name' => 'พว.สอง', 'is_active' => true]);
    $this->coder = DB::table('master_coders')->insertGetId(['id' => 60, 'name' => 'เวชสถิติสาม', 'is_active' => true]);
    $this->opdRound = DB::table('hait_rounds')->insertGetId(['name' => 'OPD ไตรมาส 2', 'scope' => 'OPD', 'period_start' => '2026-01-01', 'period_end' => '2026-03-31', 'status' => 'open']);
    $this->ipdRound = DB::table('hait_rounds')->insertGetId(['name' => 'IPD ไตรมาส 2', 'scope' => 'IPD', 'period_start' => '2026-01-01', 'period_end' => '2026-03-31', 'status' => 'open']);
});

function haitIcdPayload(array $overrides = []): array
{
    return array_merge([
        'scope' => 'OPD',
        'hn' => '000123',
        'vn' => '6900000001',
        'patient_name' => 'สมศรี มีสุข',
        'visit_date' => '2026-01-19',
        'auditor_id' => test()->nurse,
        'department_id' => test()->dept,
        'doctor_id' => test()->doctor,
        'coder_id' => test()->coder,
        'round_id' => test()->opdRound,
        'rows' => [
            ['type' => '1', 'doc_code' => 'j06.9', 'audit_code' => 'J06.9', 'assessment' => 'Y'],
            ['type' => '4', 'doc_code' => 'I10', 'audit_code' => 'I10', 'assessment' => 'C', 'reason' => 'C_NO_TYPE'],
            ['type' => '4'],
        ],
    ], $overrides);
}

function haitIpdIcdPayload(array $overrides = []): array
{
    return haitIcdPayload(array_merge([
        'scope' => 'IPD',
        'vn' => null,
        'an' => '690000123',
        'ward_id' => test()->ward,
        'round_id' => test()->ipdRound,
        'rows' => [
            ['type' => '1', 'doc_code' => 'A09.9', 'assessment' => 'Y'],
            ['type' => '2', 'doc_code' => 'I10', 'assessment' => 'Y'],
            ['type' => '3', 'doc_code' => 'J069', 'assessment' => 'A'],
        ],
    ], $overrides));
}

it('offers the A2 and A4 forms their own types, rounds and wards', function () {
    signIn();

    $this->getJson('/api/v1/hait/icd/form-options')
        ->assertOk()
        ->assertJsonPath('data.icd_types.*.type', ['1', '4', '5', 'P'])
        ->assertJsonPath('data.rounds.*.name', ['OPD ไตรมาส 2'])
        ->assertJsonPath('data.wards', []);

    $this->getJson('/api/v1/hait/icd/form-options?scope=ipd')
        ->assertJsonPath('data.icd_types.*.type', ['1', '2', '3', '4', '5', 'P'])
        ->assertJsonPath('data.rounds.*.name', ['IPD ไตรมาส 2'])
        ->assertJsonPath('data.wards.0.name', 'หอผู้ป่วยชาย')
        ->assertJsonPath('data.reasons.C.0.code', 'C_NO_TYPE');
});

it('saves a standalone A2 without a visit session and logs its accuracy', function () {
    $user = signIn();

    $id = $this->postJson('/api/v1/hait/icd/audits', haitIcdPayload())
        ->assertCreated()
        ->assertJsonPath('data.scope', 'OPD')
        ->assertJsonPath('data.session_uid', null)
        ->assertJsonPath('data.total_codes', 2)
        ->assertJsonPath('data.correct_codes', 1)
        ->assertJsonPath('data.accuracy', 50)
        ->assertJsonPath('data.rows.0.doc_code', 'J069')
        ->assertJsonPath('data.rows.*.seq', [1, 2])
        ->assertJsonPath('data.names.auditor', 'พว.สอง')
        ->assertJsonPath('data.names.round', 'OPD ไตรมาส 2')
        ->assertJsonPath('data.history.0.action', 'create')
        ->json('data.id');

    $head = DB::table('audit_hait_icd_head')->where('session_id', $id)->first();
    expect($head->session_uid)->toBeNull()
        ->and($head->recorder_id)->toBe($user->id)
        ->and($head->an)->toBeNull()
        ->and(DB::table('audit_hait_session')->count())->toBe(0)
        ->and(DB::table('audit_logs')->where('session_id', $id)->value('module'))->toBe('HAIT_ICD');
});

it('saves an A4 with its AN, ward and the IPD types, keeping the AN in vn as the legacy reports read it', function () {
    signIn();

    $id = $this->postJson('/api/v1/hait/icd/audits', haitIpdIcdPayload(['vn' => 'ignored']))
        ->assertCreated()
        ->assertJsonPath('data.scope', 'IPD')
        ->assertJsonPath('data.an', '690000123')
        ->assertJsonPath('data.vn', null)
        ->assertJsonPath('data.names.ward', 'หอผู้ป่วยชาย')
        ->assertJsonPath('data.rows.*.type', ['1', '2', '3'])
        ->assertJsonPath('data.accuracy', 66.67)
        ->json('data.id');

    $head = DB::table('audit_hait_icd_head')->where('session_id', $id)->first();
    expect($head->vn)->toBe('690000123')
        ->and($head->ward_id)->toBe($this->ward)
        ->and(DB::table('audit_logs')->where('session_id', $id)->value('module'))->toBe('HAIT_IPD_ICD');
});

it('refuses an A4 without an AN or with a taken AN, and IPD types on an A2', function () {
    signIn();

    $this->postJson('/api/v1/hait/icd/audits', haitIpdIcdPayload(['an' => ' ']))
        ->assertUnprocessable()->assertJsonPath('errors.an.0', 'กรุณาระบุ AN');
    $this->postJson('/api/v1/hait/icd/audits', haitIpdIcdPayload())->assertCreated();
    $this->postJson('/api/v1/hait/icd/audits', haitIpdIcdPayload(['hn' => '000999']))
        ->assertUnprocessable()->assertJsonPath('errors.an.0', 'AN 690000123 มีการบันทึกแล้ว');
    $this->postJson('/api/v1/hait/icd/audits', haitIcdPayload(['rows' => [['type' => '1', 'assessment' => 'Y'], ['type' => '2', 'assessment' => 'Y']]]))
        ->assertUnprocessable()->assertJsonPath('errors.icd.0', 'แถวที่ 2: ชนิดรหัส ICD ไม่ถูกต้องสำหรับแบบฟอร์มนี้');
    $this->postJson('/api/v1/hait/icd/audits', haitIcdPayload(['round_id' => $this->ipdRound]))
        ->assertUnprocessable()->assertJsonPath('errors.round_id.0', 'ไม่พบรอบการตรวจที่เลือก');
    $this->postJson('/api/v1/hait/icd/audits', haitIpdIcdPayload(['an' => '690000999', 'ward_id' => 999]))
        ->assertUnprocessable()->assertJsonPath('errors.ward_id.0', 'ไม่พบหอผู้ป่วยที่เลือก');
});

it('refuses a duplicate OPD VN or HN and date among all A2 audits', function () {
    signIn();
    $this->postJson('/api/v1/hait/icd/audits', haitIcdPayload())->assertCreated();

    $this->postJson('/api/v1/hait/icd/audits', haitIcdPayload(['hn' => '000999']))
        ->assertUnprocessable()->assertJsonPath('errors.vn.0', 'เลข VN 6900000001 มีการบันทึกแล้ว');
    $this->postJson('/api/v1/hait/icd/audits', haitIcdPayload(['vn' => null]))
        ->assertUnprocessable()->assertJsonPath('errors.visit_date.0', 'HN 000123 ในวันที่ 2026-01-19 มีการบันทึกแล้ว');
});

it('updates an audit, keeping its scope and recorder, and logs the change', function () {
    $owner = signIn();
    $id = $this->postJson('/api/v1/hait/icd/audits', haitIcdPayload())->json('data.id');

    signIn('staff', 'editor');
    $this->putJson("/api/v1/hait/icd/audits/{$id}", haitIpdIcdPayload())
        ->assertUnprocessable()->assertJsonPath('errors.scope.0', 'ไม่สามารถเปลี่ยนประเภท OPD/IPD ของรายการเดิมได้');
    $this->putJson("/api/v1/hait/icd/audits/{$id}", haitIcdPayload(['rows' => [['type' => '1', 'doc_code' => 'J069', 'assessment' => 'Y']]]))
        ->assertOk()
        ->assertJsonPath('data.accuracy', 100)
        ->assertJsonPath('data.recorder_id', $owner->id)
        ->assertJsonPath('data.history.0.action', 'update')
        ->assertJsonPath('data.history.0.score_before', 50)
        ->assertJsonPath('data.history.0.score_after', 100);
    expect(DB::table('audit_hait_icd_detail')->where('session_id', $id)->count())->toBe(1);
});

it('sends an A2 of an A1+A2 visit back to that visit for edits and deletes', function () {
    signIn('admin', 'boss');
    $uid = DB::table('audit_hait_session')->insertGetId(['hn' => '000123', 'pt_name' => 'ผู้ป่วย', 'visit_date' => '2026-01-19', 'created_by' => 1], 'session_uid');
    $id = DB::table('audit_hait_icd_head')->insertGetId([
        'session_uid' => $uid, 'hn' => '000123', 'pt_name' => 'ผู้ป่วย', 'visit_date' => '2026-01-19', 'auditor_id' => $this->nurse, 'recorder_id' => 1, 'scope' => 'OPD',
    ], 'session_id');

    $this->getJson("/api/v1/hait/icd/audits/{$id}")->assertOk()->assertJsonPath('data.session_uid', $uid);
    $this->putJson("/api/v1/hait/icd/audits/{$id}", haitIcdPayload())
        ->assertUnprocessable()->assertJsonPath('message', 'รายการนี้ผูกกับการตรวจ A1+A2 กรุณาแก้ไขจากหน้ารายการ HAIT (OPD + ICD)');
    $this->deleteJson("/api/v1/hait/icd/audits/{$id}")
        ->assertUnprocessable()->assertJsonPath('message', 'รายการนี้ผูกกับการตรวจ A1+A2 ให้ลบจากหน้ารายการ HAIT (OPD + ICD)');
});

it('lists every A2 and A4, newest change first, filtered by scope, dates and text', function () {
    signIn();
    $a2 = $this->postJson('/api/v1/hait/icd/audits', haitIcdPayload())->json('data.id');
    $a4 = $this->postJson('/api/v1/hait/icd/audits', haitIpdIcdPayload(['visit_date' => '2026-02-01']))->json('data.id');
    DB::table('audit_hait_icd_head')->where('session_id', $a2)->update(['updated_at' => '2026-01-01 00:00:00']);

    $this->getJson('/api/v1/hait/icd/audits')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.*.id', [$a4, $a2])
        ->assertJsonPath('data.0.an', '690000123')
        ->assertJsonPath('data.0.principal_code', 'A099')
        ->assertJsonPath('data.1.principal_assessment', 'Y')
        ->assertJsonPath('data.1.department_name', 'อายุรกรรม');
    $this->getJson('/api/v1/hait/icd/audits?scope=ipd')->assertJsonPath('data.*.id', [$a4]);
    $this->getJson('/api/v1/hait/icd/audits?from=2026-01-01&to=2026-01-31')->assertJsonPath('data.*.id', [$a2]);
    $this->getJson('/api/v1/hait/icd/audits?search=6900001')->assertJsonPath('data.*.id', [$a4]);
});

it('lets only admins delete a standalone audit and logs it', function () {
    signIn();
    $id = $this->postJson('/api/v1/hait/icd/audits', haitIcdPayload())->json('data.id');
    $this->deleteJson("/api/v1/hait/icd/audits/{$id}")->assertForbidden();

    signIn('admin', 'boss');
    $this->deleteJson("/api/v1/hait/icd/audits/{$id}")->assertNoContent();
    $this->getJson("/api/v1/hait/icd/audits/{$id}")->assertNotFound();
    expect(DB::table('audit_hait_icd_detail')->count())->toBe(0)
        ->and(DB::table('audit_logs')->where('action', 'delete')->value('module'))->toBe('HAIT_ICD');
});
