<?php

use Illuminate\Support\Facades\DB;

beforeEach(function () {
    foreach (range(1, 10) as $id) {
        DB::table('audit_psych_opd_topic_master')->insert(['topic_id' => $id, 'topic_name' => "หัวข้อ $id", 'max_criteria' => 7, 'can_be_na' => $id >= 5]);
    }
    $this->dept = DB::table('master_departments')->insertGetId(['code' => '09', 'name' => 'จิตเวช']);
    $this->doctor = DB::table('master_doctors')->insertGetId(['name' => 'นพ.หนึ่ง', 'is_active' => true]);
    $this->coder = DB::table('master_coders')->insertGetId(['id' => 60, 'name' => 'เวชสถิติสาม', 'is_active' => true]);
    $this->psy = DB::table('master_professions')->insertGetId(['code' => 'PSY', 'name_th' => 'นักจิตวิทยา', 'is_active' => true]);
    $this->ot = DB::table('master_professions')->insertGetId(['code' => 'OT', 'name_th' => 'นักกิจกรรมบำบัด', 'is_active' => true]);
    $this->psyAuditor = DB::table('master_auditors')->insertGetId(['id' => 70, 'name' => 'นักจิตฯ ก', 'profession_id' => $this->psy, 'is_active' => true]);
});

function psychOpdPayload(array $overrides = []): array
{
    return array_merge([
        'vn' => '6900000001',
        'hn' => '000123',
        'patient_name' => 'สมศรี มีสุข',
        'visit_date' => '2026-01-19',
        'visit_time' => '0830',
        'department_id' => test()->dept,
        'doctor_id' => test()->doctor,
        'auditor_id' => test()->coder,
        'audit_date' => '2026-01-20',
        'findings' => ['handwriting', 'no_time'],
        'overall_remark' => ' บันทึกไม่ครบ ',
        'scores' => [
            ['topic_id' => 1, 'checked' => range(1, 7), 'remarks' => ['ครบ']],
            ['topic_id' => 5, 'na' => true],
            ['topic_id' => 10, 'checked' => [1, 2], 'remarks' => ['นักจิต: ไม่บันทึกผล']],
        ],
        'rehab' => [
            ['profession_id' => test()->psy, 'auditor_id' => test()->psyAuditor, 'round_no' => 1, 'checked' => range(1, 7), 'remark' => 'ครบ'],
            ['profession_id' => test()->ot, 'round_no' => 1, 'checked' => [1, 2, 3, 4], 'na_columns' => [7]],
            ['profession_id' => test()->ot, 'round_no' => 2, 'na' => true],
        ],
    ], $overrides);
}

it('offers the form its topics, masters with the coders, professions and auditors', function () {
    signIn();

    $this->getJson('/api/v1/psych/opd/form-options')
        ->assertOk()
        ->assertJsonCount(10, 'data.topics')
        ->assertJsonPath('data.topics.0.max_criteria', 7)
        ->assertJsonPath('data.coders.*.name', ['เวชสถิติสาม'])
        ->assertJsonPath('data.professions.*.name', ['นักกิจกรรมบำบัด', 'นักจิตวิทยา'])
        ->assertJsonPath('data.auditors.*.name', ['นักจิตฯ ก']);
});

