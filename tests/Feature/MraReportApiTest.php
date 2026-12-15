<?php

use App\Domain\Shared\Clock;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    app()->instance(Clock::class, new class implements Clock
    {
        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable('2026-12-15 10:00:00');
        }
    });

    foreach (range(1, 11) as $id) {
        DB::table('audit_topic_master')->insert(['topic_id' => $id, 'topic_name' => "หัวข้อ $id", 'max_criteria' => 9, 'can_be_na' => $id >= 7]);
    }
    foreach (range(1, 10) as $id) {
        DB::table('audit_opd_topic_master')->insert(['topic_id' => $id, 'topic_name' => "$id. ข้อ OPD $id", 'max_criteria' => 7, 'can_be_na' => $id >= 5]);
    }
    $this->ward1 = DB::table('master_wards')->insertGetId(['name' => 'อายุรกรรมชาย']);
    $this->ward2 = DB::table('master_wards')->insertGetId(['name' => 'ศัลยกรรมหญิง']);
    $this->dept = DB::table('master_departments')->insertGetId(['code' => '01', 'name' => 'อายุรกรรม']);
    DB::table('master_nurses')->insert(['id' => 5, 'name' => 'พยาบาลหนึ่ง']);
    DB::table('master_coders')->insert(['id' => 70, 'name' => 'เวชสถิติหนึ่ง']);
});

/** One IPD audit with its topic rows; each row is [topic, raw, max] plus flags. */
function ipdCase(string $discharge, int $ward, int $auditor, float $score, array $rows = []): int
{
    $id = DB::table('audit_ipd_head')->insertGetId([
        'an' => 'AN'.$discharge, 'hn' => '000001', 'ward_id' => $ward, 'auditor_id' => $auditor, 'discharge_date' => $discharge,
        'audit_date' => $discharge, 'total_score' => $score, 'total_full_score' => 100, 'total_percent' => $score,
    ]);
    foreach ($rows as $row) {
        DB::table('audit_ipd_detail')->insert([
            'session_id' => $id, 'an' => 'AN'.$discharge, 'topic_id' => $row[0], 'raw_score' => $row[1], 'max_score' => $row[2],
            'is_na' => $row['na'] ?? false, 'is_missing' => $row['missing'] ?? false, 'is_no_record' => $row['no'] ?? false, 'remark' => $row['remark'] ?? null,
            ...array_combine(array_map(fn ($c) => "c$c", $row['c'] ?? []), array_fill(0, count($row['c'] ?? []), true)),
        ]);
    }

    return $id;
}

/** Two audits in fiscal year 2569 (one per quarter 1 and 2), one in 2568 and one in 2570. */
function seedIpd(): void
{
    ipdCase('2025-11-10', test()->ward1, 5, 90, [
        [1, 8, 9],
        [2, 0, 9, 'missing' => true],
        [3, 9, 9],
        [7, 0, 9],
        [8, 0, 0, 'na' => true],
    ]);
    ipdCase('2026-02-05', test()->ward2, 70, 70, [
        [1, 5, 9, 'no' => true],
        [2, 9, 9, 'remark' => '["[NA_C3]ขาดลายเซ็น"]'],
    ]);
    ipdCase('2024-12-01', test()->ward1, 5, 60);
    ipdCase('2026-10-02', test()->ward1, 5, 100);
}

it('keeps the reports behind sign-in and only for IPD and OPD', function () {
    $this->getJson('/api/v1/mra/reports/ipd/quarterly')->assertUnauthorized();
    signIn();
    $this->getJson('/api/v1/mra/reports/psych/quarterly')->assertNotFound();
});

it('offers the current fiscal year and the module units', function () {
    signIn();

    $this->getJson('/api/v1/mra/reports/ipd/options')
        ->assertOk()
        ->assertJsonPath('data.fiscal_year', 2570)
        ->assertJsonPath('data.units.*.name', ['ศัลยกรรมหญิง', 'อายุรกรรมชาย']);
    $this->getJson('/api/v1/mra/reports/opd/options')->assertJsonPath('data.units.*.name', ['อายุรกรรม']);
});

