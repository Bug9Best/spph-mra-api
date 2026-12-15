<?php

use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::table('hait_settings')->insert([
        ['setting_key' => 'hait_enabled', 'setting_value' => '1'],
        ['setting_key' => 'a1_pass_pct', 'setting_value' => '80'],
    ]);
    foreach ([[1, 'DS1', 'Discharge Summary ส่วนของแพทย์', 1, 4, false], [2, 'HX', 'ประวัติการเจ็บป่วย', 0, 4, false], [6, 'OP', 'บันทึกการผ่าตัด', 0, 4, true]] as [$id, $code, $name, $min, $max, $na]) {
        DB::table('hait_topic_master')->insert([
            'scope' => 'IPD', 'topic_id' => $id, 'code' => $code, 'name' => $name, 'min_score' => $min, 'max_score' => $max,
            'can_na' => $na, 'rubric_json' => json_encode([(string) $max => 'ครบ'], JSON_UNESCAPED_UNICODE), 'display_order' => $id,
        ]);
    }
    DB::table('icd10')->insert([['Code' => 'A099', 'Description' => 'Gastroenteritis'], ['Code' => 'I10', 'Description' => 'Essential hypertension']]);
    $this->dept = DB::table('master_departments')->insertGetId(['code' => '01', 'name' => 'อายุรกรรม']);
    $this->ward = DB::table('master_wards')->insertGetId(['name' => 'หอผู้ป่วยชาย', 'dept_id' => $this->dept]);
    $this->doctor = DB::table('master_doctors')->insertGetId(['name' => 'นพ.หนึ่ง', 'is_active' => true]);
    $this->nurse = DB::table('master_nurses')->insertGetId(['id' => 40, 'name' => 'พว.สอง', 'is_active' => true]);
    $this->coder = DB::table('master_coders')->insertGetId(['id' => 60, 'name' => 'เวชสถิติสาม', 'is_active' => true]);
    $this->round = DB::table('hait_rounds')->insertGetId(['name' => 'IPD ไตรมาส 2', 'scope' => 'IPD', 'period_start' => '2026-01-01', 'period_end' => '2026-03-31', 'status' => 'open']);
});

function haitIpdPayload(array $overrides = []): array
{
    return array_merge([
        'an' => '690000123',
        'hn' => '000123',
        'patient_name' => 'สมชาย ใจดี',
        'admit_date' => '2026-01-10',
        'discharge_date' => '2026-01-15',
        'audit_date' => '2026-01-20',
        'auditor_id' => test()->nurse,
        'department_id' => test()->dept,
        'ward_id' => test()->ward,
        'doctor_id' => test()->doctor,
        'coder_id' => test()->coder,
        'round_id' => test()->round,
        'a3' => ['scores' => [
            ['topic_id' => 1, 'score' => 4],
            ['topic_id' => 2, 'score' => 2, 'remarks' => ['บันทึกไม่ครบถ้วน', ' ']],
            ['topic_id' => 6, 'na' => true],
        ]],
        'icd' => ['rows' => [
            ['type' => '1', 'doc_code' => 'A09.9', 'assessment' => 'Y'],
            ['type' => '2', 'doc_code' => 'I10', 'assessment' => 'A'],
        ]],
    ], $overrides);
}

it('offers the IPD form its topics, wards, rounds and the six ICD types', function () {
    signIn();

    $this->getJson('/api/v1/hait/ipd/form-options')
        ->assertOk()
        ->assertJsonPath('data.topics.*.code', ['DS1', 'HX', 'OP'])
        ->assertJsonPath('data.topics.0.min_score', 1)
        ->assertJsonPath('data.wards.0.name', 'หอผู้ป่วยชาย')
        ->assertJsonPath('data.rounds.*.name', ['IPD ไตรมาส 2'])
        ->assertJsonPath('data.icd_types.*.type', ['1', '2', '3', '4', '5', 'P'])
        ->assertJsonPath('data.pass_percent', 80);
});

