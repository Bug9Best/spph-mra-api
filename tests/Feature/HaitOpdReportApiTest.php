<?php

use App\Domain\Shared\Clock;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->app->instance(Clock::class, new class implements Clock
    {
        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable('2026-11-15 10:00:00');
        }
    });
    DB::table('hait_settings')->insert(['setting_key' => 'hait_enabled', 'setting_value' => '1']);
    DB::table('hospital_settings')->insert(['id' => 1, 'hospital_name' => 'โรงพยาบาลทดสอบ']);
    DB::table('master_auditors')->insert([['id' => 1, 'name' => 'ผู้ตรวจ ก', 'profession_id' => 1]]);
    DB::table('hait_topic_master')->insert([
        ['scope' => 'OPD', 'topic_id' => 1, 'code' => 'T1', 'name' => 'วันเวลา', 'max_score' => 1, 'display_order' => 1],
        ['scope' => 'OPD', 'topic_id' => 2, 'code' => 'T2', 'name' => 'อาการสำคัญ', 'max_score' => 2, 'display_order' => 2],
    ]);
    $a1 = fn (int $id, string $date, ?string $time, float $pct) => ['session_id' => $id, 'session_uid' => 100 + $id, 'hn' => "HN$id", 'vn' => "VN$id", 'pt_name' => "ผู้ป่วย $id",
        'visit_date' => $date, 'visit_time' => $time, 'auditor_id' => 1, 'total_percent' => $pct];
    DB::table('audit_hait_opd_head')->insert([$a1(1, '2025-11-05', '09:30:00', 85), $a1(2, '2025-11-05', '08:00:00', 65), $a1(3, '2026-02-10', null, 40), $a1(4, '2024-02-10', null, 75)]);
    DB::table('audit_hait_opd_detail')->insert([
        ['session_id' => 1, 'topic_id' => 1, 'raw_score' => 1, 'is_na' => 0, 'remark' => null],
        ['session_id' => 1, 'topic_id' => 2, 'raw_score' => 1, 'is_na' => 0, 'remark' => '["ไม่บอก duration"]'],
        ['session_id' => 2, 'topic_id' => 2, 'raw_score' => 0, 'is_na' => 0, 'remark' => 'ไม่บอก duration, ปกติ, เว้นว่าง'],
        ['session_id' => 3, 'topic_id' => 2, 'raw_score' => null, 'is_na' => 1, 'remark' => '["ไม่นับ"]'],
    ]);
    $icd = fn (int $id, string $date) => ['session_id' => $id, 'session_uid' => 100 + $id, 'hn' => "HN$id", 'vn' => "VN$id", 'pt_name' => "ผู้ป่วย $id",
        'visit_date' => $date, 'auditor_id' => 1, 'recorder_id' => 1, 'scope' => 'OPD'];
    DB::table('audit_hait_icd_head')->insert([$icd(1, '2025-11-05'), $icd(2, '2025-11-05'), $icd(3, '2026-02-10')]);
    $code = fn (int $session, string $type, ?string $letter, string $doc, ?string $audit = null, ?string $remark = null) => ['session_id' => $session, 'code_type' => $type,
        'icd_type' => $type === 'PDX' ? '1' : '2', 'seq' => 1, 'doc_code' => $doc, 'audit_code' => $audit, 'assessment_code' => $letter, 'diagnosis_text' => 'x', 'remark' => $remark];
    DB::table('audit_hait_icd_detail')->insert([
        $code(1, 'PDX', 'Y', 'J00'), $code(1, 'SDX', 'A', 'E119', 'E118', 'ผิดชนิด'),
        $code(2, 'PDX', 'Y', 'I10'),
        $code(3, 'PDX', 'G', 'K30', 'K297'),
    ]);
});

it('sums the A1 scores, the grades, the ICD errors and the most frequent remarks', function () {
    signIn('staff');

    $res = $this->getJson('/api/v1/hait/reports/opd-dashboard?fy=2569')->assertOk();

    expect($res->json('data'))->toMatchArray([
        'visits' => 3, 'mean' => 63.33, 'grades' => ['a' => 1, 'b' => 0, 'c' => 1, 'd' => 1], 'codes' => 4, 'correct' => 2, 'accuracy' => 50,
    ])
        ->and($res->json('data.topics'))->toEqual([
            ['id' => 1, 'name' => 'วันเวลา', 'max' => 1, 'raw' => 1, 'n' => 1, 'full' => 1, 'pct' => 100],
            ['id' => 2, 'name' => 'อาการสำคัญ', 'max' => 2, 'raw' => 1, 'n' => 2, 'full' => 4, 'pct' => 25],
        ])
        ->and(array_slice($res->json('data.letters'), 0, 2))->toEqual([['letter' => 'A', 'count' => 1, 'pct' => 25], ['letter' => 'B', 'count' => 0, 'pct' => 0]])
        ->and($res->json('data.defects'))->toEqual([
            ['topic' => 'อาการสำคัญ', 'issue' => 'ไม่บอก duration', 'count' => 2],
            ['topic' => 'อาการสำคัญ', 'issue' => 'เว้นว่าง', 'count' => 1],
        ]);
});

it('gives admins every code of the period on the paper sheet, by visit time', function () {
    signIn('staff');
    $this->getJson('/api/v1/hait/reports/icd-sheet?fy=2569')->assertForbidden();

    signIn('admin', 'boss');
    $res = $this->getJson('/api/v1/hait/reports/icd-sheet?start=2025-11-01&end=2025-11-30')->assertOk();

    expect($res->json('data'))->toMatchArray(['hospital' => 'โรงพยาบาลทดสอบ', 'letters' => [1, 0, 0, 0, 0, 0, 0, 0], 'errors' => 1, 'codes' => 3, 'error_pct' => 33.33])
        ->and(array_map(fn ($r) => [$r['hn'], $r['visit_time'], $r['doc_code'], $r['assessment_code']], $res->json('data.rows')))->toBe([
            ['HN2', '08:00', 'I10', 'Y'], ['HN1', '09:30', 'J00', 'Y'], ['HN1', '09:30', 'E119', 'A'],
        ]);
});

it('pages the codes for admins, newest first, by patient and result', function () {
    signIn('staff');
    $this->getJson('/api/v1/hait/reports/icd-codes?fy=2569')->assertForbidden();

    signIn('admin', 'boss');
    $res = $this->getJson('/api/v1/hait/reports/icd-codes?fy=2569&per_page=25')->assertOk();
    expect($res->json('meta'))->toBe(['total' => 4, 'page' => 1, 'per_page' => 25])
        ->and($res->json('data.0'))->toBe([
            'visit_date' => '2026-02-10', 'hn' => 'HN3', 'vn' => 'VN3', 'pt_name' => 'ผู้ป่วย 3', 'auditor' => 'ผู้ตรวจ ก',
            'code_type' => 'PDX', 'doc_code' => 'K30', 'audit_code' => 'K297', 'assessment_code' => 'G', 'remark' => null,
        ]);

    expect($this->getJson('/api/v1/hait/reports/icd-codes?fy=2569&result=a&search=HN1')->json('data.*.doc_code'))->toBe(['E119'])
        ->and($this->getJson('/api/v1/hait/reports/icd-codes?fy=2569&search='.urlencode('ผู้ป่วย 1'))->json('meta.total'))->toBe(2)
        ->and($this->getJson('/api/v1/hait/reports/icd-codes?fy=2569&per_page=all&page=3')->json('meta'))->toBe(['total' => 4, 'page' => 1, 'per_page' => 'all']);
});