it('sums a fiscal year by quarter and each topic by quarter', function () {
    signIn();
    seedIpd();

    $data = $this->getJson('/api/v1/mra/reports/ipd/quarterly?fy=2569')->assertOk()->json('data');

    expect($data)->toMatchArray(['fiscal_year' => 2569, 'start' => '2025-10-01', 'end' => '2026-09-30'])
        ->and($data['quarters'][0])->toMatchArray(['quarter' => 1, 'cases' => 1, 'percent' => 90, 'passed' => 1])
        ->and($data['quarters'][1])->toMatchArray(['quarter' => 2, 'cases' => 1, 'percent' => 70, 'passed' => 0, 'failed' => 1])
        ->and($data['quarters'][2])->toMatchArray(['cases' => 0, 'percent' => null])
        ->and($data['year'])->toMatchArray(['cases' => 2, 'score' => 160, 'full_score' => 200, 'percent' => 80, 'pass_rate' => 50, 'min' => 70, 'max' => 90]);

    expect($data['topics'][0])->toMatchArray(['id' => 1, 'quarters' => [88.9, 55.6, null, null], 'score' => 13, 'full_score' => 18, 'percent' => 72.22, 'no_record' => 1, 'passed' => false])
        ->and($data['topics'][1])->toMatchArray(['quarters' => [0, 100, null, null], 'missing' => 1, 'passed' => false])
        ->and($data['topics'][2])->toMatchArray(['quarters' => [100, null, null, null], 'passed' => true])
        ->and($data['topics'][3])->toMatchArray(['quarters' => [null, null, null, null], 'percent' => null, 'passed' => null])
        ->and($data['topic_totals'])->toMatchArray(['score' => 31, 'full_score' => 54, 'missing' => 1, 'no_record' => 1, 'na' => 1]);
});

it('follows the percent by month and quarter against earlier fiscal years', function () {
    signIn();
    seedIpd();

    $data = $this->getJson('/api/v1/mra/reports/ipd/trend?fy=2569&compare=1')->assertOk()->json('data');

    expect(array_column($data['years'], 'fiscal_year'))->toBe([2568, 2569])
        ->and($data['years'][0]['months'][2])->toMatchArray(['cases' => 1, 'percent' => 60])
        ->and($data['years'][1]['months'][1])->toMatchArray(['cases' => 1, 'percent' => 90, 'pass_rate' => 100])
        ->and($data['years'][1]['months'][4])->toMatchArray(['cases' => 1, 'percent' => 70, 'pass_rate' => 0])
        ->and($data['years'][1]['months'][0])->toMatchArray(['cases' => 0, 'percent' => null])
        ->and($data['years'][1]['quarters'][1]['percent'])->toEqual(70)
        ->and($data['years'][1]['year']['percent'])->toEqual(80)
        ->and($data['delta'])->toEqual(20);

    expect($this->getJson('/api/v1/mra/reports/ipd/trend?fy=2569&compare=9')->json('data.years'))->toHaveCount(4);
});

it('scores each IPD topic, leaving out optional topics scored 0 without NA', function () {
    signIn();
    seedIpd();

    $data = $this->getJson('/api/v1/mra/reports/ipd/criteria?fy=2569')->assertOk()->json('data');
    $topics = collect($data['topics'])->keyBy('id');

    // Case 1: 8 + 0 + 9 of 27 (topic 7 left out, topic 8 NA); case 2: 5 + 9 of 18.
    expect($data)->toMatchArray(['cases' => 2, 'average' => 70.37, 'topics_passed' => 1, 'topics_failed' => 2])
        ->and($topics[1])->toMatchArray(['score' => 13, 'full_score' => 18, 'percent' => 72.22, 'all_na' => false])
        ->and($topics[3])->toMatchArray(['percent' => 100])
        ->and($topics[7])->toMatchArray(['full_score' => 0, 'percent' => null, 'all_na' => true])
        ->and($topics[8]['all_na'])->toBeTrue();
});

it('defaults the period to the current fiscal year and swaps reversed dates', function () {
    signIn();
    seedIpd();

    $this->getJson('/api/v1/mra/reports/ipd/criteria')
        ->assertJsonPath('data.start', '2026-10-01')
        ->assertJsonPath('data.end', '2027-09-30')
        ->assertJsonPath('data.cases', 0);
    $this->getJson('/api/v1/mra/reports/ipd/criteria?fy=2569&start=2026-03-01&end=2025-11-01')
        ->assertJsonPath('data.start', '2025-11-01')
        ->assertJsonPath('data.end', '2026-03-01')
        ->assertJsonPath('data.cases', 2);
});

it('rates missing, unrecorded and NA rows by topic, by auditor for admins only', function () {
    signIn('admin', 'boss');
    seedIpd();

    $data = $this->getJson('/api/v1/mra/reports/ipd/missing-no-na?fy=2569')->assertOk()->json('data');
    $topics = collect($data['topics'])->keyBy('id');

    expect($data['cases'])->toBe(2)
        ->and($topics->keys()->all())->toBe([1, 2, 3, 7, 8])
        ->and($topics[1])->toMatchArray(['rows' => 2, 'no_record' => 1, 'no_record_rate' => 50])
        ->and($topics[2])->toMatchArray(['missing' => 1, 'missing_rate' => 50, 'item_na_rows' => 1, 'item_na_tags' => 1])
        ->and($topics[8])->toMatchArray(['na' => 1, 'na_rate' => 100, 'can_be_na' => true])
        ->and($data['totals'])->toMatchArray(['rows' => 7, 'missing' => 1, 'no_record' => 1, 'na' => 1, 'na_rate' => 14.29])
        ->and(array_column($data['auditors'], 'name'))->toEqualCanonicalizing(['พยาบาลหนึ่ง', 'เวชสถิติหนึ่ง'])
        ->and(array_column($data['auditors'], 'flag'))->toBe(['few', 'few']);

    $this->getJson("/api/v1/mra/reports/ipd/missing-no-na?fy=2569&unit={$this->ward1}")->assertJsonPath('data.cases', 1);

    signIn('staff', 'staff');
    $this->getJson('/api/v1/mra/reports/ipd/missing-no-na?fy=2569')->assertJsonPath('data.auditors', null);
});

