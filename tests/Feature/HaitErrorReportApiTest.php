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
    DB::table('master_departments')->insert([['id' => 1, 'code' => 'MED', 'name' => 'อายุรกรรม'], ['id' => 2, 'code' => 'SUR', 'name' => 'ศัลยกรรม']]);
    DB::table('master_coders')->insert([['id' => 1, 'name' => 'ผู้ให้รหัส ก']]);
    DB::table('master_doctors')->insert([['id' => 1, 'name' => 'แพทย์ ก']]);
    DB::table('icd10')->insert([['Code' => 'E119', 'Description' => 'Type 2 DM without complications'], ['Code' => 'E118', 'Description' => 'Type 2 DM with complications']]);
    DB::table('hait_rounds')->insert([
        ['id' => 1, 'name' => 'OPD ไตรมาส 1', 'scope' => 'OPD', 'status' => 'closed', 'period_start' => '2025-10-01', 'period_end' => '2025-12-31', 'target_n' => 4],
        ['id' => 2, 'name' => 'OPD ไตรมาส 2', 'scope' => 'OPD', 'status' => 'open', 'period_start' => '2026-01-01', 'period_end' => '2026-03-31', 'target_n' => 2],
    ]);
    DB::table('hait_topic_master')->insert([
        ['scope' => 'OPD', 'topic_id' => 1, 'code' => 'T1', 'name' => '1. ประวัติ', 'max_score' => 2, 'display_order' => 1],
        ['scope' => 'OPD', 'topic_id' => 2, 'code' => 'T2', 'name' => '2. ตรวจร่างกาย', 'max_score' => 2, 'display_order' => 2],
    ]);
    $a1 = fn (int $id, ?int $round, int $dept, string $date, float $pct) => ['session_id' => $id, 'hn' => "HN$id", 'vn' => "VN$id", 'pt_name' => 'ก',
        'visit_date' => $date, 'auditor_id' => 1, 'round_id' => $round, 'dept_id' => $dept, 'doctor_id' => 1, 'total_full_score' => 4, 'total_percent' => $pct];
    DB::table('audit_hait_opd_head')->insert([$a1(1, 1, 1, '2025-11-05', 80), $a1(2, 2, 1, '2026-01-10', 60), $a1(3, 2, 2, '2026-02-10', 90), $a1(4, null, 2, '2024-02-10', 50)]);
    DB::table('audit_hait_opd_detail')->insert([
        ['session_id' => 2, 'topic_id' => 1, 'raw_score' => 1, 'is_na' => 0],
        ['session_id' => 2, 'topic_id' => 2, 'raw_score' => 2, 'is_na' => 0],
        ['session_id' => 3, 'topic_id' => 1, 'raw_score' => 2, 'is_na' => 0],
        ['session_id' => 3, 'topic_id' => 2, 'raw_score' => null, 'is_na' => 1],
    ]);
    $icd = fn (int $id, int $round, int $dept, string $date) => ['session_id' => $id, 'hn' => "HN$id", 'vn' => "VN$id", 'pt_name' => 'ก',
        'visit_date' => $date, 'auditor_id' => 1, 'recorder_id' => 1, 'round_id' => $round, 'dept_id' => $dept, 'coder_id' => 1, 'scope' => 'OPD'];
    DB::table('audit_hait_icd_head')->insert([$icd(1, 1, 1, '2025-11-05'), $icd(2, 2, 1, '2026-01-10'), $icd(3, 2, 2, '2026-02-10')]);
    $code = fn (int $session, string $type, string $letter, string $doc = 'E119', ?string $audit = null) => ['session_id' => $session, 'code_type' => $type,
        'icd_type' => $type === 'PDX' ? '1' : ($type === 'PROC' ? 'P' : '2'), 'seq' => 1, 'doc_code' => $doc, 'audit_code' => $audit, 'assessment_code' => $letter, 'diagnosis_text' => 'x'];
    DB::table('audit_hait_icd_detail')->insert([
        $code(1, 'PDX', 'Y'), $code(1, 'SDX', 'A', 'E11.9', 'E118'),
        $code(2, 'PDX', 'A', 'e119', 'E11.8'), $code(2, 'SDX', 'G', 'I10', 'I10'), $code(2, 'PROC', 'C', '8901', '8902'),
        $code(3, 'PDX', 'Y'),
    ]);
});

