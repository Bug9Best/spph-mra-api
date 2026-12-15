<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::table('hait_settings')->insert([
        ['setting_key' => 'hait_enabled', 'setting_value' => '1'],
        ['setting_key' => 'sample_min_n', 'setting_value' => '4'],
        ['setting_key' => 'sample_pct_default', 'setting_value' => '5'],
        ['setting_key' => 'sample_pct_high_volume', 'setting_value' => '3'],
    ]);
    DB::table('hait_strata')->insert([
        ['scope' => 'IPD', 'stratum_code' => 'AB', 'label' => 'A, B (โรคติดเชื้อ)', 'pattern' => 'A,B', 'quota_pct' => 50, 'display_order' => 1, 'active' => 1],
        ['scope' => 'IPD', 'stratum_code' => 'O', 'label' => 'O ไม่รวม O80', 'pattern' => 'O!O800-O809', 'quota_pct' => 25, 'display_order' => 2, 'active' => 1],
        ['scope' => 'IPD', 'stratum_code' => 'OTHER', 'label' => 'อื่นๆ', 'pattern' => 'OTHER', 'quota_pct' => 25, 'display_order' => 3, 'active' => 1],
    ]);
});

/** 12 admissions: 6 A/B, 3 O (one O80, not drawn), 2 others and one without a diagnosis. */
function haitPopulationCsv(): string
{
    $rows = ['hn,an,dch_date,pdx'];
    foreach (range(1, 6) as $i) {
        $rows[] = "00{$i},69000{$i},2026-01-1{$i},A09.{$i}";
    }
    $rows[] = '007,690007,2026-01-17,O82.0';
    $rows[] = '008,690008,2026-01-18,O80.0';
    $rows[] = '009,690009,2026-01-19,O82.1';
    $rows[] = '010,690010,2026-01-20,I10';
    $rows[] = '011,690011,2026-01-21,J18.9';
    $rows[] = '012,690012,2026-01-22,';

    return implode("\n", $rows)."\n";
}

function haitNewRound(array $overrides = []): int
{
    return test()->postJson('/api/v1/hait/rounds', array_merge([
        'name' => 'IPD ไตรมาส 2/2569',
        'scope' => 'IPD',
        'period_start' => '2026-01-01',
        'period_end' => '2026-03-31',
        'population_visits' => 100,
        'sample_pct' => 5,
    ], $overrides))->assertCreated()->json('data.id');
}

it('is for admins only', function () {
    signIn('staff');

    $this->getJson('/api/v1/hait/rounds')->assertForbidden();
    $this->postJson('/api/v1/hait/rounds', [])->assertForbidden();
});

it('creates a draft round whose quotas add up to the target', function () {
    signIn('admin');
    $id = haitNewRound(['population_visits' => 200]);

    $this->getJson('/api/v1/hait/rounds')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'IPD ไตรมาส 2/2569')
        ->assertJsonPath('data.0.status', 'draft')
        ->assertJsonPath('data.0.target_n', 10)
        ->assertJsonPath('meta.sample_percents', [5, 3])
        ->assertJsonPath('meta.sample_min_n', 4);
    $this->getJson("/api/v1/hait/rounds/{$id}")
        ->assertOk()
        ->assertJsonPath('data.progress.*.code', ['AB', 'O', 'OTHER'])
        ->assertJsonPath('data.progress.*.quota', [5, 3, 2])
        ->assertJsonPath('data.population.total', 0);
    expect(DB::table('audit_logs')->where('module', 'HAIT_ROUND')->where('session_id', $id)->value('action'))->toBe('create');
});

