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

    foreach (range(1, 13) as $id) {
        DB::table('audit_topic_master')->insert(['topic_id' => $id, 'topic_name' => "หัวข้อ $id", 'can_be_na' => false]);
    }
    $dept = DB::table('master_departments')->insertGetId(['code' => '01', 'name' => 'จิตเวช']);
    $this->wardA = DB::table('master_wards')->insertGetId(['name' => 'หอจิตเวชชาย', 'dept_id' => $dept]);
    $this->wardB = DB::table('master_wards')->insertGetId(['name' => 'หอจิตเวชหญิง', 'dept_id' => $dept]);
});

function psychHead(string $an, string $discharge, float $percent, int $ward, array $findings = []): int
{
    return DB::table('audit_psych_head')->insertGetId([
        'an' => $an, 'profession_id' => 1, 'ward_id' => $ward, 'discharge_date' => $discharge,
        'total_percent' => $percent, 'overall_findings' => json_encode($findings),
    ]);
}

function psychDetail(int $session, int $topic, int $raw, int $max): void
{
    DB::table('audit_psych_detail')->insert(['session_id' => $session, 'topic_id' => $topic, 'raw_score' => $raw, 'max_score' => $max]);
}

it('sums up every Psych audit for the dashboard', function () {
    signIn();
    $s1 = psychHead('A', '2026-11-10', 90, $this->wardA, ['sort_error', 'result_has_issue']);
    psychHead('A', '2026-12-01', 70, $this->wardA);
    $s3 = psychHead('B', '2025-05-01', 55, $this->wardB, ['result_no_issue']);
    $s4 = psychHead('C', '2025-11-02', 65, $this->wardA, ['no_identifier']);
    DB::table('audit_psych_opd_head')->insert([
        ['vn' => 'V1', 'visit_date' => '2026-12-05', 'total_percent' => 100],
        ['vn' => 'V2', 'visit_date' => '2026-10-01', 'total_percent' => 60],
    ]);
    psychDetail($s1, 1, 9, 9);
    psychDetail($s1, 2, 0, 0);
    psychDetail($s3, 1, 3, 9);
    psychDetail($s4, 1, 6, 9);

    $this->getJson('/api/v1/psych/dashboard')
        ->assertOk()
        ->assertJsonPath('data.fiscal_year', 2570)
        // AN A counts once, at the mean of its two audits (80%).
        ->assertJsonPath('data.ipd.total', 3)
        ->assertJsonPath('data.ipd.average', 66.67)
        ->assertJsonPath('data.ipd.passed', 1)
        ->assertJsonPath('data.ipd.improve', 2)
        ->assertJsonPath('data.ipd.pass_rate', 33.33)
        ->assertJsonPath('data.ipd.grades', [1, 0, 1, 1])
        ->assertJsonPath('data.opd.total', 2)
        ->assertJsonPath('data.opd.average', 80)
        ->assertJsonPath('data.opd.grades', [1, 0, 1, 0])
        ->assertJsonPath('data.trend.months', ['2025-05', '2025-11', '2026-10', '2026-11', '2026-12'])
        ->assertJsonPath('data.trend.ipd', [55, 65, null, 90, 70])
        ->assertJsonPath('data.trend.opd', [null, null, 60, null, 100])
        // Topic 1: the mean of 100%, 33.33% and 66.67%; topic 2 has no full score.
        ->assertJsonPath('data.topics', [['id' => 1, 'name' => 'หัวข้อ 1', 'percent' => 66.67]])
        ->assertJsonPath('data.wards', [['name' => 'หอจิตเวชชาย', 'cases' => 3], ['name' => 'หอจิตเวชหญิง', 'cases' => 1]])
        // "No issue" is not a defect.
        ->assertJsonPath('data.defects', ['sort_error' => 1, 'no_identifier' => 1, 'result_inadequate' => 0, 'other' => 1])
        ->assertJsonPath('data.comparison.fiscal_years', [2568, 2569, 2570])
        ->assertJsonCount(12, 'data.comparison.topics')
        ->assertJsonPath('data.comparison.topics.0.percents', [33.33, 66.67, 100])
        ->assertJsonPath('data.comparison.topics.1.percents', [null, null, null]);
});

it('keeps the trend to the latest six months', function () {
    signIn();
    foreach (range(1, 8) as $month) {
        psychHead("AN$month", sprintf('2026-%02d-15', $month), 50 + $month, $this->wardA);
    }

    $this->getJson('/api/v1/psych/dashboard')
        ->assertOk()
        ->assertJsonPath('data.trend.months', ['2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08']);
});

it('shows zeros when there are no audits', function () {
    signIn();

    $this->getJson('/api/v1/psych/dashboard')
        ->assertOk()
        ->assertJsonPath('data.ipd.total', 0)
        ->assertJsonPath('data.ipd.average', 0)
        ->assertJsonPath('data.trend.months', [])
        ->assertJsonPath('data.wards', []);
});

it('needs a signed-in user', function () {
    $this->getJson('/api/v1/psych/dashboard')->assertUnauthorized();
});