it('creates a case with A3 and A4 tied by the AN, and logs both', function () {
    $user = signIn();

    $id = $this->postJson('/api/v1/hait/ipd/cases', haitIpdPayload())
        ->assertCreated()
        ->assertJsonPath('data.a3.total_score', 6)
        ->assertJsonPath('data.a3.total_full_score', 8)
        ->assertJsonPath('data.a3.total_percent', 75)
        ->assertJsonPath('data.a3.scores.1.remarks', ['บันทึกไม่ครบถ้วน'])
        ->assertJsonPath('data.icd.accuracy', 50)
        ->assertJsonPath('data.icd.rows.0.doc_code', 'A099')
        ->assertJsonPath('data.names.ward', 'หอผู้ป่วยชาย')
        ->assertJsonPath('data.names.coder', 'เวชสถิติสาม')
        ->assertJsonPath('data.history.*.part', ['a3', 'icd'])
        ->json('data.id');

    $a4 = DB::table('audit_hait_icd_head')->first();
    expect($a4->scope)->toBe('IPD')
        ->and($a4->an)->toBe('690000123')
        ->and($a4->vn)->toBe('690000123')
        ->and($a4->visit_date)->toBe('2026-01-15')
        ->and($a4->ward_id)->toBe($this->ward)
        ->and($a4->recorder_id)->toBe($user->id)
        ->and(DB::table('audit_hait_ipd_head')->where('session_id', $id)->value('audit_date'))->toBe('2026-01-20')
        ->and(DB::table('audit_logs')->orderBy('id')->pluck('module')->all())->toBe(['HAIT_IPD', 'HAIT_IPD_ICD']);
});

it('saves A3 alone, needs A3 on a new case, and refuses a taken AN or an admit after the discharge', function () {
    signIn();

    $this->postJson('/api/v1/hait/ipd/cases', haitIpdPayload(['a3' => null]))
        ->assertUnprocessable()->assertJsonPath('errors.a3.0', 'กรุณาบันทึกแบบ A3');
    $this->postJson('/api/v1/hait/ipd/cases', haitIpdPayload(['admit_date' => '2026-01-16']))
        ->assertUnprocessable()->assertJsonPath('errors.admit_date.0', 'วันที่ Admit ต้องไม่หลังวันที่จำหน่าย');
    $this->postJson('/api/v1/hait/ipd/cases', haitIpdPayload(['a3' => ['scores' => [['topic_id' => 1, 'score' => 0]]]]))
        ->assertUnprocessable();
    $this->postJson('/api/v1/hait/ipd/cases', haitIpdPayload(['icd' => null]))->assertCreated()->assertJsonPath('data.icd', null);
    expect(DB::table('audit_hait_icd_head')->count())->toBe(0);

    $this->postJson('/api/v1/hait/ipd/cases', haitIpdPayload(['hn' => '000999']))
        ->assertUnprocessable()->assertJsonPath('errors.an.0', 'AN 690000123 มีการบันทึกการตรวจแล้ว ไม่สามารถบันทึกซ้ำได้');
});

it('takes in an A4 saved alone under the AN, which then belongs to the case', function () {
    signIn();
    $a4 = $this->postJson('/api/v1/hait/icd/audits', [
        'scope' => 'IPD', 'an' => '690000123', 'hn' => '000123', 'patient_name' => 'ชื่อเดิม', 'visit_date' => '2026-01-14',
        'auditor_id' => $this->nurse, 'rows' => [['type' => '1', 'doc_code' => 'A099', 'assessment' => 'A']],
    ])->assertCreated()->json('data.id');

    $id = $this->postJson('/api/v1/hait/ipd/cases', haitIpdPayload(['icd' => null]))
        ->assertCreated()
        ->assertJsonPath('data.icd.id', $a4)
        ->assertJsonPath('data.icd.accuracy', 0)
        ->json('data.id');

    expect(DB::table('audit_hait_icd_head')->where('session_id', $a4)->value('pt_name'))->toBe('สมชาย ใจดี');
    $this->getJson("/api/v1/hait/icd/audits/{$a4}")->assertJsonPath('data.a3_id', $id);
    $this->putJson("/api/v1/hait/icd/audits/{$a4}", ['scope' => 'IPD', 'an' => '690000123', 'hn' => '1', 'patient_name' => 'x', 'visit_date' => '2026-01-14', 'auditor_id' => $this->nurse, 'rows' => []])
        ->assertUnprocessable()->assertJsonPath('message', 'รายการนี้ผูกกับการตรวจ A3 กรุณาแก้ไขจากหน้ารายการ HAIT IPD');
    $this->getJson('/api/v1/hait/icd/audits')->assertJsonPath('data.0.a3_id', $id);
});