it('leaves imported OPD drafts out and strips the topic numbers', function () {
    signIn();
    $id = DB::table('audit_opd_head')->insertGetId([
        'vn' => '690105001', 'hn' => '000123', 'pt_name' => 'สมศรี', 'visit_date' => '2026-01-05', 'dept_id' => $this->dept,
        'auditor_id' => 70, 'total_score' => 35, 'total_full_score' => 70, 'total_percent' => 50,
    ]);
    DB::table('audit_opd_detail')->insert(['session_id' => $id, 'topic_id' => 1, 'raw_score' => 7, 'max_score' => 7]);
    DB::table('audit_opd_head')->insert([
        'vn' => '690106001', 'hn' => '000124', 'pt_name' => 'สมชาย', 'visit_date' => '2026-01-06', 'dept_id' => $this->dept,
        'batch_id' => 1, 'total_score' => 0, 'total_full_score' => 0, 'total_percent' => 0,
    ]);

    $this->getJson('/api/v1/mra/reports/opd/quarterly?fy=2569')
        ->assertJsonPath('data.quarters.1.cases', 1)
        ->assertJsonPath('data.topics.0.name', 'ข้อ OPD 1');
    $this->getJson('/api/v1/mra/reports/opd/criteria?fy=2569')
        ->assertJsonPath('data.cases', 1)
        ->assertJsonPath('data.topics_passed', 1);
    expect($this->getJson('/api/v1/mra/reports/opd/criteria?fy=2569')->json('data.average'))->toEqual(50);
});

/** Three IPD cases in fiscal year 2569 with remarks and ticked criteria, for the issue, item and unit reports. */
function seedIssues(): void
{
    ipdCase('2025-11-01', test()->ward1, 5, 90, [
        [1, 8, 9, 'c' => range(1, 8), 'remark' => '["ไม่ระบุ Dx","ลายมือ"]'],
        [2, 9, 9, 'c' => range(1, 9)],
    ]);
    ipdCase('2025-12-01', test()->ward1, 5, 70, [
        [1, 7, 9, 'c' => range(1, 7), 'remark' => '["ไม่ระบุ Dx","[NA_C9]"]'],
        [2, 5, 9, 'c' => [1, 2, 3, 4, 5], 'remark' => 'ไม่ลงชื่อ, -'],
    ]);
    ipdCase('2026-01-01', test()->ward2, 70, 60, [
        [1, 0, 9, 'missing' => true, 'remark' => '["ไม่ระบุ Dx"]'],
        [2, 0, 0, 'na' => true, 'remark' => '["ไม่ลงชื่อ"]'],
    ]);
}

it('ranks issues once per case, with the share and the vital few that reach 80%', function () {
    signIn();
    seedIssues();

    $data = $this->getJson('/api/v1/mra/reports/ipd/issues?fy=2569')->assertOk()->json('data');

    // NA rows and NA tags are not issues; "ไม่ระบุ Dx" is in 3 cases, the other two in 1 each.
    expect($data)->toMatchArray(['cases' => 3, 'defects' => 5, 'vital' => 2])
        ->and($data['items'][0])->toMatchArray(['topic' => 'หัวข้อ 1', 'issue' => 'ไม่ระบุ Dx', 'files' => 3, 'files_pct' => 100, 'share' => 60, 'cumulative' => 60, 'vital' => true])
        ->and(array_column($data['items'], 'issue'))->toBe(['ไม่ระบุ Dx', 'ลายมือ', 'ไม่ลงชื่อ'])
        ->and(array_column($data['items'], 'vital'))->toBe([true, true, false])
        ->and($data['topics'][0])->toMatchArray(['topic_id' => 1, 'files' => 3, 'issues' => 2, 'files_pct' => 100]);

    $byTopic = $this->getJson('/api/v1/mra/reports/ipd/issues?fy=2569&basis=topic')->json('data.items');
    expect($byTopic[0])->toMatchArray(['topic_id' => 1, 'issue' => '(ทุกประเด็นในหัวข้อนี้)', 'files' => 3]);

    $this->getJson("/api/v1/mra/reports/ipd/issues?fy=2569&unit={$this->ward2}")->assertJsonPath('data.defects', 1);
});

