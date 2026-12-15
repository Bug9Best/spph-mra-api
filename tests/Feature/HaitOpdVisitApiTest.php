<?php

use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::table('hait_settings')->insert([
        ['setting_key' => 'hait_enabled', 'setting_value' => '1'],
        ['setting_key' => 'a1_pass_pct', 'setting_value' => '80'],
    ]);
    foreach ([[1, 'DATETIME', 'วันเวลาที่มารับบริการ', 1, false], [2, 'CC', 'อาการสำคัญ', 2, false], [5, 'DX', 'คำวินิจฉัยโรค', 4, true]] as [$id, $code, $name, $max, $na]) {
        DB::table('hait_topic_master')->insert([
            'scope' => 'OPD', 'topic_id' => $id, 'code' => $code, 'name' => $name, 'min_score' => 0, 'max_score' => $max,
            'can_na' => $na, 'rubric_json' => json_encode(['0' => 'ไม่บันทึก', (string) $max => 'ครบ'], JSON_UNESCAPED_UNICODE), 'display_order' => $id,
        ]);
    }
    DB::table('hait_error_reasons')->insert([
        ['code' => 'A_WRONG_CODE', 'assessment_code' => 'A', 'reason_text' => 'เลือกรหัสผิดโรค', 'display_order' => 1],
        ['code' => 'C_NO_TYPE', 'assessment_code' => 'C', 'reason_text' => 'ไม่ระบุชนิด', 'display_order' => 1],
    ]);
    DB::table('master_hait_remarks')->insert([
        ['topic_id' => 2, 'remark_text' => 'ไม่บอก duration', 'display_order' => 1],
        ['topic_id' => 2, 'remark_text' => 'ไม่บอก duration', 'display_order' => 2],
    ]);
    DB::table('icd10')->insert([
        ['Code' => 'J069', 'Description' => 'Acute upper respiratory infection, unspecified'],
        ['Code' => 'E119', 'Description' => 'Type 2 diabetes without complications'],
        ['Code' => 'E110', 'Description' => 'Type 2 diabetes with coma'],
        ['Code' => 'I10', 'Description' => 'Essential hypertension'],
        ['Code' => 'W1999', 'Description' => 'Unspecified fall'],
    ]);
    $this->dept = DB::table('master_departments')->insertGetId(['code' => '01', 'name' => 'อายุรกรรม']);
    $this->doctor = DB::table('master_doctors')->insertGetId(['name' => 'นพ.หนึ่ง', 'is_active' => true]);
    $this->nurse = DB::table('master_nurses')->insertGetId(['id' => 40, 'name' => 'พว.สอง', 'is_active' => true]);
    $this->coder = DB::table('master_coders')->insertGetId(['id' => 60, 'name' => 'เวชสถิติสาม', 'is_active' => true]);
    $this->openRound = DB::table('hait_rounds')->insertGetId(['name' => 'OPD ไตรมาส 2', 'scope' => 'OPD', 'period_start' => '2026-01-01', 'period_end' => '2026-03-31', 'status' => 'open']);
    $this->closedRound = DB::table('hait_rounds')->insertGetId(['name' => 'OPD ไตรมาส 1', 'scope' => 'OPD', 'period_start' => '2025-10-01', 'period_end' => '2025-12-31', 'status' => 'closed']);
});

function haitVisitPayload(array $overrides = []): array
{
    return array_merge([
        'hn' => '000123',
        'vn' => '6900000001',
        'patient_name' => 'สมศรี มีสุข',
        'visit_date' => '2026-01-19',
        'visit_time' => '08:30',
        'auditor_id' => test()->nurse,
        'department_id' => test()->dept,
        'doctor_id' => test()->doctor,
        'coder_id' => test()->coder,
        'round_id' => test()->openRound,
        'audit_date' => '2026-01-20',
        'a1' => ['scores' => [
            ['topic_id' => 1, 'score' => 1],
            ['topic_id' => 2, 'score' => 1, 'remarks' => ['ไม่บอก duration', ' ', 'ไม่บอก duration']],
            ['topic_id' => 5, 'na' => true],
        ]],
        'icd' => ['rows' => [
            ['type' => '1', 'doc_code' => 'j06.9', 'audit_code' => 'J02.9', 'diagnosis' => 'URI', 'assessment' => 'C', 'reason' => 'C_NO_TYPE'],
            ['type' => '4', 'doc_code' => 'I10', 'audit_code' => 'I10', 'assessment' => 'Y'],
            ['type' => '4'],
            ['type' => 'P', 'doc_code' => '9904', 'assessment' => 'H', 'remark' => 'ไม่ได้ทำ'],
        ]],
    ], $overrides);
}