it('creates an audit, scoring topic 10 with the rehab average, and logs it', function () {
    $user = signIn();

    $id = $this->postJson('/api/v1/psych/opd/audits', psychOpdPayload())
        ->assertCreated()
        // Topic 1: 7 of 7; topic 5 NA; topic 10: round((7 + 4) / 2) = 6 of 7; seven blank topics 0 of 7.
        ->assertJsonPath('data.total_score', 13)
        ->assertJsonPath('data.total_full_score', 7 + 7 + 7 * 7)
        ->assertJsonPath('data.rehab_average', 6)
        ->assertJsonPath('data.visit_time', '08:30')
        ->assertJsonPath('data.overall_remark', 'บันทึกไม่ครบ')
        ->assertJsonPath('data.auditor_name', 'เวชสถิติสาม')
        ->assertJsonPath('data.scores.9.raw_score', 6)
        ->assertJsonPath('data.scores.9.remarks', ['นักจิต: ไม่บันทึกผล'])
        ->assertJsonPath('data.rehab.0.auditor_name', 'นักจิตฯ ก')
        ->assertJsonPath('data.rehab.1.auditor_id', null)
        ->assertJsonPath('data.rehab.1.max_score', 6)
        ->json('data.id');

    $head = DB::table('audit_psych_opd_head')->where('session_id', $id)->first();
    expect((float) $head->total_percent)->toBe(round(13 / 63 * 100, 2))
        ->and($head->recorder_id)->toBe($user->id);
    $topic10 = DB::table('audit_psych_opd_detail')->where(['session_id' => $id, 'topic_id' => 10])->first();
    // As the legacy form did, the first boxes are ticked up to the average.
    expect($topic10->raw_score)->toBe(6)
        ->and((bool) $topic10->c6)->toBeTrue()
        ->and((bool) $topic10->c7)->toBeFalse();
    $rehab = DB::table('audit_psych_opd_rehab')->where('session_id', $id)->orderBy('id')->get();
    expect($rehab)->toHaveCount(3)
        ->and($rehab[0]->score)->toBe(7)
        ->and($rehab[1]->remark)->toBe('[NA_C7]')
        ->and($rehab[1]->auditor_id)->toBeNull();
    expect(DB::table('audit_logs')->where(['session_id' => $id, 'module' => 'PSYCH_OPD', 'action' => 'create'])->exists())->toBeTrue();
});

it('marks topic 10 NA when every rehab row is NA, and keeps its own flags without rows', function () {
    signIn();
    $allNa = [['profession_id' => $this->psy, 'round_no' => 1, 'na' => true]];

    $this->postJson('/api/v1/psych/opd/audits', psychOpdPayload(['rehab' => $allNa]))
        ->assertCreated()
        ->assertJsonPath('data.scores.9.na', true)
        ->assertJsonPath('data.total_full_score', 7 + 7 * 7);

    $missing = [['topic_id' => 10, 'missing' => true, 'checked' => [1, 2]]];
    $this->postJson('/api/v1/psych/opd/audits', psychOpdPayload(['vn' => '6900000002', 'hn' => '000999', 'rehab' => [], 'scores' => $missing]))
        ->assertCreated()
        ->assertJsonPath('data.scores.9.missing', true)
        ->assertJsonPath('data.scores.9.raw_score', 0)
        ->assertJsonPath('data.total_score', 0)
        ->assertJsonPath('data.total_full_score', 70);
});

it('updates an audit, replaces its rehab rows and records the score before and after', function () {
    signIn();
    $id = $this->postJson('/api/v1/psych/opd/audits', psychOpdPayload())->json('data.id');
    $admin = signIn('admin', 'boss');

    $this->putJson("/api/v1/psych/opd/audits/$id", psychOpdPayload(['rehab' => []]))
        ->assertOk()
        ->assertJsonPath('data.rehab', [])
        ->assertJsonPath('data.scores.9.raw_score', 0)
        ->assertJsonPath('data.history.0.action', 'update');

    expect(DB::table('audit_psych_opd_head')->where('session_id', $id)->value('updated_by'))->toBe($admin->id)
        ->and(DB::table('audit_psych_opd_rehab')->where('session_id', $id)->count())->toBe(0);
});