it('rates each criterion over the rows that checked it, and lists the weakest', function () {
    signIn();
    seedIssues();

    $data = $this->getJson('/api/v1/mra/reports/ipd/items?fy=2569')->assertOk()->json('data');
    $topic1 = collect($data['topics'][0]['cells'])->keyBy('item');

    expect($data['max_items'])->toBe(9)
        ->and($data['topics'][0]['active'])->toBe(3)
        // Criterion 1: met in 2 of 3 rows (the Missing row meets none).
        ->and($topic1[1])->toMatchArray(['eligible' => 3, 'passed' => 2, 'percent' => 66.7])
        // Criterion 9 was cut as NA in one row.
        ->and($topic1[9])->toMatchArray(['eligible' => 2, 'passed' => 0, 'percent' => 0])
        // Topic 2 is NA in the third case: only 2 rows.
        ->and($data['topics'][1]['cells'][0]['eligible'])->toBe(2)
        ->and($data['ranked'])->toBe(0)
        ->and($data['worst'])->toBe([]);
});

it('compares units with their weakest topic, sorted as asked', function () {
    signIn();
    seedIssues();

    $data = $this->getJson('/api/v1/mra/reports/ipd/units?fy=2569')->assertOk()->json('data');

    expect($data)->toMatchArray(['cases' => 3, 'percent' => 73.33, 'below_pass' => 1])
        ->and(array_column($data['units'], 'name'))->toBe(['อายุรกรรมชาย', 'ศัลยกรรมหญิง'])
        ->and($data['units'][0])->toMatchArray(['cases' => 2, 'percent' => 80, 'passed' => 1, 'pass_rate' => 50, 'missing' => 0])
        ->and($data['units'][0]['weakest'])->toBe(['topic' => 'หัวข้อ 2', 'percent' => 77.8])
        ->and($data['units'][1])->toMatchArray(['missing' => 1, 'heat' => [0, null, null, null, null, null, null, null, null, null, null]])
        ->and($data['topics'])->toHaveCount(11);

    expect($this->getJson('/api/v1/mra/reports/ipd/units?fy=2569&sort=pct_asc')->json('data.units.0.name'))->toBe('ศัลยกรรมหญิง');
});

it('leaves IPD rows never audited out of the reports (legacy counted them as 0%)', function () {
    signIn();
    seedIssues();
    $before = $this->getJson('/api/v1/mra/reports/ipd/units?fy=2569')->json('data');
    // An imported placeholder: no full score, no topic rows. A saved IPD audit always has a full score (topics 1-6 and 12 cannot be NA).
    DB::table('audit_ipd_head')->insert([
        'an' => 'AN-PLACEHOLDER', 'hn' => '1', 'ward_id' => 99, 'discharge_date' => '2026-01-05', 'audit_date' => '2026-01-05',
        'total_score' => 0, 'total_full_score' => 0, 'total_percent' => 0,
    ]);

    foreach (['pct_desc', 'pct_asc'] as $sort) {
        $units = $this->getJson("/api/v1/mra/reports/ipd/units?fy=2569&sort={$sort}")->json('data.units');
        expect(array_column($units, 'name'))->not->toContain('ไม่ระบุหอผู้ป่วย');
    }
    expect($this->getJson('/api/v1/mra/reports/ipd/units?fy=2569')->json('data'))->toEqual($before);
});

it('names cases without a clinic', function () {
    signIn();
    DB::table('audit_opd_head')->insert([
        'vn' => '690105001', 'hn' => '1', 'pt_name' => 'ก', 'visit_date' => '2026-01-05', 'total_score' => 7, 'total_full_score' => 7, 'total_percent' => 100,
    ]);

    $this->getJson('/api/v1/mra/reports/opd/units?fy=2569')->assertJsonPath('data.units.0.name', 'ไม่ระบุคลินิก/แผนก');
});

it('keeps the person-level reports for admins', function () {
    signIn();

    foreach (['doctors', 'auditors', 'trail'] as $report) {
        $this->getJson("/api/v1/mra/reports/ipd/$report")->assertForbidden();
    }
});

it('rates doctors with enough cases first, with their weakest topics', function () {
    signIn('admin');
    DB::table('master_doctors')->insert(['id' => 1, 'name' => 'นพ.หนึ่ง']);
    foreach ([90, 90, 90, 70, 60] as $i => $score) {
        $id = ipdCase('2026-01-0'.($i + 1), test()->ward1, 5, $score, [[1, 9, 9], [2, $i < 3 ? 9 : 3, 9], [3, 0, 9, 'missing' => true]]);
        DB::table('audit_ipd_head')->where('session_id', $id)->update(['doctor_id' => 1]);
    }
    ipdCase('2026-02-01', test()->ward1, 5, 100, [[1, 9, 9]]);

    $data = $this->getJson('/api/v1/mra/reports/ipd/doctors?fy=2569')->assertOk()->json('data');

    expect($data)->toMatchArray(['min_cases' => 5, 'cases' => 6, 'rated' => 1, 'below_pass' => 0])
        ->and($data['doctors'][0])->toMatchArray(['name' => 'นพ.หนึ่ง', 'cases' => 5, 'enough' => true, 'percent' => 80, 'passed' => 3, 'missing' => 5])
        ->and($data['doctors'][0]['weak'])->toBe([
            ['topic' => 'หัวข้อ 3', 'percent' => 0],
            ['topic' => 'หัวข้อ 2', 'percent' => 73.3],
            ['topic' => 'หัวข้อ 1', 'percent' => 100],
        ])
        ->and($data['doctors'][1])->toMatchArray(['name' => 'ไม่ระบุแพทย์', 'cases' => 1, 'enough' => false]);

    $sorted = $this->getJson('/api/v1/mra/reports/ipd/doctors?fy=2569&min=1&sort=pct_desc')->json('data.doctors.*.name');
    expect($sorted)->toBe(['ไม่ระบุแพทย์', 'นพ.หนึ่ง']);
});

