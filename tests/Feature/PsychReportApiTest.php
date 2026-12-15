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

    foreach (range(1, 12) as $id) {
        DB::table('audit_topic_master')->insert(['topic_id' => $id, 'topic_name' => "หัวข้อ $id", 'can_be_na' => $id >= 7]);
    }
    $this->doctor = DB::table('master_doctors')->insertGetId(['name' => 'นพ.หนึ่ง', 'is_active' => true]);
    $this->nurse = DB::table('master_nurses')->insertGetId(['id' => 50, 'name' => 'พยาบาลสอง', 'is_active' => true]);
    $this->coder = DB::table('master_coders')->insertGetId(['id' => 60, 'name' => 'เวชสถิติสาม', 'is_active' => true]);
    $this->psy = DB::table('master_professions')->insertGetId(['code' => 'PSY', 'name_th' => 'นักจิตวิทยา', 'is_active' => true]);
    $this->ot = DB::table('master_professions')->insertGetId(['code' => 'OT', 'name_th' => 'นักกิจกรรมบำบัด', 'is_active' => true]);
    DB::table('master_auditors')->insert([
        ['id' => 70, 'name' => 'นักจิตฯ ก', 'profession_id' => $this->psy, 'is_active' => true],
        ['id' => 71, 'name' => 'นักกิจกรรมฯ ข', 'profession_id' => $this->ot, 'is_active' => true],
    ]);
});

function psychIpdAudit(string $an, int $auditor, string $auditDate, float $percent): int
{
    return DB::table('audit_psych_head')->insertGetId([
        'an' => $an, 'hn' => "HN$an", 'pt_name' => "ผู้ป่วย $an", 'profession_id' => 1, 'doc_auditor_id' => $auditor,
        'audit_date' => $auditDate, 'discharge_date' => $auditDate, 'total_percent' => $percent,
    ]);
}

/** @param  list<int>  $ticks */
function rehabRow(string $table, int $session, int $profession, ?int $auditor, int $round, array $ticks, array $extra = []): void
{
    $columns = [];
    foreach (range(1, 9) as $c) {
        $columns["c$c"] = in_array($c, $ticks, true);
    }
    DB::table($table)->insert([
        'session_id' => $session, 'rehab_profession_id' => $profession, 'auditor_id' => $auditor, 'round_no' => $round, ...$columns, ...$extra,
    ]);
}

const PSYCH_PERIOD = '?fy=2570&start=2026-10-01&end=2026-12-31';

beforeEach(function () {
    $this->a = psychIpdAudit('A', $this->doctor, '2026-11-01', 90);
    $this->b = psychIpdAudit('B', $this->nurse, '2026-11-05', 70);
    psychIpdAudit('C', $this->doctor, '2026-12-01', 80);
    psychIpdAudit('D', $this->doctor, '2025-01-01', 10);
    rehabRow('audit_psych_rehab', $this->a, $this->psy, 70, 1, [1, 2, 3, 4, 5]);
    rehabRow('audit_psych_rehab', $this->a, $this->psy, 70, 2, range(1, 9));
    rehabRow('audit_psych_rehab', $this->a, $this->ot, 71, 1, [], ['is_na' => true]);
    rehabRow('audit_psych_rehab', $this->b, $this->psy, 70, 1, [1, 2, 3, 4], ['remark' => 'ขาดบางส่วน [NA_C9]']);
});

it('ranks the Psych IPD record auditors by audits within the audit dates', function () {
    signIn();

    $this->getJson('/api/v1/psych/reports/ipd/auditors'.PSYCH_PERIOD)
        ->assertOk()
        ->assertJsonPath('data.rows', [
            ['auditor_id' => $this->doctor, 'name' => 'นพ.หนึ่ง', 'files' => 2, 'average' => 85],
            ['auditor_id' => 50, 'name' => 'พยาบาลสอง', 'files' => 1, 'average' => 70],
        ]);
});

it('scores the rehab rows per profession, each case once at its best round', function () {
    signIn();

    // PSY: case A at round 2 (9 / 9) and case B (4 / 8, criterion 9 NA); OT: NA only.
    $this->getJson('/api/v1/psych/reports/ipd/rehab-professions'.PSYCH_PERIOD)
        ->assertOk()
        ->assertJsonPath('data.criteria', 9)
        ->assertJsonPath('data.rows', [
            ['profession_id' => $this->ot, 'name' => 'นักกิจกรรมบำบัด', 'records' => 1, 'raw' => 0, 'full' => 0, 'percent' => null],
            ['profession_id' => $this->psy, 'name' => 'นักจิตวิทยา', 'records' => 2, 'raw' => 13, 'full' => 17, 'percent' => 76.47],
        ]);
});