it('updates the A4 alone, keeping A3 and moving the A4 with a new AN', function () {
    $owner = signIn();
    $id = $this->postJson('/api/v1/hait/ipd/cases', haitIpdPayload())->json('data.id');

    signIn('staff', 'editor');
    $this->putJson("/api/v1/hait/ipd/cases/{$id}", haitIpdPayload([
        'an' => '690000999',
        'a3' => null,
        'icd' => ['rows' => [['type' => '1', 'doc_code' => 'A099', 'assessment' => 'Y']]],
    ]))
        ->assertOk()
        ->assertJsonPath('data.an', '690000999')
        ->assertJsonPath('data.a3.total_percent', 75)
        ->assertJsonPath('data.icd.accuracy', 100)
        ->assertJsonPath('data.recorder_id', $owner->id);

    expect(DB::table('audit_hait_icd_head')->count())->toBe(1)
        ->and(DB::table('audit_hait_icd_head')->value('an'))->toBe('690000999')
        ->and(DB::table('audit_logs')->orderByDesc('id')->value('score_before'))->toEqual(50);
});

it('refuses a new AN that already has another A4', function () {
    signIn();
    $id = $this->postJson('/api/v1/hait/ipd/cases', haitIpdPayload())->json('data.id');
    $this->postJson('/api/v1/hait/icd/audits', [
        'scope' => 'IPD', 'an' => '690000555', 'hn' => '1', 'patient_name' => 'อื่น', 'visit_date' => '2026-01-14',
        'auditor_id' => $this->nurse, 'rows' => [['type' => '1', 'assessment' => 'Y']],
    ])->assertCreated();

    $this->putJson("/api/v1/hait/ipd/cases/{$id}", haitIpdPayload(['an' => '690000555']))
        ->assertUnprocessable()->assertJsonPath('errors.an.0', 'AN 690000555 มีผลตรวจรหัส ICD (A4) บันทึกไว้แล้ว กรุณาเปิดรายการเดิมแก้ไข หรือใช้ AN อื่น');
});

it('lists cases with the A4 accuracy, filtered by dates, ward, doctor, round and text', function () {
    signIn();
    $a = $this->postJson('/api/v1/hait/ipd/cases', haitIpdPayload())->json('data.id');
    $b = $this->postJson('/api/v1/hait/ipd/cases', haitIpdPayload(['an' => '690000200', 'discharge_date' => '2026-02-15', 'ward_id' => null, 'icd' => null]))->json('data.id');
    DB::table('audit_hait_ipd_head')->where('session_id', $a)->update(['updated_at' => '2026-01-01 00:00:00']);

    $this->getJson('/api/v1/hait/ipd/cases')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.*.id', [$b, $a])
        ->assertJsonPath('data.0.icd', null)
        ->assertJsonPath('data.1.icd.accuracy', 50)
        ->assertJsonPath('data.1.ward_name', 'หอผู้ป่วยชาย')
        ->assertJsonPath('data.1.total_percent', 75);
    $this->getJson('/api/v1/hait/ipd/cases?from=2026-02-01')->assertJsonPath('data.*.id', [$b]);
    $this->getJson("/api/v1/hait/ipd/cases?ward_id={$this->ward}")->assertJsonPath('data.*.id', [$a]);
    $this->getJson("/api/v1/hait/ipd/cases?round_id={$this->round}&doctor_id={$this->doctor}&search=0200")->assertJsonPath('data.*.id', [$b]);
    $this->getJson('/api/v1/hait/ipd/cases/export')->assertJsonCount(2, 'data');
});

it('lets only admins delete a case, its A4 included, and logs both', function () {
    signIn();
    $id = $this->postJson('/api/v1/hait/ipd/cases', haitIpdPayload())->json('data.id');
    $this->deleteJson("/api/v1/hait/ipd/cases/{$id}")->assertForbidden();

    signIn('admin', 'boss');
    $this->deleteJson("/api/v1/hait/ipd/cases/{$id}")->assertNoContent();
    expect(DB::table('audit_hait_ipd_head')->count())->toBe(0)
        ->and(DB::table('audit_hait_icd_head')->count())->toBe(0)
        ->and(DB::table('audit_hait_ipd_detail')->count() + DB::table('audit_hait_icd_detail')->count())->toBe(0)
        ->and(DB::table('audit_logs')->where('action', 'delete')->pluck('module')->all())->toBe(['HAIT_IPD', 'HAIT_IPD_ICD']);
});