it('compares the mean score each auditor gives with everyone, and flags a gap of 5 points', function () {
    signIn('admin');
    foreach (range(1, 5) as $day) {
        $nurse = ipdCase("2026-01-0$day", test()->ward1, 5, 95, [[1, 9, 9], [7, 0, 0, 'na' => true]]);
        DB::table('audit_ipd_head')->where('session_id', $nurse)->update(['audit_date' => "2026-01-1$day"]);
        ipdCase("2026-02-0$day", test()->ward1, 70, 75, [[1, 6, 9, 'no' => true]]);
    }
    ipdCase('2026-03-01', test()->ward1, 0, 85);

    $data = $this->getJson('/api/v1/mra/reports/opd/auditors?fy=2569')->assertOk()->json('data');
    expect($data['files'])->toBe(0);

    $data = $this->getJson('/api/v1/mra/reports/ipd/auditors?fy=2569')->assertOk()->json('data');
    $byName = collect($data['auditors'])->keyBy('name');

    expect($data)->toMatchArray(['files' => 11, 'mean' => 85, 'flagged' => 2])
        ->and($byName['พยาบาลหนึ่ง'])->toMatchArray([
            'files' => 5, 'enough' => true, 'average' => 95, 'delta' => 10, 'flag' => 'lenient', 'pass_rate' => 100,
            'na_rate' => 50, 'no_record_rate' => 0, 'lead_days' => 10, 'first' => '2026-01-11', 'last' => '2026-01-15',
        ])
        ->and($byName['เวชสถิติหนึ่ง'])->toMatchArray(['delta' => -10, 'flag' => 'strict', 'no_record_rate' => 100, 'lead_days' => 0])
        ->and($byName['(ไม่ระบุผู้ตรวจ)'])->toMatchArray(['files' => 1, 'enough' => false, 'flag' => null, 'na_rate' => null]);
});

it('lists the saves of the last 12 months, filtered, summed and in pages', function () {
    $admin = signIn('admin');
    $other = makeUser(['username' => 'editor', 'fullname' => 'ผู้แก้ไข']);
    $case = ipdCase('2026-01-05', test()->ward1, 5, 80);
    $log = fn (string $at, int $user, string $action, ?float $before, float $after, int $session) => DB::table('audit_logs')->insert([
        'session_id' => $session, 'module' => 'IPD', 'user_id' => $user, 'action' => $action, 'score_before' => $before, 'score_after' => $after, 'timestamp' => $at,
    ]);
    $log('2026-01-06 09:00:00', $admin->id, 'create', null, 70, $case);
    $log('2026-01-07 09:00:00', $other->id, 'update', 70, 80, $case);
    $log('2026-01-08 09:00:00', $other->id, 'update', 80, 80, $case);
    $log('2026-02-01 09:00:00', $other->id, 'update', 90, 85.5, 9999);
    $log('2025-11-01 09:00:00', $admin->id, 'create', null, 50, $case);
    DB::table('audit_logs')->insert(['session_id' => $case, 'module' => 'OPD', 'user_id' => $admin->id, 'action' => 'create', 'score_after' => 1, 'timestamp' => '2026-01-06 10:00:00']);

    $data = $this->getJson('/api/v1/mra/reports/ipd/trail')->assertOk()->json('data');

    expect($data)->toMatchArray([
        'start' => '2025-12-15', 'end' => '2026-12-15', 'total' => 4, 'creates' => 1, 'updates' => 3, 'changed' => 2,
        'average_change' => 4.83, 'largest_rise' => 10, 'largest_fall' => 4.5, 'page' => 1, 'pages' => 1,
    ])
        ->and(array_column($data['users'], 'name'))->toBe(['ผู้ทดสอบ tester', 'ผู้แก้ไข'])
        ->and($data['logs'][0])->toMatchArray(['user' => 'ผู้แก้ไข', 'case_key' => null, 'score_before' => 90, 'score_after' => 85.5, 'delta' => -4.5])
        ->and($data['logs'][3])->toMatchArray(['action' => 'create', 'case_key' => 'AN2026-01-05', 'unit' => 'อายุรกรรมชาย', 'score_before' => null, 'delta' => null]);

    $changed = $this->getJson("/api/v1/mra/reports/ipd/trail?changed=1&user={$other->id}&q=an2026")->json('data');
    expect($changed['total'])->toBe(1)->and($changed['logs'][0]['delta'])->toEqual(10);

    expect($this->getJson('/api/v1/mra/reports/ipd/trail?start=2025-10-01&end=2026-12-15&action=create')->json('data.total'))->toBe(2);
});

