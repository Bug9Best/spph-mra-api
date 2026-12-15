<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->assetRoot = sys_get_temp_dir().'/mra-assets-'.uniqid();
    config(['mra.asset_root' => $this->assetRoot]);
});

afterEach(function () {
    if (is_dir($this->assetRoot)) {
        exec('rm -rf '.escapeshellarg($this->assetRoot));
    }
});

it('is for admins only', function () {
    signIn('staff');

    $this->getJson('/api/v1/hospital-settings')->assertForbidden();
});

it('creates the settings row on first read', function () {
    signIn('admin');

    $this->getJson('/api/v1/hospital-settings')->assertOk()->assertJsonPath('data.name', 'โรงพยาบาลทั่วไป');
    expect(DB::table('hospital_settings')->count())->toBe(1);
});

it('saves the settings and a new logo, then serves the logo publicly', function () {
    signIn('admin');

    $this->post('/api/v1/hospital-settings', [
        'name' => 'โรงพยาบาลทดสอบ',
        'province' => 'กรุงเทพมหานคร',
        'bed_count' => 120,
        'logo' => UploadedFile::fake()->image('logo.png', 64, 64),
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.name', 'โรงพยาบาลทดสอบ')
        ->assertJsonPath('data.bed_count', 120);

    $path = DB::table('hospital_settings')->value('logo_path');
    expect($path)->toStartWith('assets/images/logo_')
        ->and(is_file($this->assetRoot.'/'.$path))->toBeTrue();
    $this->get('/api/v1/public/hospital/logo')->assertOk();
});

it('keeps the current logo when none is sent and rejects a non-image', function () {
    signIn('admin');
    DB::table('hospital_settings')->insert(['id' => 1, 'hospital_name' => 'เดิม', 'logo_path' => 'assets/images/old.png']);

    $this->postJson('/api/v1/hospital-settings', ['name' => 'ใหม่'])->assertOk();
    expect(DB::table('hospital_settings')->value('logo_path'))->toBe('assets/images/old.png');

    $this->post('/api/v1/hospital-settings', ['name' => 'ใหม่', 'logo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonValidationErrors('logo');
});
