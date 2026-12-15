<?php

use App\Domain\Shared\Clock;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    app()->instance(Clock::class, new class implements Clock
    {
        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable('2026-12-16 09:30:00');
        }
    });
    $this->ward = DB::table('master_wards')->insertGetId(['name' => 'อายุรกรรมชาย ']);
    $this->dept = DB::table('master_departments')->insertGetId(['code' => '01', 'name' => 'Medicine']);
    $this->doctor = DB::table('master_doctors')->insertGetId(['name' => 'นพ.เก่ง ดีมาก']);
});

/** Posts one file's rows. */
function importRows(string $scope, array $rows, string $filename = 'his.csv'): TestResponse
{
    return test()->postJson('/api/v1/admin/imports', ['scope' => $scope, 'filename' => $filename, 'rows' => $rows]);
}

it('keeps imports for admins', function () {
    $this->getJson('/api/v1/admin/imports')->assertUnauthorized();
    signIn();
    $this->getJson('/api/v1/admin/imports')->assertForbidden();
    importRows('ipd', [['an' => '1', 'hn' => '1']])->assertForbidden();
    $this->getJson('/api/v1/admin/imports/drafts')->assertForbidden();
});

it('imports IPD rows as records waiting for an audit, skipping duplicates and incomplete rows', function () {
    $admin = signIn('admin');
    DB::table('audit_ipd_head')->insert(['an' => '6601000', 'hn' => '1', 'total_full_score' => 100]);

    $result = importRows('ipd', [
        ['an' => ' 6601234 ', 'hn' => '550001', 'pt_name' => 'นาย สมชาย ใจดี', 'admit_date' => '2025-10-01', 'discharge_date' => '2025-10-05', 'ward_name' => 'อายุรกรรมชาย', 'doctor_name' => 'นพ.เก่ง ดีมาก'],
        ['an' => '6601235', 'hn' => '550002', 'pt_name' => 'นาง สมหญิง', 'admit_date' => '01/10/2025', 'discharge_date' => '2025-02-30', 'ward_name' => 'ไม่มีหอนี้'],
        ['an' => '6601234', 'hn' => '550001'],
        ['an' => '6601000', 'hn' => '1'],
        ['an' => '', 'hn' => '550009'],
        ['an' => '1234567890123456', 'hn' => '5'],
    ])->assertCreated()->json('data');

    expect($result)->toMatchArray(['imported' => 2, 'duplicates' => 2, 'skipped' => 2, 'problems' => [
        ['line' => 6, 'reason' => 'ไม่มี AN หรือ HN'],
        ['line' => 7, 'reason' => 'AN หรือ HN ยาวเกิน 15 ตัวอักษร'],
    ]]);
    expect(DB::table('import_batches')->find($result['batch_id']))->toMatchArray([
        'system' => 'std_ipd', 'filename' => 'his.csv', 'total_rows' => 6, 'imported' => 2, 'duplicates' => 2, 'created_by' => $admin->id,
    ]);
    $rows = DB::table('audit_ipd_head')->where('batch_id', $result['batch_id'])->orderBy('session_id')->get();
    expect((array) $rows[0])->toMatchArray([
        'an' => '6601234', 'hn' => '550001', 'pt_name' => 'นาย สมชาย ใจดี', 'admit_date' => '2025-10-01', 'discharge_date' => '2025-10-05',
        'ward_id' => $this->ward, 'doctor_id' => $this->doctor, 'recorder_id' => $admin->id, 'total_full_score' => 0, 'created_at' => '2026-12-16 09:30:00',
    ])->and((array) $rows[1])->toMatchArray(['admit_date' => null, 'discharge_date' => null, 'ward_id' => null, 'doctor_id' => null]);
});

it('needs a visit date on OPD rows and matches clinics by name in any case', function () {
    signIn('admin');

    $result = importRows('opd', [
        ['vn' => '690200001', 'hn' => '660001', 'pt_name' => 'นาง สุพัตรา', 'visit_date' => '2025-10-10', 'dept_name' => ' medicine '],
        ['vn' => '690200002', 'hn' => '660002', 'visit_date' => ''],
    ])->assertCreated()->json('data');

    expect($result)->toMatchArray(['imported' => 1, 'skipped' => 1, 'problems' => [['line' => 3, 'reason' => 'ไม่มีวันที่รับบริการ หรือไม่ใช่รูปแบบ YYYY-MM-DD']]]);
    expect((array) DB::table('audit_opd_head')->first())->toMatchArray(['vn' => '690200001', 'dept_id' => $this->dept, 'visit_date' => '2025-10-10']);

    importRows('opd', [])->assertUnprocessable()->assertJsonValidationErrors(['rows' => 'ไม่มีข้อมูลสำหรับนำเข้า']);
    importRows('psych', [['vn' => '1']])->assertUnprocessable()->assertJsonValidationErrors('scope');
});

