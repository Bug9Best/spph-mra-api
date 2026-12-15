<?php

use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::table('hait_settings')->insert([
        ['setting_key' => 'hait_enabled', 'setting_value' => '0'],
        ['setting_key' => 'a1_pass_pct', 'setting_value' => '85'],
        ['setting_key' => 'sample_min_n', 'setting_value' => '40'],
    ]);
});

$values = ['sample_pct_default' => '5', 'sample_pct_high_volume' => '3', 'sample_min_n' => '50', 'a1_pass_pct' => '82.5', 'icd_accuracy_target' => '90'];

it('shows admins the switch and every field with its stored value', function () {
    signIn('staff');
    $this->getJson('/api/v1/hait/settings')->assertForbidden();

    signIn('admin', 'boss');
    $res = $this->getJson('/api/v1/hait/settings')->assertOk();

    expect($res->json('data.enabled'))->toBeFalse()
        ->and($res->json('data.fields.*.key'))->toBe(['sample_pct_default', 'sample_pct_high_volume', 'sample_min_n', 'a1_pass_pct', 'icd_accuracy_target'])
        ->and($res->json('data.fields.3'))->toBe([
            'key' => 'a1_pass_pct', 'label' => 'เป้าหมายคะแนนคุณภาพการบันทึก (%)', 'hint' => 'นโยบายของโรงพยาบาล — คู่มือไม่ได้กำหนดเกณฑ์ผ่าน',
            'min' => 1, 'max' => 100, 'value' => '85',
        ])
        ->and($res->json('data.fields.0.value'))->toBe('');
});

it('opens the module and saves the targets, then everyone may use HAIT', function () use ($values) {
    signIn('admin', 'boss');
    $this->putJson('/api/v1/hait/settings', ['enabled' => true, 'values' => $values])->assertNoContent();

    expect(DB::table('hait_settings')->pluck('setting_value', 'setting_key')->all())->toMatchArray([
        'hait_enabled' => '1', 'sample_min_n' => '50', 'a1_pass_pct' => '82.5', 'icd_accuracy_target' => '90',
    ])->and(DB::table('hait_settings')->where('setting_key', 'a1_pass_pct')->value('updated_by'))->not->toBeNull();

    signIn('staff');
    $this->getJson('/api/v1/hait/status')->assertJsonPath('data.can_use', true);
});

it('saves nothing when a value is out of range', function () use ($values) {
    signIn('admin', 'boss');

    $this->putJson('/api/v1/hait/settings', ['enabled' => true, 'values' => [...$values, 'a1_pass_pct' => '120', 'sample_min_n' => 'x']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'a1_pass_pct' => 'ค่า "เป้าหมายคะแนนคุณภาพการบันทึก (%)" ต้องเป็นตัวเลขระหว่าง 1 ถึง 100',
            'sample_min_n' => 'ค่า "จำนวนตัวอย่างขั้นต่ำต่อรอบ (ราย)" ต้องเป็นตัวเลขระหว่าง 1 ถึง 100000',
        ]);
    expect(DB::table('hait_settings')->where('setting_key', 'hait_enabled')->value('setting_value'))->toBe('0');
});

it('quotes the topics, the rules and the current settings in the guide', function () {
    DB::table('hait_settings')->where('setting_key', 'hait_enabled')->update(['setting_value' => '1']);
    DB::table('hait_topic_master')->insert([
        ['scope' => 'OPD', 'topic_id' => 1, 'code' => 'T1', 'name' => 'วันเวลา', 'min_score' => 0, 'max_score' => 1, 'can_na' => 0, 'display_order' => 1],
        ['scope' => 'IPD', 'topic_id' => 1, 'code' => 'I1', 'name' => 'Discharge summary', 'min_score' => 0, 'max_score' => 4, 'can_na' => 1, 'display_order' => 1],
    ]);
    signIn('staff');

    $res = $this->getJson('/api/v1/hait/help')->assertOk();

    expect($res->json('data.opd'))->toBe([['name' => 'วันเวลา', 'min' => 0, 'max' => 1, 'can_na' => false]])
        ->and($res->json('data.ipd.0.can_na'))->toBeTrue()
        ->and($res->json('data.rules'))->toBe([])
        ->and($res->json('data.settings'))->toBe(['a1_target' => '85', 'icd_target' => '90', 'pct_default' => '5', 'pct_high' => '3', 'min_n' => '40']);
});
