<?php

use Illuminate\Support\Facades\DB;

beforeEach(function () {
    foreach (range(1, 10) as $id) {
        DB::table('audit_opd_topic_master')->insert(['topic_id' => $id, 'topic_name' => "หัวข้อ $id", 'max_criteria' => 7, 'can_be_na' => $id >= 5]);
    }
    $this->dept = DB::table('master_departments')->insertGetId(['code' => '01', 'name' => 'อายุรกรรม']);
    $this->doctor = DB::table('master_doctors')->insertGetId(['name' => 'นพ.หนึ่ง', 'is_active' => true]);
    $this->coder = DB::table('master_coders')->insertGetId(['id' => 70, 'name' => 'เวชสถิติหนึ่ง', 'is_active' => true]);
    DB::table('master_standard_remarks_opd')->insert(['topic_id' => 2, 'remark_text' => 'ไม่มีประวัติ', 'display_order' => 1]);
});

function opdPayload(array $overrides = []): array
{
    return array_merge([
        'vn' => '690101001',
        'hn' => '000123',
        'patient_name' => 'สมศรี มีสุข',
        'visit_date' => '2026-01-05',
        'visit_time' => '9:30',
        'department_id' => test()->dept,
        'doctor_id' => test()->doctor,
        'auditor_id' => test()->coder,
        'audit_date' => '2026-01-10',
        'findings' => ['handwriting', 'no_icd10'],
        'overall_remark' => ' ลายมืออ่านไม่ออก ',
        'scores' => [
            ['topic_id' => 1, 'checked' => range(1, 9), 'remarks' => ['พิมพ์เอง']],
            ['topic_id' => 2, 'checked' => [1, 2, 3], 'na_columns' => [7]],
            ['topic_id' => 3, 'na' => true],
            ['topic_id' => 5, 'na' => true],
            ['topic_id' => 10, 'missing' => true],
        ],
    ], $overrides);
}

it('offers the form its topics, masters, staff including coders, and OPD remarks', function () {
    signIn();

    $this->getJson('/api/v1/mra/opd/form-options')
        ->assertOk()
        ->assertJsonCount(10, 'data.topics')
        ->assertJsonPath('data.topics.0.max_criteria', 7)
        ->assertJsonPath('data.topics.3.can_be_na', false)
        ->assertJsonPath('data.topics.4.can_be_na', true)
        ->assertJsonPath('data.coders.*.name', ['เวชสถิติหนึ่ง'])
        ->assertJsonPath('data.remarks.2', ['ไม่มีประวัติ'])
        ->assertJsonMissingPath('data.wards');
});

it('creates an audit, scores it with the master criteria counts and logs it', function () {
    $user = signIn();

    $id = $this->postJson('/api/v1/mra/opd/audits', opdPayload())
        ->assertCreated()
        // 7 (topic 1, criteria past 7 dropped) + 3 of 6 (topic 2) + 0 of 7 (topic 3 cannot be NA)
        // + 0 of 0 (topic 5 NA) + 0 of 7 (topic 10 missing) + 0 of 7 for each of the 5 blank topics.
        ->assertJsonPath('data.total_score', 10)
        ->assertJsonPath('data.total_full_score', 7 + 6 + 7 + 0 + 7 + 5 * 7)
        ->assertJsonPath('data.visit_time', '09:30')
        ->assertJsonPath('data.findings', ['handwriting', 'no_icd10'])
        ->assertJsonPath('data.overall_remark', 'ลายมืออ่านไม่ออก')
        ->json('data.id');

    $head = DB::table('audit_opd_head')->where('session_id', $id)->first();
    expect((float) $head->total_percent)->toBe(16.13)
        ->and($head->recorder_id)->toBe($user->id);

    $topic1 = DB::table('audit_opd_detail')->where(['session_id' => $id, 'topic_id' => 1])->first();
    expect((bool) $topic1->c7)->toBeTrue()->and((bool) $topic1->c8)->toBeFalse();
    $topic3 = DB::table('audit_opd_detail')->where(['session_id' => $id, 'topic_id' => 3])->first();
    expect((bool) $topic3->is_na)->toBeFalse()->and($topic3->max_score)->toBe(7);
    expect(DB::table('audit_opd_detail')->where('session_id', $id)->count())->toBe(10);
    expect(DB::table('audit_logs')->where(['session_id' => $id, 'module' => 'OPD', 'action' => 'create'])->exists())->toBeTrue();
});