it('refuses a recorded VN, the same HN on the same visit date and a repeated rehab row', function () {
    signIn();
    $this->postJson('/api/v1/psych/opd/audits', psychOpdPayload())->assertCreated();

    $this->postJson('/api/v1/psych/opd/audits', psychOpdPayload(['hn' => '000999']))
        ->assertStatus(422)
        ->assertJsonPath('errors.vn.0', 'เลข VN 6900000001 มีการบันทึกแล้ว (Duplicate)');
    $this->postJson('/api/v1/psych/opd/audits', psychOpdPayload(['vn' => '6900000002']))
        ->assertStatus(422)
        ->assertJsonPath('errors.visit_date.0', 'มีรายการ HN 000123 ในวันที่ 2026-01-19 บันทึกแล้ว');
    $row = ['profession_id' => $this->ot, 'round_no' => 1];
    $this->postJson('/api/v1/psych/opd/audits', psychOpdPayload(['vn' => '6900000002', 'hn' => '000999', 'rehab' => [$row, $row]]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('rehab');
    $this->postJson('/api/v1/psych/opd/audits', psychOpdPayload(['vn' => '6900000002', 'hn' => '000999', 'visit_time' => '25:00']))
        ->assertStatus(422)
        ->assertJsonValidationErrors('visit_time');
});

it('reads a legacy rehab row ticked past the 7 OPD criteria as 7 at most', function () {
    signIn();
    $id = $this->postJson('/api/v1/psych/opd/audits', psychOpdPayload())->json('data.id');
    DB::table('audit_psych_opd_rehab')->where('session_id', $id)->orderBy('id')->limit(1)->update(['c8' => true, 'c9' => true]);

    $this->getJson("/api/v1/psych/opd/audits/$id")
        ->assertOk()
        ->assertJsonPath('data.rehab.0.checked', range(1, 7))
        ->assertJsonPath('data.rehab.0.raw_score', 7)
        ->assertJsonPath('data.history.0.action', 'create');
});

it('lists audits newest first with their rehab professions, filtered by visit date', function () {
    signIn();
    $this->postJson('/api/v1/psych/opd/audits', psychOpdPayload())->assertCreated();
    $this->postJson('/api/v1/psych/opd/audits', psychOpdPayload(['vn' => '6900000002', 'hn' => '000999', 'patient_name' => 'สมชาย', 'visit_date' => '2026-02-05', 'rehab' => []]))->assertCreated();

    $this->getJson('/api/v1/psych/opd/audits')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.vn', '6900000002')
        ->assertJsonPath('data.1.rehab_professions', ['นักกิจกรรมบำบัด', 'นักจิตวิทยา'])
        ->assertJsonPath('data.1.auditor_name', 'เวชสถิติสาม')
        ->assertJsonPath('data.1.department_name', 'จิตเวช');
    $this->getJson('/api/v1/psych/opd/audits?search='.urlencode('สมชาย'))->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/psych/opd/audits?from=2026-01-01&to=2026-01-31')->assertJsonPath('data.*.vn', ['6900000001']);
    $this->getJson('/api/v1/psych/opd/audits/export?from=2026-02-01')->assertJsonCount(1, 'data');
});

it('lets admins and the recorder delete an audit, rehab rows included, but no one else', function () {
    signIn('staff', 'owner');
    $id = $this->postJson('/api/v1/psych/opd/audits', psychOpdPayload())->json('data.id');

    signIn('staff', 'other');
    $this->deleteJson("/api/v1/psych/opd/audits/$id")->assertForbidden();
    signIn('admin', 'boss');
    $this->deleteJson("/api/v1/psych/opd/audits/$id")->assertNoContent();

    expect(DB::table('audit_psych_opd_rehab')->where('session_id', $id)->count())->toBe(0)
        ->and(DB::table('audit_psych_opd_detail')->where('session_id', $id)->count())->toBe(0);
});

it('requires a session', function () {
    $this->getJson('/api/v1/psych/opd/audits')->assertUnauthorized();
});

it('names an older audit whose auditor id only the Psych auditor list has', function () {
    signIn();
    $id = $this->postJson('/api/v1/psych/opd/audits', psychOpdPayload())->json('data.id');
    DB::table('audit_psych_opd_head')->where('session_id', $id)->update(['auditor_id' => $this->psyAuditor]);

    $this->getJson("/api/v1/psych/opd/audits/$id")->assertJsonPath('data.auditor_name', 'นักจิตฯ ก');
});

it('reads a legacy visit time stored as bare digits as hours:minutes', function () {
    signIn();
    $id = $this->postJson('/api/v1/psych/opd/audits', psychOpdPayload())->assertCreated()->json('data.id');
    DB::table('audit_psych_opd_head')->where('session_id', $id)->update(['visit_time' => '1200']);

    $this->getJson("/api/v1/psych/opd/audits/$id")
        ->assertOk()
        ->assertJsonPath('data.visit_time', '12:00');
});