it('ranks the A-H letters with their cumulative share and breaks them down by month', function () {
    signIn('staff');

    $res = $this->getJson('/api/v1/hait/reports/pareto?fy=2569&scope=opd')->assertOk();

    expect($res->json('data'))->toMatchArray(['by' => 'period', 'heads' => 3, 'codes' => 6, 'correct' => 2, 'errors' => 4, 'hidden' => 0])
        ->and(array_slice($res->json('data.items'), 0, 3))->toEqual([
            ['letter' => 'A', 'label' => 'รหัสผิดพลาด', 'count' => 2, 'pct_codes' => 33.33, 'pct_errors' => 50, 'cumulative' => 50],
            ['letter' => 'C', 'label' => 'รหัสด้อยคุณภาพ', 'count' => 1, 'pct_codes' => 16.67, 'pct_errors' => 25, 'cumulative' => 75],
            ['letter' => 'G', 'label' => 'ควรมีแต่ไม่ปรากฏ', 'count' => 1, 'pct_codes' => 16.67, 'pct_errors' => 25, 'cumulative' => 100],
        ])
        ->and($res->json('data.rows.0'))->toEqual(['key' => '2025-11', 'label' => 'พ.ย. 68', 'heads' => 1, 'codes' => 2, 'letters' => [1, 0, 0, 0, 0, 0, 0, 0], 'errors' => 1, 'rate' => 50]);
});

it('keeps the coder breakdown for admins and hides coders with few records', function () {
    signIn('staff');
    $this->getJson('/api/v1/hait/reports/pareto?fy=2569&scope=opd&by=coder')->assertForbidden();

    signIn('admin', 'boss');
    $res = $this->getJson('/api/v1/hait/reports/pareto?fy=2569&scope=opd&by=coder')->assertOk();
    expect($res->json('data.rows'))->toBe([])->and($res->json('data.hidden'))->toBe(1);
});

it('lists the code pairs the auditors corrected, by kind', function () {
    signIn('staff');

    $res = $this->getJson('/api/v1/hait/reports/pairs?fy=2569&scope=opd')->assertOk();
    expect($res->json('data'))->toMatchArray(['heads' => 3, 'codes' => 6, 'corrected' => 3])
        ->and($res->json('data.pairs'))->toEqual([
            ['doc' => 'E119', 'audit' => 'E118', 'count' => 2, 'cases' => 2, 'letters' => 'A', 'doc_title' => 'Type 2 DM without complications', 'audit_title' => 'Type 2 DM with complications'],
            ['doc' => '8901', 'audit' => '8902', 'count' => 1, 'cases' => 1, 'letters' => 'C', 'doc_title' => null, 'audit_title' => null],
        ]);

    expect($this->getJson('/api/v1/hait/reports/pairs?fy=2569&scope=opd&kind=dx')->json('data.pairs.*.doc'))->toBe(['E119'])
        ->and($this->getJson('/api/v1/hait/reports/pairs?fy=2569&scope=opd&kind=proc&round_id=2')->json('data.pairs.*.doc'))->toBe(['8901']);
});

it('scores each topic by clinic, and by doctor for admins only', function () {
    signIn('staff');

    $res = $this->getJson('/api/v1/hait/reports/items?fy=2569&scope=opd')->assertOk();
    expect($res->json('data'))->toMatchArray(['target' => 80, 'by' => 'dept', 'heads' => 3, 'overall' => 83.3, 'hidden' => 0])
        ->and($res->json('data.groups'))->toEqual([
            ['key' => '1', 'label' => 'อายุรกรรม', 'heads' => 2, 'cells' => [['n' => 1, 'pct' => 50], ['n' => 1, 'pct' => 100]], 'overall' => 75],
            ['key' => '2', 'label' => 'ศัลยกรรม', 'heads' => 1, 'cells' => [['n' => 1, 'pct' => 100], ['n' => 0, 'pct' => null]], 'overall' => 100],
        ])
        ->and($res->json('data.worst.*.name'))->toBe(['1. ประวัติ', '2. ตรวจร่างกาย']);

    $this->getJson('/api/v1/hait/reports/items?fy=2569&scope=opd&by=doctor')->assertForbidden();
    signIn('admin', 'boss');
    expect($this->getJson('/api/v1/hait/reports/items?fy=2569&scope=opd&by=doctor')->json('data'))->toMatchArray(['groups' => [], 'hidden' => 1]);
});

it('follows the quality by quarter and compares every round', function () {
    signIn('staff');

    $res = $this->getJson('/api/v1/hait/reports/trend?fy=2569&scope=opd&grain=quarter')->assertOk();

    expect($res->json('data.trend.*.label'))->toBe(['ไตรมาส 1/2569', 'ไตรมาส 2/2569', 'ไตรมาส 3/2569', 'ไตรมาส 4/2569'])
        ->and($res->json('data.trend.1'))->toMatchArray(['record_n' => 2, 'record' => 75, 'heads' => 2, 'codes' => 4, 'all' => 25, 'pdx' => 50, 'case' => 50])
        ->and($res->json('data.total'))->toEqual(['record_n' => 3, 'record' => 76.67, 'heads' => 3, 'codes' => 6, 'all' => 33.33])
        ->and(array_map(fn ($r) => [$r['label'], $r['record_n'], $r['record'], $r['heads'], $r['status']], $res->json('data.rounds')))->toEqual([
            ['ไม่ระบุรอบ', 1, 50, 0, null],
            ['OPD ไตรมาส 1', 1, 80, 1, 'closed'],
            ['OPD ไตรมาส 2', 2, 75, 2, 'open'],
        ]);
});