/** One OPD audit with its topic rows ([topic, raw, max] plus flags); `full` 0 makes it an imported draft. */
function opdCase(string $visit, array $head = [], array $rows = []): int
{
    static $n = 0;
    $n++;
    $id = DB::table('audit_opd_head')->insertGetId([
        'vn' => "VN$n", 'hn' => "HN$n", 'pt_name' => 'ก', 'visit_date' => $visit, 'dept_id' => test()->dept,
        'total_score' => 80, 'total_full_score' => 100, 'total_percent' => 80, ...$head,
    ]);
    foreach ($rows as $row) {
        DB::table('audit_opd_detail')->insert([
            'session_id' => $id, 'topic_id' => $row[0], 'raw_score' => $row[1], 'max_score' => $row[2], 'is_na' => $row['na'] ?? false,
        ]);
    }

    return $id;
}

it('counts the four overall OPD findings per clinic and quarter, and per doctor for admins', function () {
    signIn();
    DB::table('master_doctors')->insert(['id' => 1, 'name' => 'นพ.หนึ่ง']);
    opdCase('2025-11-01', ['overall_findings' => '["handwriting","no_time"]', 'doctor_id' => 1]);
    opdCase('2026-01-10', ['overall_findings' => '["no_icd10","something_else"]']);
    opdCase('2026-01-11', ['overall_findings' => null, 'dept_id' => null]);
    opdCase('2026-01-12', ['overall_findings' => '["handwriting"]', 'total_full_score' => 0]);

    $data = $this->getJson('/api/v1/mra/reports/opd/findings?fy=2569')->assertOk()->json('data');

    expect($data['overall'])->toMatchArray([
        'cases' => 3, 'any' => 2, 'any_rate' => 66.7,
        'counts' => ['handwriting' => 1, 'no_time' => 1, 'no_signature' => 0, 'no_icd10' => 1],
    ])
        ->and($data['overall']['rates']['handwriting'])->toEqual(33.3)
        ->and(array_column($data['units'], 'name'))->toBe(['อายุรกรรม', 'ไม่ระบุคลินิก/แผนก'])
        ->and(array_column($data['quarters'], 'name'))->toBe(['2569-Q1', '2569-Q2'])
        ->and($data['doctors'])->toBeNull();

    signIn('admin', 'boss');
    $doctors = $this->getJson('/api/v1/mra/reports/opd/findings?fy=2569')->json('data.doctors');
    expect(array_column($doctors, 'name'))->toBe(['ไม่ระบุแพทย์', 'นพ.หนึ่ง'])
        ->and($doctors[1]['enough'])->toBeFalse();
});

it('compares OPD files by follow-ups documented, and history with follow-up scores', function () {
    signIn();
    opdCase('2026-01-05', ['total_percent' => 90], [[2, 8, 10], [4, 9, 10], [5, 0, 0, 'na' => true], [6, 0, 0, 'na' => true], [7, 0, 0, 'na' => true]]);
    opdCase('2026-01-06', ['total_percent' => 70], [[2, 10, 10], [4, 5, 10], [5, 6, 10], [6, 0, 0, 'na' => true], [7, 0, 0, 'na' => true]]);
    opdCase('2026-01-07', ['total_percent' => 60], [[2, 10, 10], [5, 4, 10], [6, 4, 10], [7, 4, 10]]);
    opdCase('2026-01-08');

    $data = $this->getJson('/api/v1/mra/reports/opd/visit-type?fy=2569')->assertOk()->json('data');

    expect($data)->toMatchArray(['cases' => 3, 'with_follow_up' => 2, 'history' => 93.3, 'follow_up' => 45.0, 'gap' => -48.3])
        ->and(array_column($data['groups'], 'cases'))->toBe([1, 1, 0, 1])
        ->and($data['groups'][0])->toMatchArray(['average' => 90, 'history' => 80, 'treatment' => 90, 'follow_up' => null])
        ->and($data['groups'][3])->toMatchArray(['average' => 60, 'follow_up' => 40, 'treatment' => null])
        ->and($data['units'][0])->toMatchArray([
            'name' => 'อายุรกรรม', 'cases' => 3, 'with_follow_up' => 2, 'follow_up_rate' => 66.7, 'history' => 93.3, 'follow_up' => 45, 'gap' => -48.3,
        ]);
});