it('keeps HAIT to admins while the module is switched off', function () {
    DB::table('hait_settings')->where('setting_key', 'hait_enabled')->update(['setting_value' => '0']);
    signIn();

    $this->getJson('/api/v1/hait/status')->assertOk()->assertJsonPath('data', ['enabled' => false, 'can_use' => false]);
    $this->getJson('/api/v1/hait/opd/visits')->assertForbidden()->assertJsonPath('message', 'โมดูล HAIT ยังไม่เปิดให้ใช้งาน');

    signIn('admin', 'boss');
    $this->getJson('/api/v1/hait/status')->assertJsonPath('data.can_use', true);
    $this->getJson('/api/v1/hait/opd/visits')->assertOk();
});

it('offers the form its topics with rubrics, open rounds, remarks, ICD letters and reasons', function () {
    signIn();

    $this->getJson('/api/v1/hait/opd/form-options')
        ->assertOk()
        ->assertJsonPath('data.topics.1.code', 'CC')
        ->assertJsonPath('data.topics.1.rubric', [['score' => 0, 'text' => 'ไม่บันทึก'], ['score' => 2, 'text' => 'ครบ']])
        ->assertJsonPath('data.rounds.*.name', ['OPD ไตรมาส 2'])
        ->assertJsonPath('data.remarks.2', ['ไม่บอก duration'])
        ->assertJsonPath('data.icd_types.*.type', ['1', '4', '5', 'P'])
        ->assertJsonPath('data.icd_types.0.assessments.E', 'E: ใช้รหัสสาเหตุภายนอก (V W X Y) เป็นโรคหลัก')
        ->assertJsonPath('data.reasons.C.0.code', 'C_NO_TYPE')
        ->assertJsonPath('data.pass_percent', 80);

    $this->getJson("/api/v1/hait/opd/form-options?round_id={$this->closedRound}")->assertJsonPath('data.rounds.*.name', ['OPD ไตรมาส 2', 'OPD ไตรมาส 1']);
});

it('creates a visit with both forms, scoring A1 without its NA topic and the ICD accuracy', function () {
    $user = signIn();

    $id = $this->postJson('/api/v1/hait/opd/visits', haitVisitPayload())
        ->assertCreated()
        ->assertJsonPath('data.a1.total_score', 2)
        ->assertJsonPath('data.a1.total_full_score', 3)
        ->assertJsonPath('data.a1.total_percent', 66.67)
        ->assertJsonPath('data.a1.scores.1.remarks', ['ไม่บอก duration'])
        ->assertJsonPath('data.a1.scores.2', ['topic_id' => 5, 'score' => null, 'na' => true, 'remarks' => []])
        ->assertJsonPath('data.icd.total_codes', 3)
        ->assertJsonPath('data.icd.correct_codes', 1)
        ->assertJsonPath('data.icd.accuracy', 33.33)
        ->assertJsonPath('data.icd.rows.0.doc_code', 'J069')
        ->assertJsonPath('data.icd.rows.0.hint', 'C')
        ->assertJsonPath('data.icd.rows.*.seq', [1, 2, 3])
        ->assertJsonPath('data.names.auditor', 'พว.สอง')
        ->assertJsonPath('data.names.coder', 'เวชสถิติสาม')
        ->assertJsonPath('data.history.*.part', ['a1', 'icd'])
        ->json('data.id');

    $a1 = DB::table('audit_hait_opd_head')->where('session_uid', $id)->first();
    expect($a1->recorder_id)->toBe($user->id)
        ->and($a1->audit_date)->toBe('2026-01-20')
        ->and(DB::table('audit_hait_icd_detail')->where('icd_type', 'P')->value('code_type'))->toBe('PROC')
        ->and(DB::table('audit_hait_icd_head')->value('scope'))->toBe('OPD')
        ->and(DB::table('audit_logs')->orderBy('id')->pluck('module')->all())->toBe(['HAIT_OPD', 'HAIT_ICD']);
});

