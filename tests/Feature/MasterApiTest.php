<?php

use Illuminate\Support\Facades\DB;

it('lets staff read master lists but not change them', function () {
    signIn('staff');

    $this->getJson('/api/v1/departments')->assertOk();
    $this->getJson('/api/v1/staff/doctors')->assertOk();
    $this->postJson('/api/v1/departments', ['code' => '01', 'name' => 'อายุรกรรม'])->assertForbidden();
});

it('manages departments sorted by code with unique codes', function () {
    signIn('admin');

    $this->postJson('/api/v1/departments', ['code' => '02', 'name' => 'ศัลยกรรม'])->assertCreated();
    $id = $this->postJson('/api/v1/departments', ['code' => '01', 'name' => 'อายุรกรรม'])->json('data.id');
    $this->postJson('/api/v1/departments', ['code' => '01', 'name' => 'ซ้ำ'])
        ->assertStatus(422)->assertJsonPath('message', 'รหัสคลินิกนี้มีอยู่แล้ว');

    $this->getJson('/api/v1/departments')->assertJsonPath('data.*.code', ['01', '02']);
    $this->putJson("/api/v1/departments/$id", ['code' => '01', 'name' => 'อายุรกรรมทั่วไป'])
        ->assertOk()->assertJsonPath('data.name', 'อายุรกรรมทั่วไป');
    $this->deleteJson("/api/v1/departments/$id")->assertNoContent();
    $this->deleteJson("/api/v1/departments/$id")->assertNotFound();
});

it('manages wards with their department name', function () {
    signIn('admin');
    $dept = DB::table('master_departments')->insertGetId(['code' => '01', 'name' => 'อายุรกรรม']);

    $id = $this->postJson('/api/v1/wards', ['name' => 'หอ 1', 'department_id' => $dept])
        ->assertCreated()
        ->assertJsonPath('data.department_name', 'อายุรกรรม')
        ->json('data.id');
    $this->postJson('/api/v1/wards', ['name' => 'หอ 2', 'department_id' => 999])
        ->assertStatus(422)->assertJsonValidationErrors('department_id');

    $this->putJson("/api/v1/wards/$id", ['name' => 'หอ 1A', 'department_id' => null])
        ->assertOk()
        ->assertJsonPath('data.department_id', null);
    $this->deleteJson("/api/v1/wards/$id")->assertNoContent();
});

it('keeps doctors, nurses and coders in their own tables', function (string $group, string $table) {
    signIn('admin');

    $id = $this->postJson("/api/v1/staff/$group", ['name' => 'คนที่ หนึ่ง'])->assertCreated()->json('data.id');
    $this->putJson("/api/v1/staff/$group/$id", ['name' => 'คนที่ หนึ่ง (แก้)'])->assertOk();

    expect(DB::table($table)->where('id', $id)->value('name'))->toBe('คนที่ หนึ่ง (แก้)');
    $this->deleteJson("/api/v1/staff/$group/$id")->assertNoContent();
    expect(DB::table($table)->count())->toBe(0);
})->with([
    ['doctors', 'master_doctors'],
    ['nurses', 'master_nurses'],
    ['coders', 'master_coders'],
]);

it('numbers a new doctor, nurse or coder after all three lists, so no two share an id', function () {
    signIn('admin');
    DB::table('master_nurses')->insert(['id' => 23, 'name' => 'พยาบาลเดิม']);
    DB::table('master_coders')->insert(['id' => 2, 'name' => 'เวชสถิติเดิม']);

    $doctor = $this->postJson('/api/v1/staff/doctors', ['name' => 'นพ.ใหม่'])->assertCreated()->json('data.id');
    $coder = $this->postJson('/api/v1/staff/coders', ['name' => 'เวชสถิติใหม่'])->assertCreated()->json('data.id');

    expect($doctor)->toBe(24)->and($coder)->toBe(25);
});

it('rejects an unknown staff group', function () {
    signIn('admin');

    $this->getJson('/api/v1/staff/janitors')->assertNotFound();
});

it('manages auditors with their profession and switches them off', function () {
    signIn('admin');
    $psy = DB::table('master_professions')->insertGetId(['code' => 'PSY', 'name_th' => 'นักจิตวิทยา']);

    $id = $this->postJson('/api/v1/auditors', ['name' => 'ผู้ตรวจ หนึ่ง', 'profession_id' => $psy])
        ->assertCreated()
        ->assertJsonPath('data.profession.code', 'PSY')
        ->assertJsonPath('data.active', true)
        ->json('data.id');
    $this->postJson('/api/v1/auditors', ['name' => 'x', 'profession_id' => 999])
        ->assertStatus(422)->assertJsonValidationErrors('profession_id');

    $this->patchJson("/api/v1/auditors/$id/active", ['active' => false])->assertOk()->assertJsonPath('data.active', false);
    $this->getJson('/api/v1/professions')->assertJsonPath('data.0.name', 'นักจิตวิทยา');
    $this->deleteJson("/api/v1/auditors/$id")->assertNoContent();
});

it('pages standard remarks by topic and keeps IPD and OPD apart', function () {
    signIn('admin');
    DB::table('audit_topic_master')->insert([['topic_id' => 1, 'topic_name' => 'Discharge summary'], ['topic_id' => 2, 'topic_name' => 'Informed consent']]);
    DB::table('audit_opd_topic_master')->insert(['topic_id' => 1, 'topic_name' => 'Patient profile']);

    $this->postJson('/api/v1/remarks/ipd', ['topic_id' => 2, 'text' => 'ไม่ลงนาม'])->assertCreated();
    $id = $this->postJson('/api/v1/remarks/ipd', ['topic_id' => 1, 'text' => 'สรุปไม่ครบ'])
        ->assertCreated()->assertJsonPath('data.topic_name', 'Discharge summary')->json('data.id');
    $this->postJson('/api/v1/remarks/opd', ['topic_id' => 1, 'text' => 'ไม่มีประวัติ'])->assertCreated();
    $this->postJson('/api/v1/remarks/ipd', ['topic_id' => 9, 'text' => 'x'])->assertStatus(422);

    $this->getJson('/api/v1/remarks/ipd?per_page=10')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.*.text', ['สรุปไม่ครบ', 'ไม่ลงนาม']);
    $this->getJson('/api/v1/remarks/opd')->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/remarks/ipd/topics')->assertJsonPath('data.*.id', [1, 2]);

    $this->putJson("/api/v1/remarks/ipd/$id", ['topic_id' => 2, 'text' => 'แก้แล้ว'])->assertOk()->assertJsonPath('data.topic_id', 2);
    $this->deleteJson("/api/v1/remarks/ipd/$id")->assertNoContent();
});