it('lists the imported OPD visits still waiting for an audit, oldest first, with their age', function () {
    signIn();
    opdCase('2026-01-05', ['batch_id' => 3, 'created_at' => '2026-12-01 08:00:00']);
    opdCase('2026-01-06', ['batch_id' => 3, 'total_full_score' => 0, 'created_at' => '2026-12-10 08:00:00']);
    opdCase('2026-01-07', ['batch_id' => 3, 'total_full_score' => 0, 'created_at' => '2026-10-01 08:00:00']);
    opdCase('2026-01-08', ['total_full_score' => 0, 'dept_id' => null, 'created_at' => '2026-12-15 07:00:00']);
    opdCase('2026-01-09', ['created_at' => '2026-12-15 07:00:00']);

    $data = $this->getJson('/api/v1/mra/reports/opd/backlog?fy=2569')->assertOk()->json('data');

    expect($data)->toMatchArray(['pending' => 3, 'imported' => 3, 'imported_done' => 1, 'oldest_days' => 75])
        ->and(array_column($data['ages'], 'count'))->toBe([2, 0, 0, 1])
        ->and($data['batches'])->toBe([
            ['name' => 'ชุด #3', 'imported_at' => null, 'total' => 3, 'pending' => 2, 'done' => 1],
            ['name' => '(ไม่ได้มาจากการนำเข้า)', 'imported_at' => null, 'total' => 1, 'pending' => 1, 'done' => 0],
        ])
        ->and($data['units'])->toBe([['name' => 'อายุรกรรม', 'pending' => 2], ['name' => 'ไม่ระบุคลินิก/แผนก', 'pending' => 1]])
        ->and(array_column($data['items'], 'age_days'))->toBe([75, 5, 0])
        ->and($data['items'][0])->toMatchArray(['visit_date' => '2026-01-07', 'doctor' => 'ไม่ระบุแพทย์', 'batch' => '#3']);
});

it('lists each IPD record and topic with the issues in its remark, newest first, in pages', function () {
    signIn();
    $older = ipdCase('2025-11-10', $this->ward1, 5, 90, [
        [1, 8, 9, 'remark' => '["ไม่ระบุ Problem list","ไม่ระบุ Problem list"]'],
        [2, 9, 9, 'remark' => 'ขาดลายเซ็น, -, ปกติ'],
        [3, 9, 9, 'remark' => '[]'],
        [7, 0, 0, 'na' => true, 'remark' => '["ไม่มีการผ่าตัด"]'],
    ]);
    DB::table('audit_ipd_head')->where('session_id', $older)->update(['pt_name' => 'นายหนึ่ง']);
    ipdCase('2026-02-05', $this->ward2, 70, 70, [[2, 5, 9, 'remark' => '["[NA_C3]ไม่ลงเวลา"]']]);
    ipdCase('2024-12-01', $this->ward1, 5, 60, [[1, 0, 9, 'remark' => '["ปีก่อน"]']]);

    $data = $this->getJson('/api/v1/mra/reports/ipd/defects?fy=2569')->assertOk()->json('data');

    expect($data)->toMatchArray(['files' => 2, 'files_with_defects' => 2, 'total' => 3, 'page' => 1, 'per_page' => 25, 'pages' => 1])
        ->and($data['rows'])->toBe([
            ['id' => $older + 1, 'an' => 'AN2026-02-05', 'patient_name' => null, 'discharge_date' => '2026-02-05', 'topic' => 'หัวข้อ 2', 'issues' => ['ไม่ลงเวลา']],
            ['id' => $older, 'an' => 'AN2025-11-10', 'patient_name' => 'นายหนึ่ง', 'discharge_date' => '2025-11-10', 'topic' => 'หัวข้อ 1', 'issues' => ['ไม่ระบุ Problem list']],
            ['id' => $older, 'an' => 'AN2025-11-10', 'patient_name' => 'นายหนึ่ง', 'discharge_date' => '2025-11-10', 'topic' => 'หัวข้อ 2', 'issues' => ['ขาดลายเซ็น']],
        ]);

    $all = $this->getJson('/api/v1/mra/reports/ipd/defects?start=2024-10-01&end=2026-09-30&per_page=all&page=4')->json('data');
    expect($all)->toMatchArray(['total' => 4, 'per_page' => null, 'pages' => 1, 'page' => 1])->and($all['rows'])->toHaveCount(4);
    $this->getJson('/api/v1/mra/reports/ipd/defects?fy=2569&per_page=7&page=9')->assertJsonPath('data.per_page', 25)->assertJsonPath('data.page', 1);
    $this->getJson('/api/v1/mra/reports/opd/defects')->assertNotFound();
});