it('lists the batches with how many rows still wait, and deletes a batch but keeps its audited rows', function () {
    signIn('admin');
    $first = importRows('ipd', [['an' => 'A1', 'hn' => '1'], ['an' => 'A2', 'hn' => '2']], 'ipd.csv')->json('data.batch_id');
    importRows('opd', [['vn' => 'V1', 'hn' => '1', 'visit_date' => '2025-10-10']], 'opd.csv');
    $audited = DB::table('audit_ipd_head')->where('an', 'A2')->value('session_id');
    DB::table('audit_ipd_head')->where('session_id', $audited)->update(['total_full_score' => 90]);
    DB::table('audit_ipd_detail')->insert(['session_id' => $audited, 'an' => 'A2', 'topic_id' => 1, 'raw_score' => 5, 'max_score' => 9]);

    $this->getJson('/api/v1/admin/imports')->assertOk()
        ->assertJsonPath('data.*.filename', ['opd.csv', 'ipd.csv'])
        ->assertJsonPath('data.1', [
            'id' => $first, 'scope' => 'ipd', 'filename' => 'ipd.csv', 'total_rows' => 2, 'imported' => 2, 'duplicates' => 0,
            'created_by' => 'ผู้ทดสอบ tester', 'created_at' => '2026-12-16 09:30:00', 'pending' => 1, 'audited' => 1,
        ]);

    $this->deleteJson("/api/v1/admin/imports/$first")->assertOk()->assertJsonPath('data', ['deleted' => 1, 'kept' => 1]);

    expect(DB::table('audit_ipd_head')->pluck('an')->all())->toBe(['A2'])
        ->and(DB::table('audit_ipd_head')->value('batch_id'))->toBeNull()
        ->and(DB::table('audit_ipd_detail')->count())->toBe(1)
        ->and(DB::table('import_batches')->count())->toBe(1);
    $this->deleteJson("/api/v1/admin/imports/$first")->assertNotFound();
});

it('lists the records still waiting, filtered and in pages, and deletes only those', function () {
    signIn('admin');
    importRows('ipd', [
        ['an' => 'A1', 'hn' => 'H1', 'pt_name' => 'นายหนึ่ง', 'admit_date' => '2025-09-28', 'discharge_date' => '2025-10-02', 'ward_name' => 'อายุรกรรมชาย'],
        ['an' => 'A2', 'hn' => 'H2', 'pt_name' => 'นายสอง', 'admit_date' => '2024-01-01', 'discharge_date' => '2024-01-03'],
        ['an' => 'A3', 'hn' => 'H3', 'pt_name' => 'นายสาม'],
    ], 'ipd.csv');
    DB::table('audit_ipd_head')->where('an', 'A3')->update(['total_full_score' => 50]);
    $ids = DB::table('audit_ipd_head')->orderBy('session_id')->pluck('session_id')->all();

    $this->getJson('/api/v1/admin/imports/drafts?scope=ipd')->assertOk()
        ->assertJsonPath('meta', ['total' => 2, 'page' => 1, 'per_page' => 20])
        ->assertJsonPath('data.0', [
            'id' => $ids[1], 'key' => 'A2', 'hn' => 'H2', 'name' => 'นายสอง', 'admit_date' => '2024-01-01', 'date' => '2024-01-03',
            'unit' => null, 'doctor' => null, 'batch' => 'ipd.csv', 'created_at' => '2026-12-16 09:30:00',
        ]);
    $this->getJson('/api/v1/admin/imports/drafts?scope=ipd&start=2025-10-01&end=2025-10-31')->assertJsonPath('data.*.key', ['A1'])->assertJsonPath('data.0.unit', 'อายุรกรรมชาย ');
    $this->getJson('/api/v1/admin/imports/drafts?scope=ipd&start=2025-10-01')->assertJsonPath('meta.total', 2);
    $this->getJson('/api/v1/admin/imports/drafts?scope=ipd&q='.urlencode('สอง'))->assertJsonPath('data.*.key', ['A2']);
    $this->getJson('/api/v1/admin/imports/drafts?scope=opd')->assertJsonPath('meta.total', 0);
    importRows('ipd', [['an' => 'A4', 'hn' => 'H4', 'pt_name' => 'นายสี่', 'admit_date' => '2025-01-01', 'discharge_date' => '2025-01-02']], 'more.csv');
    $batch = DB::table('import_batches')->where('filename', 'more.csv')->value('id');
    $this->getJson("/api/v1/admin/imports/drafts?scope=ipd&batch=$batch")->assertJsonPath('data.*.key', ['A4']);
    DB::table('audit_ipd_head')->where('an', 'A4')->delete();

    $this->postJson('/api/v1/admin/imports/drafts/delete', ['scope' => 'ipd', 'ids' => $ids])->assertOk()->assertJsonPath('data.deleted', 2);
    expect(DB::table('audit_ipd_head')->pluck('an')->all())->toBe(['A3']);
    $this->postJson('/api/v1/admin/imports/drafts/delete', ['scope' => 'ipd', 'ids' => []])->assertUnprocessable();
});