it('scores the IPD rehab rows per rehab auditor', function () {
    signIn();

    $this->getJson('/api/v1/psych/reports/ipd/rehab-auditors'.PSYCH_PERIOD)
        ->assertOk()
        ->assertJsonPath('data.by_audit_auditor', false)
        ->assertJsonPath('data.rows.0', ['auditor_id' => 70, 'name' => 'นักจิตฯ ก', 'records' => 2, 'raw' => 13, 'full' => 17, 'percent' => 76.47])
        ->assertJsonPath('data.rows.1.name', 'นักกิจกรรมฯ ข');
});

it('lists every rehab row of a profession, newest audit first, optionally of one auditor', function () {
    signIn();

    $this->getJson('/api/v1/psych/reports/ipd/rehab-detail'.PSYCH_PERIOD."&profession={$this->psy}")
        ->assertOk()
        ->assertJsonCount(3, 'data.rows')
        ->assertJsonPath('data.rows.0', [
            'audit_id' => $this->b, 'audit_date' => '2026-11-05', 'case_key' => 'B', 'hn' => 'HNB', 'patient_name' => 'ผู้ป่วย B',
            'auditor_name' => 'นักจิตฯ ก', 'round_no' => 1, 'raw' => 4, 'full' => 8, 'status' => 'ok',
        ])
        ->assertJsonPath('data.rows.1.round_no', 1)
        ->assertJsonPath('data.rows.2.round_no', 2);

    $this->getJson('/api/v1/psych/reports/ipd/rehab-detail'.PSYCH_PERIOD."&profession={$this->ot}&auditor=99")
        ->assertOk()
        ->assertJsonCount(0, 'data.rows');

    $this->getJson('/api/v1/psych/reports/ipd/rehab-detail'.PSYCH_PERIOD)->assertJsonValidationErrors('profession');
});

it('reads Psych OPD: each VN once, rehab out of 7, credited to the audit auditor', function () {
    signIn();
    $v1 = DB::table('audit_psych_opd_head')->insertGetId(['vn' => 'V1', 'auditor_id' => 60, 'audit_date' => '2026-11-02', 'total_percent' => 80]);
    DB::table('audit_psych_opd_head')->insert(['vn' => 'V1', 'auditor_id' => 60, 'audit_date' => '2026-11-03', 'total_percent' => 60]);
    // Legacy rows may have c8 / c9 set; OPD rehab has 7 criteria.
    rehabRow('audit_psych_opd_rehab', $v1, $this->psy, null, 1, range(1, 9));

    $this->getJson('/api/v1/psych/reports/opd/auditors'.PSYCH_PERIOD)
        ->assertOk()
        ->assertJsonPath('data.rows', [['auditor_id' => 60, 'name' => 'เวชสถิติสาม', 'files' => 1, 'average' => 70]]);
    $this->getJson('/api/v1/psych/reports/opd/rehab-professions'.PSYCH_PERIOD)
        ->assertJsonPath('data.criteria', 7)
        ->assertJsonPath('data.rows.0.percent', 100)
        ->assertJsonPath('data.rows.0.full', 7);
    $this->getJson('/api/v1/psych/reports/opd/rehab-auditors'.PSYCH_PERIOD)
        ->assertJsonPath('data.by_audit_auditor', true)
        ->assertJsonPath('data.rows', [['auditor_id' => 60, 'name' => 'เวชสถิติสาม', 'records' => 1, 'raw' => 7, 'full' => 7, 'percent' => 100]]);
});

it('offers the professions and the Psych auditors', function () {
    signIn();

    $this->getJson('/api/v1/psych/reports/options')
        ->assertOk()
        ->assertJsonPath('data.fiscal_year', 2570)
        ->assertJsonCount(2, 'data.professions')
        ->assertJsonCount(2, 'data.auditors');
});

it('runs the MRA criteria and issue reports on the Psych IPD audits', function () {
    signIn();
    DB::table('audit_psych_detail')->insert([
        ['session_id' => $this->a, 'topic_id' => 1, 'raw_score' => 9, 'max_score' => 9, 'remark' => json_encode(['ไม่ระบุ Dx'])],
        ['session_id' => $this->b, 'topic_id' => 1, 'raw_score' => 3, 'max_score' => 9, 'remark' => json_encode(['ไม่ระบุ Dx'])],
    ]);

    $this->getJson('/api/v1/psych/reports/ipd/criteria'.PSYCH_PERIOD)
        ->assertOk()
        ->assertJsonPath('data.topics.0.percent', round(12 / 18 * 100, 2));
    $this->getJson('/api/v1/psych/reports/ipd/issues'.PSYCH_PERIOD)
        ->assertOk()
        ->assertJsonPath('data.items.0.issue', 'ไม่ระบุ Dx')
        ->assertJsonPath('data.items.0.files', 2);
    // The MRA routes do not take the Psych module.
    $this->getJson('/api/v1/mra/reports/psych-ipd/criteria')->assertNotFound();
});

it('needs a signed-in user', function () {
    $this->getJson('/api/v1/psych/reports/ipd/auditors')->assertUnauthorized();
});
