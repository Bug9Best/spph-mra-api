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
    DB::table('hait_settings')->insert([
        ['setting_key' => 'hait_enabled', 'setting_value' => '1'],
        ['setting_key' => 'icd_accuracy_target', 'setting_value' => '90'],
    ]);
    DB::table('master_departments')->insert([['id' => 1, 'code' => 'MED', 'name' => 'อายุรกรรม'], ['id' => 2, 'code' => 'SUR', 'name' => 'ศัลยกรรม']]);
    DB::table('hait_rounds')->insert([
        ['id' => 1, 'name' => 'OPD ไตรมาส 1', 'scope' => 'OPD', 'status' => 'closed', 'period_start' => '2025-10-01', 'period_end' => '2025-12-31', 'target_n' => 4],
        ['id' => 2, 'name' => 'OPD ไตรมาส 2', 'scope' => 'OPD', 'status' => 'open', 'period_start' => '2026-01-01', 'period_end' => '2026-03-31', 'target_n' => 2],
    ]);
    DB::table('hait_topic_master')->insert([
        ['scope' => 'OPD', 'topic_id' => 1, 'code' => 'T1', 'name' => '1. ประวัติ', 'max_score' => 2, 'display_order' => 1],
        ['scope' => 'OPD', 'topic_id' => 2, 'code' => 'T2', 'name' => '2. ตรวจร่างกาย', 'max_score' => 2, 'display_order' => 2],
    ]);
    $a1 = fn (int $id, int $round, int $dept, string $date, float $pct) => ['session_id' => $id, 'hn' => "HN$id", 'vn' => "VN$id", 'pt_name' => 'ก',
        'visit_date' => $date, 'auditor_id' => 1, 'round_id' => $round, 'dept_id' => $dept, 'total_full_score' => 4, 'total_percent' => $pct];
    DB::table('audit_hait_opd_head')->insert([$a1(1, 1, 1, '2025-11-05', 80), $a1(2, 2, 1, '2026-01-10', 60), $a1(3, 2, 2, '2026-02-10', 90)]);
    DB::table('audit_hait_opd_detail')->insert([
        ['session_id' => 2, 'topic_id' => 1, 'raw_score' => 1, 'is_na' => 0],
        ['session_id' => 2, 'topic_id' => 2, 'raw_score' => 2, 'is_na' => 0],
        ['session_id' => 3, 'topic_id' => 1, 'raw_score' => 2, 'is_na' => 0],
        ['session_id' => 3, 'topic_id' => 2, 'raw_score' => null, 'is_na' => 1],
    ]);
    $icd = fn (int $id, int $round, int $dept, string $date, int $codes, int $ok) => ['session_id' => $id, 'hn' => "HN$id", 'vn' => "VN$id", 'pt_name' => 'ก',
        'visit_date' => $date, 'auditor_id' => 1, 'recorder_id' => 1, 'round_id' => $round, 'dept_id' => $dept, 'scope' => 'OPD',
        'total_codes' => $codes, 'correct_codes' => $ok, 'accuracy_percent' => round($ok / $codes * 100, 2)];
    DB::table('audit_hait_icd_head')->insert([$icd(1, 1, 1, '2025-11-05', 2, 2), $icd(2, 2, 1, '2026-01-10', 3, 1), $icd(3, 2, 2, '2026-02-10', 1, 1)]);
    $code = fn (int $session, string $type, string $letter) => ['session_id' => $session, 'code_type' => $type, 'icd_type' => $type === 'PDX' ? '1' : '2',
        'seq' => 1, 'doc_code' => 'E119', 'audit_code' => null, 'assessment_code' => $letter, 'diagnosis_text' => 'x'];
    DB::table('audit_hait_icd_detail')->insert([
        $code(1, 'PDX', 'Y'), $code(1, 'SDX', 'Y'),
        $code(2, 'PDX', 'A'), $code(2, 'SDX', 'G'), $code(2, 'SDX', 'Y'),
        $code(3, 'PDX', 'Y'),
    ]);
});