it('refuses a percentage the settings do not offer, a reversed period and a scope with no strata', function () {
    signIn('admin');

    $this->postJson('/api/v1/hait/rounds', ['name' => 'x', 'scope' => 'IPD', 'period_start' => '2026-01-01', 'period_end' => '2026-03-31', 'population_visits' => 10, 'sample_pct' => 10])
        ->assertUnprocessable()->assertJsonValidationErrors('sample_pct');
    $this->postJson('/api/v1/hait/rounds', ['name' => 'x', 'scope' => 'IPD', 'period_start' => '2026-04-01', 'period_end' => '2026-03-31', 'population_visits' => 10, 'sample_pct' => 5])
        ->assertUnprocessable()->assertJsonValidationErrors('period_end');
    $this->postJson('/api/v1/hait/rounds', ['name' => 'x', 'scope' => 'OPD', 'period_start' => '2026-01-01', 'period_end' => '2026-03-31', 'population_visits' => 10, 'sample_pct' => 5])
        ->assertUnprocessable()->assertJsonValidationErrors('scope');
});

it('imports the population into strata, and sizes the round from it on request', function () {
    signIn('admin');
    $id = haitNewRound();

    $this->postJson("/api/v1/hait/rounds/{$id}/population", ['text' => haitPopulationCsv()])
        ->assertOk()
        ->assertJsonPath('data.rows', 12)
        ->assertJsonPath('data.eligible', 10)
        ->assertJsonPath('data.ineligible', 1)
        ->assertJsonPath('data.no_stratum', 1);
    $this->putJson("/api/v1/hait/rounds/{$id}/size", ['from_population' => true])->assertNoContent();

    $this->getJson("/api/v1/hait/rounds/{$id}")
        ->assertJsonPath('data.round.population_visits', 12)
        ->assertJsonPath('data.round.target_n', 4)
        ->assertJsonPath('data.progress.*.population', [6, 2, 2])
        ->assertJsonPath('data.population.eligible', 10);
});