it('compares departments over IPD and OPD and wards over IPD, by the stored case percents', function () {
    signIn();
    $surgery = DB::table('master_departments')->insertGetId(['code' => '02', 'name' => 'ศัลยกรรม']);
    $a = ipdCase('2025-11-10', $this->ward1, 5, 90);
    $b = ipdCase('2025-11-11', $this->ward1, 5, 75.55);
    $c = ipdCase('2025-11-12', $this->ward2, 5, 60);
    DB::table('audit_ipd_head')->whereIn('session_id', [$a, $b])->update(['dept_id' => $this->dept]);
    DB::table('audit_ipd_head')->where('session_id', $a)->update(['pt_name' => 'นางสอง', 'hn' => 'HN-9']);
    DB::table('audit_ipd_head')->insert(['an' => 'AN-empty', 'ward_id' => $this->ward2, 'discharge_date' => '2025-12-01', 'total_score' => 0, 'total_full_score' => 0, 'total_percent' => 0]);
    opdCase('2025-12-01', ['total_percent' => 85]);
    opdCase('2025-12-02', ['dept_id' => $surgery, 'total_percent' => 95.5]);
    opdCase('2025-12-03', ['dept_id' => $surgery, 'total_percent' => 0, 'total_full_score' => 0]);

    $data = $this->getJson('/api/v1/mra/reports/departments?fy=2569')->assertOk()->json('data');

    expect($data['source'])->toBe('all')
        ->and($data['departments'])->toBe([
            ['name' => 'ศัลยกรรม', 'cases' => 1, 'passed' => 1, 'pass_rate' => 100, 'average' => 95.5],
            ['name' => 'อายุรกรรม', 'cases' => 3, 'passed' => 2, 'pass_rate' => 66.67, 'average' => 83.52],
            ['name' => 'ไม่ระบุแผนก', 'cases' => 1, 'passed' => 0, 'pass_rate' => 0, 'average' => 60],
        ])
        ->and($data['summary'])->toBe(['groups' => 3, 'cases' => 5, 'passed' => 3, 'average' => 81.21])
        ->and($data['wards'])->toBe([
            ['name' => 'อายุรกรรมชาย', 'cases' => 2, 'passed' => 1, 'pass_rate' => 50, 'average' => 82.78, 'share' => 66.67],
            ['name' => 'ศัลยกรรมหญิง', 'cases' => 1, 'passed' => 0, 'pass_rate' => 0, 'average' => 60, 'share' => 33.33],
        ])
        ->and($data['ward_summary'])->toBe(['groups' => 2, 'cases' => 3, 'passed' => 1, 'average' => 75.19]);

    $opd = $this->getJson('/api/v1/mra/reports/departments?fy=2569&source=opd')->json('data');
    expect($opd['summary']['cases'])->toBe(2)->and($opd['wards'])->toBeNull()->and($opd['ward_summary'])->toBeNull();

    $search = $this->getJson('/api/v1/mra/reports/departments?fy=2569&source=nope&q='.urlencode('นางสอง'))->json('data');
    expect($search['source'])->toBe('all')->and(array_column($search['departments'], 'cases'))->toBe([1]);
    $this->getJson('/api/v1/mra/reports/departments?fy=2569&q=hn-9')->assertJsonPath('data.summary.cases', 1);
});

it('counts the days from discharge or visit to the audit, longest first, in the four legacy ranges', function () {
    signIn();
    $long = ipdCase('2025-11-10', $this->ward1, 5, 90);
    DB::table('audit_ipd_head')->where('session_id', $long)->update(['audit_date' => '2026-01-20', 'pt_name' => 'นาย ก']);
    $quick = ipdCase('2026-02-05', $this->ward2, 70, 70);
    DB::table('audit_ipd_head')->where('session_id', $quick)->update(['audit_date' => '2026-02-12']);
    $mid = ipdCase('2026-03-01', $this->ward1, 5, 80);
    DB::table('audit_ipd_head')->where('session_id', $mid)->update(['audit_date' => '2026-03-31']);
    $undated = ipdCase('2026-03-02', $this->ward1, 5, 80);
    DB::table('audit_ipd_head')->where('session_id', $undated)->update(['audit_date' => null]);
    ipdCase('2024-12-01', $this->ward1, 5, 60);

    $data = $this->getJson('/api/v1/mra/reports/ipd/lead-time?fy=2569')->assertOk()->json('data');

    expect($data['summary'])->toBe(['cases' => 3, 'average' => 36, 'min' => 7, 'max' => 71])
        ->and(array_column($data['ranges'], 'cases'))->toBe([1, 0, 1, 1])
        ->and($data['rows'][0])->toBe(['id' => $long, 'key' => 'AN2025-11-10', 'hn' => '000001', 'patient_name' => 'นาย ก', 'unit' => 'อายุรกรรมชาย', 'date' => '2025-11-10', 'audit_date' => '2026-01-20', 'days' => 71])
        ->and(array_column($data['rows'], 'days'))->toBe([71, 30, 7]);

    opdCase('2026-01-05', ['audit_date' => '2026-01-13']);
    opdCase('2026-01-06', ['audit_date' => null, 'total_full_score' => 0]);
    $opd = $this->getJson('/api/v1/mra/reports/opd/lead-time?fy=2569')->assertOk()->json('data');
    expect($opd['summary'])->toBe(['cases' => 1, 'average' => 8, 'min' => 8, 'max' => 8])
        ->and($opd['rows'][0]['unit'])->toBe('อายุรกรรม');

    expect($this->getJson('/api/v1/mra/reports/opd/lead-time?fy=2560')->json('data.summary'))->toBe(['cases' => 0, 'average' => null, 'min' => null, 'max' => null]);
});