it('gives the three ICD accuracy figures overall, by month and by clinic', function () {
    signIn('staff');

    $res = $this->getJson('/api/v1/hait/reports/accuracy?fy=2569&scope=opd')->assertOk();

    expect($res->json('data.target'))->toEqual(90)
        ->and($res->json('data.total'))->toMatchArray(['heads' => 3, 'codes' => 6, 'correct' => 4, 'pdx' => 3, 'pdx_correct' => 2, 'full' => 2, 'all_pct' => 66.67, 'pdx_pct' => 66.67, 'case_pct' => 66.67])
        ->and(count($res->json('data.trend')))->toBe(12)
        ->and($res->json('data.trend.1'))->toMatchArray(['ym' => '2025-11', 'heads' => 1, 'all_pct' => 100])
        ->and($res->json('data.trend.0.all_pct'))->toBeNull()
        ->and(array_map(fn ($r) => [$r['label'], $r['heads'], $r['codes'], $r['all_pct']], $res->json('data.rows')))
        ->toBe([['อายุรกรรม', 2, 5, 60], ['ศัลยกรรม', 1, 1, 100]]);
});

it('compares clinics with the rule-check findings of the period', function () {
    signIn('staff');
    DB::table('hait_dx_batches')->insert(['id' => 1, 'name' => 'ชุด 1', 'scope' => 'OPD', 'period_start' => '2026-01-01', 'period_end' => '2026-03-31']);
    DB::table('hait_rule_runs')->insert(['id' => 5, 'batch_id' => 1]);
    DB::table('hait_rule_dept_results')->insert([
        ['run_id' => 5, 'rule_id' => 1, 'dept' => 'อายุรกรรม', 'cases_found' => 1, 'cases_total' => 10],
        ['run_id' => 5, 'rule_id' => 2, 'dept' => 'อายุรกรรม', 'cases_found' => 1, 'cases_total' => 10],
    ]);

    $res = $this->getJson('/api/v1/hait/reports/clinic-compare?fy=2569&scope=opd&sort=record')->assertOk();

    expect($res->json('data'))->toMatchArray(['record_target' => 80, 'icd_target' => 90, 'min_n' => 3, 'by' => 'dept', 'show_rule' => true, 'rule_note' => null])
        ->and($res->json('data.total'))->toMatchArray(['record_n' => 3, 'record' => 76.67, 'codes' => 6, 'correct' => 4, 'all' => 66.67])
        ->and($res->json('data.rows.0'))->toMatchArray([
            'label' => 'อายุรกรรม', 'record_n' => 2, 'record' => 70, 'heads' => 2, 'codes' => 5, 'pdx' => 50, 'all' => 60,
            'top' => 'A', 'top_n' => 1, 'rule' => ['pct' => 20, 'found' => 2, 'total' => 10],
        ])
        ->and($res->json('data.rows.1'))->toMatchArray(['label' => 'ศัลยกรรม', 'record' => 90, 'top' => null, 'rule' => null]);

    $res = $this->getJson('/api/v1/hait/reports/clinic-compare?fy=2569&scope=opd&sort=icd&round_id=1')->assertOk();
    expect($res->json('data.rows.*.label'))->toBe(['อายุรกรรม'])
        ->and($res->json('data.show_rule'))->toBeFalse()
        ->and($res->json('data.rule_note'))->toContain('ไม่มีผลตรวจกฎอัตโนมัติ');
});