it('takes the population as a CSV or an Excel file', function () {
    signIn('admin');
    $id = haitNewRound();

    $this->post("/api/v1/hait/rounds/{$id}/population", ['file' => UploadedFile::fake()->createWithContent('pop.csv', haitPopulationCsv())], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.rows', 12);

    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('xl/sharedStrings.xml', '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>hn</t></si><si><t>an</t></si><si><t>pdx</t></si><si><t>B20</t></si></sst>');
    $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
        .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c></row>'
        .'<row r="2"><c r="A2"><v>123</v></c><c r="B2"><v>690123</v></c><c r="C2" t="s"><v>3</v></c></row></sheetData></worksheet>');
    $zip->close();
    $this->post("/api/v1/hait/rounds/{$id}/population", ['file' => new UploadedFile($path, 'pop.xlsx', null, null, true)], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.rows', 1)->assertJsonPath('data.eligible', 1);
    expect(DB::table('hait_round_population')->where('round_id', $id)->value('an'))->toBe('690123');
});

it('lets the quotas change before the draw only when they still add up to the target', function () {
    signIn('admin');
    $id = haitNewRound(['population_visits' => 200]);

    $this->putJson("/api/v1/hait/rounds/{$id}/quotas", ['quotas' => ['AB' => 4, 'O' => 4, 'OTHER' => 1]])
        ->assertUnprocessable()->assertJsonValidationErrors(['quotas' => 'ผลรวมโควตา (9) ต้องเท่ากับจำนวนตัวอย่างเป้าหมาย (10)']);
    $this->putJson("/api/v1/hait/rounds/{$id}/quotas", ['quotas' => ['AB' => 4, 'O' => 4, 'OTHER' => 2]])->assertNoContent();

    $this->getJson("/api/v1/hait/rounds/{$id}")->assertJsonPath('data.progress.*.quota', [4, 4, 2]);
});

it('draws each stratum the same way for the same seed and gives a short stratum what it has', function () {
    signIn('admin');
    $id = haitNewRound(['population_visits' => 200]);
    $this->postJson("/api/v1/hait/rounds/{$id}/population", ['text' => haitPopulationCsv()])->assertOk();

    $this->putJson("/api/v1/hait/rounds/{$id}/status", ['status' => 'open'])
        ->assertUnprocessable()->assertJsonValidationErrors(['status' => 'ต้องสุ่มรายชื่อก่อนจึงจะเปิดรอบได้']);
    $first = $this->postJson("/api/v1/hait/rounds/{$id}/draw", ['seed' => 'SIM2030'])
        ->assertOk()
        ->assertJsonPath('data.seed', 'SIM2030')
        ->assertJsonPath('data.total', 9)
        ->assertJsonPath('data.strata.O', ['quota' => 3, 'available' => 2, 'drawn' => 2, 'shortage' => 1])
        ->json();
    $drawn = DB::table('hait_round_sample')->where('round_id', $id)->orderBy('id')->pluck('an')->all();
    expect($drawn)->toHaveCount(9)->not->toContain('690008')->not->toContain('690012');

    $this->putJson("/api/v1/hait/rounds/{$id}/size", ['population_visits' => 10, 'sample_pct' => 5])
        ->assertUnprocessable()->assertJsonPath('message', 'รอบที่สุ่มรายชื่อแล้วหรือปิดแล้วเปลี่ยนจำนวนไม่ได้ (ล้างผลการสุ่มก่อน)');
    $this->deleteJson("/api/v1/hait/rounds/{$id}/draw")->assertNoContent();
    $this->postJson("/api/v1/hait/rounds/{$id}/draw", ['seed' => 'SIM2030'])->assertOk()->assertJson($first);
    expect(DB::table('hait_round_sample')->where('round_id', $id)->orderBy('id')->pluck('an')->all())->toBe($drawn);
});

it('marks a drawn admission audited once an A3 of the round has its AN, and then keeps the draw', function () {
    signIn('admin');
    $id = haitNewRound(['population_visits' => 200]);
    $this->postJson("/api/v1/hait/rounds/{$id}/population", ['text' => haitPopulationCsv()])->assertOk();
    $this->postJson("/api/v1/hait/rounds/{$id}/draw", ['seed' => 'S1'])->assertOk();
    $this->putJson("/api/v1/hait/rounds/{$id}/status", ['status' => 'open'])->assertNoContent();
    $an = DB::table('hait_round_sample')->where('round_id', $id)->value('an');
    $head = DB::table('audit_hait_ipd_head')->insertGetId(['an' => $an, 'hn' => 'x', 'pt_name' => 'ผู้ป่วย', 'discharge_date' => '2026-01-15', 'auditor_id' => 1, 'round_id' => $id], 'session_id');

    $this->getJson('/api/v1/hait/rounds')->assertJsonPath('data.0.audited', 1)->assertJsonPath('data.0.drawn', 9);
    $this->getJson("/api/v1/hait/rounds/{$id}/samples?status=audited")
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.an', $an)
        ->assertJsonPath('data.0.audit_session_id', $head);
    $this->deleteJson("/api/v1/hait/rounds/{$id}/draw")->assertUnprocessable()->assertJsonPath('message', 'มีรายการที่ตรวจแล้ว ล้างผลการสุ่มไม่ได้');
    $this->postJson("/api/v1/hait/rounds/{$id}/draw")->assertUnprocessable();
});

it('skips a drawn record only with a reason, and puts it back', function () {
    signIn('admin');
    $id = haitNewRound(['population_visits' => 200]);
    $this->postJson("/api/v1/hait/rounds/{$id}/population", ['text' => haitPopulationCsv()])->assertOk();
    $this->postJson("/api/v1/hait/rounds/{$id}/draw", ['seed' => 'S1'])->assertOk();
    $sample = DB::table('hait_round_sample')->where('round_id', $id)->value('id');

    $this->putJson("/api/v1/hait/rounds/{$id}/samples/{$sample}", ['status' => 'skipped', 'skip_reason' => ' '])
        ->assertUnprocessable()->assertJsonValidationErrors('skip_reason');
    $this->putJson("/api/v1/hait/rounds/{$id}/samples/{$sample}", ['status' => 'skipped', 'skip_reason' => 'ค้นแฟ้มไม่พบ'])->assertNoContent();
    $this->getJson("/api/v1/hait/rounds/{$id}/samples?status=skipped")->assertJsonPath('data.0.skip_reason', 'ค้นแฟ้มไม่พบ');
    $this->getJson("/api/v1/hait/rounds/{$id}")->assertJsonPath('data.progress.0.skipped', 1);

    $this->putJson("/api/v1/hait/rounds/{$id}/samples/{$sample}", ['status' => 'drawn'])->assertNoContent();
    expect(DB::table('hait_round_sample')->where('id', $sample)->first())->status->toBe('drawn')->skip_reason->toBeNull();
});

it('closes and reopens a round, exports its records to pull with a log entry, and deletes only drafts', function () {
    signIn('admin');
    $id = haitNewRound(['population_visits' => 200]);
    $this->postJson("/api/v1/hait/rounds/{$id}/population", ['text' => haitPopulationCsv()])->assertOk();
    $this->postJson("/api/v1/hait/rounds/{$id}/draw", ['seed' => 'S1'])->assertOk();
    $this->putJson("/api/v1/hait/rounds/{$id}/status", ['status' => 'open'])->assertNoContent();
    $this->putJson("/api/v1/hait/rounds/{$id}/status", ['status' => 'closed'])->assertNoContent();

    expect(DB::table('hait_rounds')->where('id', $id)->value('closed_at'))->not->toBeNull();
    $this->postJson("/api/v1/hait/rounds/{$id}/draw")->assertUnprocessable()->assertJsonPath('message', 'รอบปิดแล้ว สุ่มไม่ได้');
    $this->deleteJson("/api/v1/hait/rounds/{$id}")->assertUnprocessable()->assertJsonPath('message', 'ลบได้เฉพาะรอบที่ยังเป็นฉบับร่าง');
    $this->getJson("/api/v1/hait/rounds/{$id}/samples/export")->assertOk()->assertJsonCount(9, 'data');
    expect(DB::table('audit_logs')->where('session_id', $id)->where('action', 'export_samples')->value('score_after'))->toEqual(9);

    $this->putJson("/api/v1/hait/rounds/{$id}/status", ['status' => 'open'])->assertNoContent();
    expect(DB::table('hait_rounds')->where('id', $id)->value('closed_at'))->toBeNull();

    $this->deleteJson("/api/v1/hait/rounds/{$id}/population")->assertOk()->assertJsonPath('data.deleted', 12);
    expect(DB::table('hait_round_sample')->where('round_id', $id)->count())->toBe(9);

    $draft = haitNewRound();
    $this->deleteJson("/api/v1/hait/rounds/{$draft}")->assertNoContent();
    expect(DB::table('hait_rounds')->where('id', $draft)->exists())->toBeFalse()
        ->and(DB::table('hait_round_quota')->where('round_id', $draft)->exists())->toBeFalse();
});

it('matches an OPD record to an audit of the round by HN and VN, or by the visit date when a VN is missing', function () {
    signIn('admin');
    DB::table('hait_strata')->insert(['scope' => 'OPD', 'stratum_code' => 'ALL', 'label' => 'ทั้งหมด', 'pattern' => 'OTHER', 'quota_pct' => 100, 'display_order' => 1, 'active' => 1]);
    $id = haitNewRound(['scope' => 'OPD', 'population_visits' => 3]);
    $this->postJson("/api/v1/hait/rounds/{$id}/population", ['text' => "hn,vn,visit_date,pdx\n001,V1,2026-01-10,I10\n002,,2026-01-11,J00\n003,V3,2026-01-12,K30\n"])->assertOk();
    $this->postJson("/api/v1/hait/rounds/{$id}/draw", ['seed' => 'S'])->assertOk()->assertJsonPath('data.total', 3);
    $head = fn (string $hn, ?string $vn, string $date, ?int $round) => DB::table('audit_hait_opd_head')->insertGetId(
        ['hn' => $hn, 'vn' => $vn, 'pt_name' => 'ผู้ป่วย', 'visit_date' => $date, 'auditor_id' => 1, 'round_id' => $round], 'session_id');
    $head('001', 'V1', '2026-02-01', $id);
    $head('002', 'V9', '2026-01-11', $id);
    $head('003', 'V3', '2026-01-12', null);

    $this->getJson("/api/v1/hait/rounds/{$id}/samples?status=audited")->assertJsonPath('data.*.hn', ['001', '002']);
});