it('refuses an unscored topic, NA where it is not allowed, and an ICD form without a principal diagnosis', function () {
    signIn();
    $payload = haitVisitPayload();

    $payload['a1']['scores'] = [['topic_id' => 1, 'na' => true], ['topic_id' => 5, 'score' => 2]];
    $this->postJson('/api/v1/hait/opd/visits', $payload)
        ->assertUnprocessable()
        ->assertJsonPath('message', 'หัวข้อ วันเวลาที่มารับบริการ ไม่อนุญาตให้ NA / ยังไม่ได้ให้คะแนนหัวข้อ อาการสำคัญ');

    $this->postJson('/api/v1/hait/opd/visits', haitVisitPayload(['icd' => ['rows' => [['type' => '4', 'doc_code' => 'I10', 'assessment' => 'Y']]]]))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'กรุณาเลือกผลการประเมินรหัสโรคหลัก');

    $this->postJson('/api/v1/hait/opd/visits', haitVisitPayload(['icd' => ['rows' => [['type' => '1', 'doc_code' => 'I10', 'assessment' => 'H']]]]))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'แถวที่ 1 (ชนิด 1): ผลการประเมิน H ใช้กับรหัสชนิดนี้ไม่ได้');

    $this->postJson('/api/v1/hait/opd/visits', haitVisitPayload(['icd' => ['rows' => [['type' => '1', 'doc_code' => 'I10', 'assessment' => 'A', 'reason' => 'C_NO_TYPE']]]]))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'แถวที่ 1: เหตุผลที่เลือกไม่ตรงกับผลการประเมิน A');

    $this->postJson('/api/v1/hait/opd/visits', haitVisitPayload(['icd' => ['rows' => [['type' => '2', 'doc_code' => 'I10', 'assessment' => 'Y']]]]))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'แถวที่ 1: ชนิดรหัส ICD ไม่ถูกต้องสำหรับแบบฟอร์มนี้');

    $this->postJson('/api/v1/hait/opd/visits', haitVisitPayload(['a1' => null, 'icd' => null]))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'กรุณาบันทึกแบบ A1 หรือแบบ A2 อย่างน้อยหนึ่งแบบ');

    expect(DB::table('audit_hait_session')->count())->toBe(0);
});

it('refuses a duplicate VN or HN and date, a closed round, and an auditor id in two staff lists', function () {
    signIn();
    $this->postJson('/api/v1/hait/opd/visits', haitVisitPayload())->assertCreated();

    $this->postJson('/api/v1/hait/opd/visits', haitVisitPayload(['visit_date' => '2026-01-21']))
        ->assertUnprocessable()->assertJsonPath('message', 'เลข VN 6900000001 มีการบันทึกแล้ว');
    $this->postJson('/api/v1/hait/opd/visits', haitVisitPayload(['vn' => null]))
        ->assertUnprocessable()->assertJsonPath('message', 'HN 000123 ในวันที่ 2026-01-19 มีการบันทึกแล้ว');
    $this->postJson('/api/v1/hait/opd/visits', haitVisitPayload(['vn' => '2', 'hn' => '2', 'round_id' => $this->closedRound]))
        ->assertUnprocessable()->assertJsonPath('message', 'รอบการตรวจที่เลือกไม่ได้เปิดอยู่');

    DB::table('master_doctors')->insert(['id' => 40, 'name' => 'นพ.ซ้ำ', 'is_active' => true]);
    $this->postJson('/api/v1/hait/opd/visits', haitVisitPayload(['vn' => '3', 'hn' => '3']))
        ->assertUnprocessable()->assertJsonPath('errors.auditor_id.0', 'รหัสผู้ตรวจนี้ซ้ำกันระหว่างรายชื่อแพทย์และพยาบาล จึงระบุตัวผู้ตรวจไม่ได้ กรุณาติดต่อผู้ดูแลระบบ');
});

