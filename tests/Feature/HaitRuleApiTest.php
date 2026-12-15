<?php

use App\Domain\Shared\Clock;
use Illuminate\Http\UploadedFile;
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
    DB::table('hait_rules')->insert([
        ['id' => 1, 'code' => 'A2', 'scope' => 'BOTH', 'title' => 'รหัสเฉพาะเพศหญิง', 'rule_type' => 'sex_specific', 'params_json' => '{"allowed_sex":"2","codes":"O"}', 'severity' => 'high', 'mode' => 'active', 'display_order' => 1],
        ['id' => 2, 'code' => 'B1', 'scope' => 'OPD', 'title' => 'ห้ามใช้ Z ร่วม', 'rule_type' => 'forbidden_combo', 'params_json' => '{"trigger":{"where":"pdx","codes":"A-T"},"forbid":{"where":"other","codes":"Z"}}', 'severity' => 'med', 'mode' => 'watch', 'display_order' => 2],
        ['id' => 3, 'code' => 'C1', 'scope' => 'BOTH', 'title' => 'รหัสไม่สมควรใช้', 'rule_type' => 'code_in_list', 'params_json' => '{"codes":"J069"}', 'severity' => 'med', 'mode' => 'active', 'display_order' => 3],
        ['id' => 4, 'code' => 'X1', 'scope' => 'IPD', 'title' => 'เฉพาะ IPD', 'rule_type' => 'code_in_list', 'params_json' => '{"codes":"A"}', 'severity' => 'low', 'mode' => 'active', 'display_order' => 4],
        ['id' => 5, 'code' => 'X2', 'scope' => 'BOTH', 'title' => 'ปิด', 'rule_type' => 'code_in_list', 'params_json' => '{"codes":"A"}', 'severity' => 'low', 'mode' => 'off', 'display_order' => 5],
    ]);
});

function haitDxCsv(): UploadedFile
{
    $csv = "hn,vn,visit_date,sex,dept,kind,code,dx_type,seq\n"
        ."001,V1,2026-01-05,1,อายุรกรรม,dx,O80.0,1,1\n"   // a man with an O code (A2)
        ."002,V2,2026-01-06,2,อายุรกรรม,dx,J06.9,1,1\n"   // J069 (C1) with a Z code (B1, watch)
        ."002,V2,2026-01-06,2,อายุรกรรม,dx,Z00.0,4,2\n"
        ."003,V3,2026-01-07,2,,dx,A09,1,1\n"
        ."004,V4,2026-01-08,2,,proc,73.59,,1\n"            // procedures only: not a case
        ."005,V5,bad,2,,dx,A09,1,1\n";

    return UploadedFile::fake()->createWithContent('dx.csv', $csv);
}

it('keeps rules, batches, runs and cases for admins but the report open', function () {
    signIn('staff');

    $this->getJson('/api/v1/hait/rules')->assertForbidden();
    $this->getJson('/api/v1/hait/rules/batches')->assertForbidden();
    $this->postJson('/api/v1/hait/rules/runs', ['batch_id' => 1])->assertForbidden();
    $this->getJson('/api/v1/hait/rules/runs/1/rules/1/cases')->assertForbidden();
    $this->getJson('/api/v1/hait/rules/report')->assertOk()->assertJsonPath('data', null);
});

it('imports a batch, runs the rules of its scope and reports them', function () {
    signIn('admin');

    $import = $this->post('/api/v1/hait/rules/batches', ['name' => 'OPD ม.ค.', 'scope' => 'OPD', 'file' => haitDxCsv()], ['Accept' => 'application/json'])
        ->assertCreated()->json('data');
    expect($import)->toMatchArray(['visits' => 4, 'codes' => 5, 'rows' => 6, 'skipped' => 0, 'rejected' => 1, 'period_start' => '2026-01-05', 'period_end' => '2026-01-08'])
        ->and($import['rejected_list'])->toBe([['line' => 7, 'message' => 'วันที่ไม่ถูกต้อง: bad']]);
    $this->getJson('/api/v1/hait/rules/batches')->assertJsonPath('data.0.visit_count', 4)->assertJsonPath('data.0.runs', 0);

    $run = $this->postJson('/api/v1/hait/rules/runs', ['batch_id' => $import['batch_id'], 'note' => ' ครั้งแรก '])->assertCreated()->json('data');
    expect($run)->toMatchArray(['cases_total' => 3, 'rules' => 3, 'skipped' => []]);

    $report = $this->getJson('/api/v1/hait/rules/report')->assertOk()->json('data');
    expect($report['run'])->toMatchArray(['id' => $run['run_id'], 'note' => 'ครั้งแรก', 'cases_total' => 3, 'found_active' => 2, 'run_at' => '2026-06-15 10:00:00'])
        ->and(array_column($report['results'], 'code'))->toBe(['A2', 'B1', 'C1'])
        ->and(array_column($report['results'], 'found'))->toBe([1, 1, 1])
        ->and($report['results'][0]['percent'])->toEqual(33.33)
        ->and($report['results'][1]['mode'])->toBe('watch')
        ->and($report['headline'])->toBe(['rules' => 2, 'found' => 2, 'rules_hit' => 2])
        ->and($report['depts'])->toBe([
            ['dept' => 'อายุรกรรม', 'total' => 2, 'found' => [1, 1, 1]],
            ['dept' => '(ไม่ระบุ)', 'total' => 1, 'found' => [0, 0, 0]],
        ])
        ->and($report['trend'][0]['values'])->toBe([['percent' => 33.33, 'active' => true]]);

    $cases = $this->getJson("/api/v1/hait/rules/runs/{$run['run_id']}/rules/1/cases")->assertOk()->json('data');
    expect($cases['cases'])->toBe([[
        'hn' => '001', 'vn' => 'V1', 'an' => null, 'visit_date' => '2026-01-05', 'sex' => 1, 'age' => null, 'dept' => 'อายุรกรรม', 'detail' => 'ผู้ป่วยชาย พบรหัส O800',
    ]]);
    $this->getJson("/api/v1/hait/rules/runs/{$run['run_id']}/rules/4/cases")->assertNotFound();

    $this->deleteJson("/api/v1/hait/rules/batches/{$import['batch_id']}")->assertNoContent();
    foreach (['hait_dx_batches', 'hait_dx_visit', 'hait_dx_code', 'hait_rule_runs', 'hait_rule_results', 'hait_rule_dept_results', 'hait_rule_violations'] as $table) {
        expect(DB::table($table)->count())->toBe(0);
    }
    $this->assertDatabaseHas('audit_logs', ['module' => 'HAIT_RULE', 'action' => 'delete_batch']);
});

