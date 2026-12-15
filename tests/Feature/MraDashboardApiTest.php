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
    $dept = DB::table('master_departments')->insertGetId(['code' => '01', 'name' => 'อายุรกรรม']);
    $this->wardA = DB::table('master_wards')->insertGetId(['name' => 'หอชาย', 'dept_id' => $dept]);
    $this->wardB = DB::table('master_wards')->insertGetId(['name' => 'หอหญิง', 'dept_id' => $dept]);
});

function homeIpd(string $an, ?string $discharge, float $percent, int $ward, array $findings = [], float $full = 100): int
{
    return DB::table('audit_ipd_head')->insertGetId([
        'an' => $an, 'hn' => '1', 'ward_id' => $ward, 'discharge_date' => $discharge, 'total_score' => $percent,
        'total_full_score' => $full, 'total_percent' => $percent, 'overall_findings' => $findings ? json_encode($findings) : null,
    ]);
}

function homeOpd(string $vn, string $visit, float $percent, float $full = 100): void
{
    DB::table('audit_opd_head')->insert([
        'vn' => $vn, 'hn' => '1', 'pt_name' => 'ก', 'visit_date' => $visit, 'total_score' => $percent, 'total_full_score' => $full, 'total_percent' => $percent,
    ]);
}

function homeDetail(int $session, int $topic, int $raw, int $max): void
{
    DB::table('audit_ipd_detail')->insert(['session_id' => $session, 'an' => 'x', 'topic_id' => $topic, 'raw_score' => $raw, 'max_score' => $max]);
}

it('sums up the current fiscal year by default, one count per audit', function () {
    signIn();
    $s1 = homeIpd('A1', '2026-11-10', 90, $this->wardA, ['sort_error', 'result_has_issue', 'result_inadequate', 'late']);
    $s2 = homeIpd('A2', '2026-12-01', 75, $this->wardA, ['result_no_issue']);
    homeIpd('A3', '2026-10-05', 55, $this->wardB, ['no_identifier']);
    $old = homeIpd('A4', '2025-05-01', 65, $this->wardB);
    // Imported, never scored: left out (legacy counted 0%).
    homeIpd('A5', '2026-11-11', 0, $this->wardB, [], 0);
    homeOpd('V1', '2026-12-05', 100);
    homeOpd('V2', '2026-11-01', 60);
    homeOpd('V3', '2026-11-02', 0, 0);
    homeOpd('V4', '2025-01-01', 10);
    homeDetail($s1, 1, 9, 9);
    homeDetail($s1, 2, 0, 0);
    homeDetail($s2, 1, 3, 9);
    homeDetail($old, 1, 6, 9);

    $this->getJson('/api/v1/mra/dashboard')
        ->assertOk()
        ->assertJsonPath('data.fiscal_year', 2570)
        ->assertJsonPath('data.selected', 2570)
        ->assertJsonPath('data.ipd.total', 3)
        ->assertJsonPath('data.ipd.average', 73.33)
        ->assertJsonPath('data.ipd.passed', 1)
        ->assertJsonPath('data.ipd.improve', 2)
        ->assertJsonPath('data.ipd.pass_rate', 33.33)
        ->assertJsonPath('data.ipd.grades', [1, 1, 0, 1])
        ->assertJsonPath('data.opd.total', 2)
        ->assertJsonPath('data.opd.average', 80)
        ->assertJsonPath('data.opd.grades', [1, 0, 1, 0])
        // The mean of the two averages, rounded as legacy rounded it: (73.33 + 80) / 2 is 76.66499... as a float.
        ->assertJsonPath('data.average', 76.66)
        // Months with an IPD audit; OPD is empty for a month it has none.
        ->assertJsonPath('data.trend.months', ['2026-10', '2026-11', '2026-12'])
        ->assertJsonPath('data.trend.ipd', [55, 90, 75])
        ->assertJsonPath('data.trend.opd', [null, 60, 100])
        // Topic 1 this year: the mean of 100% and 33.33%; topic 2 has no full score.
        ->assertJsonPath('data.topics', [['id' => 1, 'name' => 'หัวข้อ 1', 'percent' => 66.67]])
        ->assertJsonPath('data.wards', [['name' => 'หอชาย', 'cases' => 2], ['name' => 'หอหญิง', 'cases' => 1]])
        // result_* flags other than "inadequate" are not defects; anything else is "other".
        ->assertJsonPath('data.defects', ['sort_error' => 1, 'no_identifier' => 1, 'result_inadequate' => 1, 'other' => 1])
        ->assertJsonPath('data.comparison.fiscal_years', [2567, 2568, 2569, 2570])
        ->assertJsonCount(12, 'data.comparison.topics')
        ->assertJsonPath('data.comparison.topics.0.percents', [null, 66.67, null, 66.67])
        ->assertJsonPath('data.comparison.topics.1.percents', [null, null, null, null]);
});

it('takes every year with fy=0, undated audits included, and one year by fy', function () {
    signIn();
    homeIpd('A1', '2026-11-10', 90, $this->wardA);
    homeIpd('A2', null, 50, $this->wardA);
    homeIpd('A3', '2025-05-01', 70, $this->wardB);
    foreach (range(1, 8) as $month) {
        homeIpd("M$month", sprintf('2024-%02d-15', $month), 80, $this->wardB);
    }

    $this->getJson('/api/v1/mra/dashboard?fy=0')
        ->assertJsonPath('data.selected', 0)
        ->assertJsonPath('data.ipd.total', 11)
        ->assertJsonPath('data.opd.total', 0)
        ->assertJsonPath('data.average', 77.27)
        ->assertJsonPath('data.trend.months', ['2024-05', '2024-06', '2024-07', '2024-08', '2025-05', '2026-11']);

    $this->getJson('/api/v1/mra/dashboard?fy=2568')
        ->assertJsonPath('data.ipd.total', 1)
        ->assertJsonPath('data.ipd.grades', [0, 1, 0, 0])
        ->assertJsonPath('data.wards', [['name' => 'หอหญิง', 'cases' => 1]]);

    $this->getJson('/api/v1/mra/dashboard?fy=abc')->assertUnprocessable();
});

it('is for signed-in users', function () {
    $this->getJson('/api/v1/mra/dashboard')->assertUnauthorized();
});
