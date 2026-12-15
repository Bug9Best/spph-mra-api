<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::table('hait_settings')->insert(['setting_key' => 'hait_enabled', 'setting_value' => '1']);
});

function haitRwUpload(string $csv): array
{
    return ['file' => UploadedFile::fake()->createWithContent('rw.csv', $csv)];
}

it('is for admins only', function () {
    signIn('staff');

    $this->getJson('/api/v1/hait/rw')->assertForbidden();
    $this->getJson('/api/v1/hait/rw/impact?start=2026-01-01&end=2026-12-31')->assertForbidden();
});

it('imports the reference, keeps the last value of a code and skips bad rows', function () {
    signIn('admin');

    $this->post('/api/v1/hait/rw', haitRwUpload("\xEF\xBB\xBFICD10,AdjRW,หมายเหตุ\nJ18.9,0.912,ปอดบวม\nE119,x,\n,1,\nE11.9,0.8,\nI10,120,\n"), ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data', ['imported' => 2, 'skipped' => 3]);
    $this->post('/api/v1/hait/rw', haitRwUpload("icd10,avg_rw\nJ189,1.25\n"), ['Accept' => 'application/json'])->assertOk();

    $this->getJson('/api/v1/hait/rw')->assertOk()
        ->assertJsonPath('data.count', 2)
        ->assertJsonPath('data.rate', 8350)
        ->assertJsonPath('data.sample', [['icd10' => 'E119', 'avg_rw' => 0.8, 'note' => null], ['icd10' => 'J189', 'avg_rw' => 1.25, 'note' => null]]);
    $this->post('/api/v1/hait/rw', haitRwUpload("code,value\nJ189,1\n"), ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['file' => 'แถวแรกต้องมีหัวคอลัมน์ icd10 และ avg_rw']);
    $this->deleteJson('/api/v1/hait/rw')->assertOk()->assertJsonPath('data.deleted', 2);
});

it('saves the payment per RW', function () {
    signIn('admin');

    $this->putJson('/api/v1/hait/rw/rate', ['rate' => 9000.5])->assertNoContent();
    $this->putJson('/api/v1/hait/rw/rate', ['rate' => 0])->assertUnprocessable()->assertJsonValidationErrors(['rate' => 'อัตราจ่ายต่อ RW ไม่ถูกต้อง']);

    $this->getJson('/api/v1/hait/rw')->assertJsonPath('data.rate', 9000.5);
});

it('estimates the impact of wrong IPD principal diagnoses with codes in the reference', function () {
    signIn('admin');
    DB::table('hait_rw_ref')->insert([['icd10' => 'J189', 'avg_rw' => 0.9], ['icd10' => 'J440', 'avg_rw' => 1.4], ['icd10' => 'A09', 'avg_rw' => 0.5]]);
    DB::table('hait_settings')->insert(['setting_key' => 'rw_base_rate', 'setting_value' => '10000']);
    $head = fn (int $id, string $scope, string $date) => DB::table('audit_hait_icd_head')->insert([
        'session_id' => $id, 'hn' => "HN{$id}", 'an' => "AN{$id}", 'pt_name' => 'ผู้ป่วย', 'visit_date' => $date, 'auditor_id' => 1, 'recorder_id' => 1, 'scope' => $scope,
    ]);
    $pdx = fn (int $session, ?string $doc, ?string $audit, string $ass, string $type = 'PDX') => DB::table('audit_hait_icd_detail')->insert([
        'session_id' => $session, 'code_type' => $type, 'doc_code' => $doc, 'audit_code' => $audit, 'assessment_code' => $ass,
    ]);
    $head(1, 'IPD', '2026-02-01');
    $pdx(1, 'J189', 'J440', 'A');        // +0.5 RW
    $head(2, 'IPD', '2026-02-02');
    $pdx(2, 'J440', 'A09', 'A');         // -0.9 RW
    $head(3, 'IPD', '2026-02-03');
    $pdx(3, 'J189', 'Z999', 'A');        // audited code not in the reference
    $pdx(3, 'J189', null, 'Y', 'SDX');
    $head(4, 'IPD', '2026-02-04');
    $pdx(4, 'J189', 'J440', 'Y');        // correct: not counted
    $head(5, 'OPD', '2026-02-05');
    $pdx(5, 'J189', 'J440', 'A');        // OPD: not counted
    $head(6, 'IPD', '2025-01-01');
    $pdx(6, 'J189', 'J440', 'A');        // outside the period

    $data = $this->getJson('/api/v1/hait/rw/impact?start=2026-01-01&end=2026-12-31')->assertOk()->json('data');

    expect($data)->toMatchArray(['rate' => 10000, 'reference' => 3, 'unmatched' => 1, 'up' => 0.5, 'down' => -0.9, 'net' => -0.4])
        ->and(array_column($data['rows'], 'an'))->toBe(['AN1', 'AN2'])
        ->and($data['rows'][0])->toMatchArray(['doc_code' => 'J189', 'audit_code' => 'J440', 'assessment' => 'A', 'delta' => 0.5, 'baht' => 5000])
        ->and($data['rows'][1]['baht'])->toEqual(-9000);
    $this->getJson('/api/v1/hait/rw/impact?start=2026-12-31&end=2026-01-01')->assertUnprocessable();
});