it('opens the summary on the round with a note and saves its problem, cause and solution', function () {
    signIn('staff');
    DB::table('hait_report_notes')->insert(['scope' => 'OPD', 'round_id' => 1, 'period_start' => '2025-10-01', 'period_end' => '2025-12-31', 'problem' => 'เดิม']);

    $res = $this->getJson('/api/v1/hait/reports/summary?fy=2569&scope=opd')->assertOk();
    expect($res->json('data'))->toMatchArray(['round_id' => 1, 'round_name' => 'OPD ไตรมาส 1'])
        ->and($res->json('data.note.problem'))->toBe('เดิม');

    $res = $this->getJson('/api/v1/hait/reports/summary?fy=2569&scope=opd&round_id=2')->assertOk();
    expect($res->json('data.record'))->toEqual(['n' => 2, 'mean' => 75])
        ->and($res->json('data.topics'))->toEqual([['name' => '1. ประวัติ', 'max' => 2, 'n' => 2, 'pct' => 75], ['name' => '2. ตรวจร่างกาย', 'max' => 2, 'n' => 1, 'pct' => 100]])
        ->and($res->json('data.icd'))->toMatchArray(['heads' => 2, 'codes' => 4, 'correct_pct' => 50, 'wrong_pct' => 50])
        ->and($res->json('data.icd.letters.0'))->toEqual(['letter' => 'A', 'label' => 'ให้รหัสผิดพลาด', 'count' => 1, 'pct' => 25])
        ->and($res->json('data.note'))->toBeNull();

    $this->putJson('/api/v1/hait/reports/summary/note', ['scope' => 'OPD', 'round_id' => 2, 'start' => '2025-10-01', 'end' => '2026-09-30', 'problem' => ' รหัส G ', 'cause' => 'ไม่ทบทวน', 'solution' => null])
        ->assertNoContent();
    $note = DB::table('hait_report_notes')->where('round_id', 2)->first();
    expect([$note->period_start, $note->period_end, $note->problem, $note->solution])->toBe(['2026-01-01', '2026-03-31', 'รหัส G', '']);
    expect($this->getJson('/api/v1/hait/reports/summary?fy=2569&scope=opd&round_id=2')->json('data.note'))
        ->toMatchArray(['problem' => 'รหัส G', 'cause' => 'ไม่ทบทวน', 'updated_by' => 'ผู้ทดสอบ tester']);

    // round 0: every round, the note goes with the period
    $res = $this->getJson('/api/v1/hait/reports/summary?fy=2569&scope=opd&round_id=0')->assertOk();
    expect($res->json('data'))->toMatchArray(['round_id' => null, 'round_name' => 'ทุกรอบ', 'note' => null]);
    $this->putJson('/api/v1/hait/reports/summary/note', ['scope' => 'OPD', 'round_id' => 0, 'start' => '2025-10-01', 'end' => '2026-09-30', 'problem' => 'ทั้งปี'])->assertNoContent();
    expect($this->getJson('/api/v1/hait/reports/summary?fy=2569&scope=opd&round_id=0')->json('data.note.problem'))->toBe('ทั้งปี');

    $this->putJson('/api/v1/hait/reports/summary/note', ['scope' => 'OPD', 'end' => '2026-09-30'])->assertUnprocessable()->assertJsonValidationErrors(['start']);
});

it('sums up the newest round against the targets for the executive summary', function () {
    signIn('staff');
    DB::table('hait_actions')->insert([
        ['scope' => 'OPD', 'source' => 'ICD', 'problem' => 'ก', 'action' => 'ข', 'status' => 'open', 'due_date' => '2026-10-01'],
        ['scope' => 'OPD', 'source' => 'ICD', 'problem' => 'ก', 'action' => 'ข', 'status' => 'doing', 'due_date' => '2026-12-01'],
        ['scope' => 'IPD', 'source' => 'ICD', 'problem' => 'ก', 'action' => 'ข', 'status' => 'open', 'due_date' => '2026-01-01'],
    ]);

    $res = $this->getJson('/api/v1/hait/reports/exec-summary?scope=opd')->assertOk();

    expect($res->json('data'))->toMatchArray(['round_id' => 2, 'previous' => ['id' => 1, 'name' => 'OPD ไตรมาส 1']])
        ->and($res->json('data.rounds.*.id'))->toBe([2, 1])
        ->and($res->json('data.record'))->toEqual(['value' => 75, 'previous' => 80, 'target' => 80, 'light' => 'amber', 'n' => 2])
        ->and($res->json('data.icd'))->toEqual(['value' => 50, 'previous' => 100, 'target' => 90, 'light' => 'red', 'correct' => 2, 'codes' => 4])
        ->and($res->json('data.pdx'))->toMatchArray(['value' => 50, 'correct' => 1, 'codes' => 2])
        ->and($res->json('data.trend'))->toEqual([['name' => 'OPD ไตรมาส 1', 'record' => 80, 'icd' => 100], ['name' => 'OPD ไตรมาส 2', 'record' => 75, 'icd' => 50]])
        ->and(array_column($res->json('data.problems'), 'title'))->toBe(['ความผิดพลาดชนิด A (รหัสผิดพลาด)', 'คะแนนต่ำ: ประวัติ', 'คะแนนต่ำ: ตรวจร่างกาย'])
        ->and($res->json('data.problems.1.problem'))->toBe('คะแนนหัวข้อ "ประวัติ" ต่ำ เฉลี่ย 75.0%')
        ->and($res->json('data.actions'))->toBe(['open' => 1, 'doing' => 1, 'overdue' => 1])
        ->and($res->json('data.sampling'))->toBe(['target_n' => 2, 'drawn' => 0, 'audited' => 0]);

    expect($this->getJson('/api/v1/hait/reports/exec-summary?scope=ipd')->json('data'))->toMatchArray(['round_id' => null, 'round' => null]);
});