it('shows an audit with its names, scores and OPD history only', function () {
    signIn();
    $id = $this->postJson('/api/v1/mra/opd/audits', opdPayload())->json('data.id');
    DB::table('audit_logs')->insert(['session_id' => $id, 'module' => 'IPD', 'user_id' => 1, 'action' => 'update']);

    $this->getJson("/api/v1/mra/opd/audits/$id")
        ->assertOk()
        ->assertJsonPath('data.department_name', 'อายุรกรรม')
        ->assertJsonPath('data.auditor_name', 'เวชสถิติหนึ่ง')
        ->assertJsonPath('data.scores.0.remarks', ['พิมพ์เอง'])
        ->assertJsonPath('data.scores.1.na_columns', [7])
        ->assertJsonCount(1, 'data.history');
});

it('updates an audit and records the score before and after', function () {
    signIn();
    $id = $this->postJson('/api/v1/mra/opd/audits', opdPayload())->json('data.id');

    $this->putJson("/api/v1/mra/opd/audits/$id", opdPayload(['scores' => [], 'findings' => [], 'visit_time' => null]))
        ->assertOk()
        ->assertJsonPath('data.total_score', 0)
        ->assertJsonPath('data.visit_time', null)
        ->assertJsonPath('data.history.0.action', 'update')
        ->assertJsonPath('data.history.0.score_before', 16.13);
});

it('saves a VN that was audited before, as the legacy form only warned about it', function () {
    signIn();
    $this->postJson('/api/v1/mra/opd/audits', opdPayload())->assertCreated();

    $this->postJson('/api/v1/mra/opd/audits', opdPayload())->assertCreated();
});

it('refuses missing fields, an unknown finding and a bad visit time', function () {
    signIn();

    $this->postJson('/api/v1/mra/opd/audits', opdPayload(['vn' => '', 'hn' => '', 'visit_date' => '', 'findings' => ['sort_error'], 'visit_time' => '25:00']))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['vn', 'hn', 'visit_date', 'findings.0', 'visit_time'])
        ->assertJsonPath('errors.vn.0', 'กรุณากรอก VN');
});

it('lists audits newest visit first, filtered and paged', function () {
    signIn();
    $this->postJson('/api/v1/mra/opd/audits', opdPayload())->assertCreated();
    $this->postJson('/api/v1/mra/opd/audits', opdPayload(['vn' => '690201001', 'patient_name' => 'สมชาย', 'visit_date' => '2026-02-01']))->assertCreated();

    $this->getJson('/api/v1/mra/opd/audits?per_page=25')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.*.vn', ['690201001', '690101001'])
        ->assertJsonPath('data.0.department_name', 'อายุรกรรม')
        ->assertJsonPath('data.0.auditor_name', 'เวชสถิติหนึ่ง');
    $this->getJson('/api/v1/mra/opd/audits?search=สมศรี')->assertJsonPath('data.*.vn', ['690101001']);
    $this->getJson('/api/v1/mra/opd/audits?from=2026-01-15&to=2026-02-28')->assertJsonPath('data.*.vn', ['690201001']);
    $this->getJson('/api/v1/mra/opd/audits/export?auditor_id=999')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/mra/opd/auditors')->assertJsonPath('data.*.name', ['เวชสถิติหนึ่ง']);
});

it('lets admins and the recorder delete an audit, but no one else', function () {
    $recorder = signIn('staff', 'recorder');
    $id = $this->postJson('/api/v1/mra/opd/audits', opdPayload())->json('data.id');

    signIn('staff', 'other');
    $this->deleteJson("/api/v1/mra/opd/audits/$id")->assertForbidden();

    $this->actingAs($recorder);
    $this->deleteJson("/api/v1/mra/opd/audits/$id")->assertNoContent();
    expect(DB::table('audit_opd_detail')->count())->toBe(0);
    $this->getJson("/api/v1/mra/opd/audits/$id")->assertNotFound();
});

it('warns about a recorded VN', function () {
    signIn();
    $id = $this->postJson('/api/v1/mra/opd/audits', opdPayload())->json('data.id');

    $this->getJson('/api/v1/mra/opd/duplicates?vn=690101001&hn=000123&name=สมศรี มีสุข')
        ->assertJsonPath('data.encounters', 1);
    $this->getJson("/api/v1/mra/opd/duplicates?vn=690101001&exclude=$id")->assertJsonPath('data.encounters', 0);
});

it('requires a session', function () {
    $this->getJson('/api/v1/mra/opd/audits')->assertUnauthorized();
});

it('refuses an auditor id that more than one staff list holds', function () {
    signIn();
    DB::table('master_nurses')->insert(['id' => $this->coder, 'name' => 'พยาบาลรหัสซ้ำ']);

    $this->postJson('/api/v1/mra/opd/audits', opdPayload())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['auditor_id']);
});