it('refuses a file without the needed columns and keeps nothing', function () {
    signIn('admin');

    $this->post('/api/v1/hait/rules/batches', ['name' => 'x', 'scope' => 'OPD', 'file' => UploadedFile::fake()->createWithContent('dx.csv', "foo,bar\n1,2\n")], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['file' => 'หัวตารางไม่ถูกต้อง: ไม่พบคอลัมน์รหัส (code / icd10 / diag) / ไม่พบคอลัมน์ HN / ต้องมีอย่างน้อยหนึ่งคอลัมน์ vn, an หรือ visit_date เพื่อระบุการรับบริการ']);
    $this->post('/api/v1/hait/rules/batches', ['name' => 'x', 'scope' => 'OPD', 'file' => UploadedFile::fake()->createWithContent('dx.pdf', 'x')], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['file' => 'รองรับเฉพาะไฟล์ .csv หรือ .xlsx']);

    expect(DB::table('hait_dx_batches')->count())->toBe(0);
});

it('keeps old results when a run is deleted alone and skips a rule whose parameters broke', function () {
    signIn('admin');
    $batch = $this->post('/api/v1/hait/rules/batches', ['name' => 'OPD', 'scope' => 'OPD', 'file' => haitDxCsv()], ['Accept' => 'application/json'])->json('data.batch_id');
    DB::table('hait_rules')->where('id', 3)->update(['params_json' => '{"codes":""}']);

    $first = $this->postJson('/api/v1/hait/rules/runs', ['batch_id' => $batch])->json('data');
    $second = $this->postJson('/api/v1/hait/rules/runs', ['batch_id' => $batch])->json('data.run_id');

    expect($first['skipped'])->toBe([['code' => 'C1', 'reason' => 'codes: ยังไม่ได้ระบุรหัส']]);
    $this->deleteJson("/api/v1/hait/rules/runs/{$first['run_id']}")->assertNoContent();
    $this->getJson('/api/v1/hait/rules/runs')->assertJsonPath('data.*.id', [$second]);
    $this->postJson('/api/v1/hait/rules/runs', ['batch_id' => 99])->assertNotFound();
});

it('saves a rule\'s mode, severity and normalised parameters, refusing bad ones', function () {
    signIn('admin');

    $this->putJson('/api/v1/hait/rules/3', ['mode' => 'watch', 'severity' => 'low', 'params_json' => '{"codes":"J069,D229"}'])
        ->assertOk()->assertJsonPath('data.mode', 'watch')->assertJsonPath('data.type_label', 'รหัสที่ไม่สมควรใช้');
    $this->putJson('/api/v1/hait/rules/1', ['mode' => 'active', 'severity' => 'high', 'params_json' => '{"allowed_sex":2,"codes":"O,C51-C5"}'])
        ->assertUnprocessable()->assertJsonValidationErrors(['params_json' => 'codes: ช่วงรหัส C51-C5 ต้องมีความยาวต้นและปลายเท่ากัน']);
    $this->putJson('/api/v1/hait/rules/1', ['mode' => 'active', 'severity' => 'high', 'params_json' => '{"allowed_sex":2,"codes":"O"}'])->assertOk();

    expect(DB::table('hait_rules')->where('id', 1)->value('params_json'))->toBe('{"allowed_sex":"2","codes":"O"}');
    $this->getJson('/api/v1/hait/rules')->assertJsonPath('data.*.code', ['A2', 'B1', 'C1', 'X1', 'X2']);
});

it('offers the CSV template', function () {
    signIn('admin');

    $res = $this->get('/api/v1/hait/rules/batches/template')->assertOk();

    expect($res->headers->get('content-disposition'))->toContain('hait_dx_template.csv')
        ->and($res->getContent())->toStartWith("\xEF\xBB\xBFhn,vn,an,visit_date");
});