it('saves the ICD form alone later, leaving A1 as it was but its header in step', function () {
    signIn();
    $id = $this->postJson('/api/v1/hait/opd/visits', haitVisitPayload(['icd' => null]))->assertCreated()->assertJsonPath('data.icd', null)->json('data.id');
    DB::table('hait_rounds')->where('id', $this->openRound)->update(['status' => 'closed']);
    $editor = signIn('staff', 'editor');

    $this->putJson("/api/v1/hait/opd/visits/$id", haitVisitPayload(['a1' => null, 'patient_name' => 'สมศรี ใหม่', 'icd' => ['rows' => [['type' => '1', 'doc_code' => 'E11', 'assessment' => 'D']]]]))
        ->assertOk()
        ->assertJsonPath('data.a1.total_percent', 66.67)
        ->assertJsonPath('data.icd.accuracy', 0)
        ->assertJsonPath('data.icd.rows.0.hint', 'D')
        ->assertJsonPath('data.round_id', $this->openRound);

    expect(DB::table('audit_hait_opd_head')->where('session_uid', $id)->value('pt_name'))->toBe('สมศรี ใหม่')
        ->and(DB::table('audit_hait_session')->where('session_uid', $id)->value('updated_by'))->toBe($editor->id)
        ->and(DB::table('audit_logs')->orderBy('id')->get(['module', 'action'])->map(fn ($l) => "$l->module:$l->action")->all())
        ->toBe(['HAIT_OPD:create', 'HAIT_ICD:create']);
});

it('lists visits newest change first with both forms, filtered by dates, text and form', function () {
    signIn();
    $this->postJson('/api/v1/hait/opd/visits', haitVisitPayload())->assertCreated();
    $this->postJson('/api/v1/hait/opd/visits', haitVisitPayload(['vn' => '2', 'hn' => '999', 'visit_date' => '2025-09-30', 'icd' => null]))->assertCreated();

    $this->getJson('/api/v1/hait/opd/visits')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.1.a1.total_percent', 66.67)
        ->assertJsonPath('data.1.icd.principal_code', 'J029')
        ->assertJsonPath('data.1.icd.principal_assessment', 'C')
        ->assertJsonPath('data.1.round_name', 'OPD ไตรมาส 2')
        ->assertJsonPath('data.0.icd', null);
    $this->getJson('/api/v1/hait/opd/visits?from=2025-10-01&to=2026-09-30')->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/hait/opd/visits?search=999')->assertJsonPath('data.*.hn', ['999']);
    $this->getJson('/api/v1/hait/opd/visits?has=icd')->assertJsonPath('data.*.hn', ['000123']);
    $this->getJson('/api/v1/hait/opd/visits/export?has=a1')->assertJsonCount(2, 'data');
});

it('lets only admins delete a visit, both forms included, and logs it', function () {
    signIn();
    $id = $this->postJson('/api/v1/hait/opd/visits', haitVisitPayload())->json('data.id');

    $this->deleteJson("/api/v1/hait/opd/visits/$id")->assertForbidden();
    signIn('admin', 'boss');
    $this->deleteJson("/api/v1/hait/opd/visits/$id")->assertNoContent();

    expect(DB::table('audit_hait_session')->count())->toBe(0)
        ->and(DB::table('audit_hait_opd_detail')->count())->toBe(0)
        ->and(DB::table('audit_hait_icd_detail')->count())->toBe(0)
        ->and(DB::table('audit_logs')->where('action', 'delete')->pluck('module')->all())->toBe(['HAIT_OPD', 'HAIT_ICD']);
});

it('suggests an assessment from the code tables and searches them', function (string $code, string $type, string $status, ?string $hint) {
    signIn();

    $this->getJson("/api/v1/hait/icd/hint?code=$code&type=$type")
        ->assertOk()
        ->assertJsonPath('data.status', $status)
        ->assertJsonPath('data.hint', $hint);
})->with([
    'rule C1 code' => ['J06.9', '1', 'ok', 'C'],
    'external cause as principal' => ['W1999', '1', 'ok', 'E'],
    'has sub-codes' => ['E11', '4', 'incomplete', 'D'],
    'too long' => ['E1199', '4', 'too_long', 'F'],
    'unknown' => ['Z999', '4', 'notfound', null],
    'bad format' => ['123', '1', 'invalid_format', null],
    'procedure not in icd9' => ['9904', 'P', 'skip', null],
]);

it('finds codes by their start or title', function () {
    signIn();

    $this->getJson('/api/v1/hait/icd/search?q=e11')
        ->assertOk()
        ->assertJsonPath('data.*.code', ['E11.0', 'E11.9']);
    $this->getJson('/api/v1/hait/icd/search?q=hypertension')->assertJsonPath('data.0.raw', 'I10');
    $this->getJson('/api/v1/hait/icd/search?q=e')->assertJsonPath('data', []);
});
