<?php

use Illuminate\Support\Facades\DB;

it('finds repeated encounters, one HN under two names and HNs audited twice, for admins only', function () {
    DB::table('audit_ipd_head')->insert([
        ['session_id' => 1, 'an' => 'A001', 'hn' => 'H1', 'pt_name' => 'สมชาย  ใจดี'],
        ['session_id' => 2, 'an' => 'a001 ', 'hn' => 'H1', 'pt_name' => 'สมชาย ใจดี'],
        ['session_id' => 3, 'an' => 'A002', 'hn' => 'H2', 'pt_name' => 'สมหญิง'],
    ]);
    DB::table('audit_opd_head')->insert([
        ['session_id' => 7, 'vn' => 'V9', 'hn' => 'h2', 'pt_name' => 'สมหญิง รักดี', 'visit_date' => '2026-01-01'],
    ]);

    signIn('staff');
    $this->getJson('/api/v1/admin/duplicates')->assertForbidden();

    signIn('admin', 'boss');
    $res = $this->getJson('/api/v1/admin/duplicates')->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    expect($res->json('data'))->toMatchArray(['records' => 4, 'systems' => 8])
        ->and($res->json('data.encounters'))->toBe([[
            ['system' => 'mra_ipd', 'label' => 'MRA IPD', 'id' => 1, 'uid' => null, 'hn' => 'H1', 'key' => 'A001', 'name' => 'สมชาย ใจดี'],
            ['system' => 'mra_ipd', 'label' => 'MRA IPD', 'id' => 2, 'uid' => null, 'hn' => 'H1', 'key' => 'a001', 'name' => 'สมชาย ใจดี'],
        ]])
        ->and($res->json('data.names.0.hn'))->toBe('H2')
        ->and($res->json('data.names.0.names'))->toBe(['สมหญิง', 'สมหญิง รักดี'])
        ->and(array_map(fn ($g) => array_column($g, 'id'), $res->json('data.repeats')))->toBe([[1, 2]]);
});
