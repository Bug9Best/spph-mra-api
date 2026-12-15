<?php

use App\Domain\Hait\Rules\CodeMatcher;
use App\Domain\Hait\Rules\CompiledRule;
use App\Domain\Hait\Rules\DxCsv;
use App\Domain\Hait\Rules\HaitRule;
use App\Domain\Hait\Rules\HaitRuleParams;
use App\Domain\Hait\Rules\RuleTally;
use App\Domain\Hait\Rules\RuleVisit;

function compiledRule(string $type, array $params, int $id = 1, string $mode = 'active'): CompiledRule
{
    $c = CompiledRule::compile(new HaitRule($id, 'R'.$id, 'BOTH', 'กฎ', null, $type, json_encode($params), null, 'med', $mode, $id));

    return $c instanceof CompiledRule ? $c : throw new RuntimeException($c);
}

/** @param  list<array{0: string, 1?: ?string, 2?: ?int}>  $dx */
function ruleVisit(array $dx, ?int $sex = null, array $proc = [], int $id = 1, ?string $dept = null): RuleVisit
{
    return new RuleVisit($id, $sex, $dept, array_map(fn (array $d) => ['code' => $d[0], 'type' => $d[1] ?? null, 'seq' => $d[2] ?? null], $dx), $proc);
}

it('matches prefixes, same-length ranges, letter ranges and any code', function () {
    $m = CodeMatcher::of('D29, C60-C63,D074-D076.-');

    expect($m->matches('D299'))->toBeTrue()
        ->and($m->matches('C619'))->toBeTrue()
        ->and($m->matches('C64'))->toBeFalse()
        ->and($m->matches('D075'))->toBeTrue()
        ->and($m->matches('D07'))->toBeFalse()
        ->and(CodeMatcher::of('A-T')->matches('S720'))->toBeTrue()
        ->and(CodeMatcher::of('A-T')->matches('Z00'))->toBeFalse()
        ->and(CodeMatcher::of('*')->matches('Z00'))->toBeTrue()
        ->and(CodeMatcher::of('*')->matches(''))->toBeFalse();
    expect(CodeMatcher::parse('C60-C6'))->toBe('ช่วงรหัส C60-C6 ต้องมีความยาวต้นและปลายเท่ากัน')
        ->and(CodeMatcher::parse('C63-C60'))->toBe('ช่วงรหัส C63-C60 ต้นทางมากกว่าปลายทาง')
        ->and(CodeMatcher::parse('A,,B'))->toBe('พบรายการรหัสว่างระหว่างเครื่องหมายจุลภาค')
        ->and(CodeMatcher::parse(' '))->toBe('ยังไม่ได้ระบุรหัส');
});

it('checks and normalises rule parameters', function () {
    expect(HaitRuleParams::validate('sex_specific', '{"allowed_sex":1,"codes":"N40"}'))
        ->toMatchArray(['ok' => true, 'params' => ['allowed_sex' => '1', 'codes' => 'N40']]);
    expect(HaitRuleParams::validate('format_length', '{"codes":"V00-Y34","length":"5"}')['params'])->toBe(['codes' => 'V00-Y34', 'length' => 5]);
    expect(HaitRuleParams::validate('pdx_in_set', '{"codes":"V","extra":1}')['errors'])->toBe(['พารามิเตอร์ที่ไม่รู้จัก: extra']);
    expect(HaitRuleParams::validate('forbidden_combo', '{"trigger":{"where":"other","codes":"Z"},"forbid":{"where":"any","codes":"Z"}}')['errors'])
        ->toBe(['trigger.where ต้องเป็น pdx / any']);
    expect(HaitRuleParams::validate('pdx_in_set', '[1]')['errors'])->toBe(['พารามิเตอร์ต้องเป็น JSON object (เช่น {"codes":"J069"})']);
    expect(HaitRuleParams::validate('nope', '{}')['errors'])->toBe(['ไม่รู้จักชนิดกฎ: nope']);
});

it('evaluates each rule type like the legacy engine', function () {
    $male = compiledRule('sex_specific', ['allowed_sex' => '1', 'codes' => 'N40-N51']);
    expect($male->evaluate(ruleVisit([['N40']], 2)))->toBe('ผู้ป่วยหญิง พบรหัส N40')
        ->and($male->evaluate(ruleVisit([['N40']], 1)))->toBeNull()
        ->and($male->evaluate(ruleVisit([['N40']])))->toBeNull();

    $b2 = compiledRule('pdx_in_set', ['codes' => 'V,W,X,Y']);
    expect($b2->evaluate(ruleVisit([['S720', '4', 1], ['W19', null, 2]])))->toBeNull()
        ->and($b2->evaluate(ruleVisit([['W19', null, 2], ['S720', null, null]])))->toBe('รหัสโรคหลัก W19')
        ->and($b2->evaluate(ruleVisit([['S720', '1'], ['W19', '1']])))->toBe('รหัสโรคหลัก W19');

    $b3 = compiledRule('required_companion', ['trigger' => 'S,T', 'require' => 'V,W,X,Y']);
    expect($b3->evaluate(ruleVisit([['S720', '1']])))->toBe('พบรหัส S720 แต่ไม่มีรหัสที่ต้องมีร่วม (V,W,X,Y)')
        ->and($b3->evaluate(ruleVisit([['S720', '1'], ['W19', '5']])))->toBeNull();

    $b1 = compiledRule('forbidden_combo', ['trigger' => ['where' => 'pdx', 'codes' => 'A-T'], 'forbid' => ['where' => 'other', 'codes' => 'Z'], 'except' => 'Z11-Z13']);
    expect($b1->evaluate(ruleVisit([['J00', '1'], ['Z000', '4']])))->toBe('รหัส J00 ใช้ร่วมกับ Z000')
        ->and($b1->evaluate(ruleVisit([['J00', '1'], ['Z115', '4']])))->toBeNull();

    $b6 = compiledRule('forbidden_combo', ['trigger' => ['where' => 'any', 'codes' => 'Z768'], 'forbid' => ['where' => 'other', 'codes' => '*']]);
    expect($b6->evaluate(ruleVisit([['Z768', '1']])))->toBeNull()
        ->and($b6->evaluate(ruleVisit([['Z768', '1'], ['J00', '4']])))->toBe('รหัส Z768 ใช้ร่วมกับ J00');

    $b4 = compiledRule('forbidden_combo', ['trigger' => ['where' => 'any', 'codes' => 'Z00-Z02,Z23-Z27'], 'forbid' => ['where' => 'any', 'codes' => 'Z00-Z02']]);
    expect($b4->evaluate(ruleVisit([['Z001', '1']])))->toBeNull();

    expect(compiledRule('proc_in_list', ['codes' => '9018170'])->evaluate(ruleVisit([['J00']], null, ['9018170', '9018170'])))->toBe('พบรหัสหัตถการ 9018170')
        ->and(compiledRule('format_length', ['codes' => 'V00-Y34', 'length' => 5])->evaluate(ruleVisit([['W19'], ['W1992']])))->toBe('รหัส W19 ความยาวไม่ครบ 5 ตัวอักษร')
        ->and(compiledRule('code_in_list', ['codes' => 'J069,T14'])->evaluate(ruleVisit([['T140'], ['J069'], ['A09']])))->toBe('พบรหัส T140, J069');
});

it('counts a visit once per rule and by clinic, and skips visits without a diagnosis', function () {
    $tally = new RuleTally([compiledRule('code_in_list', ['codes' => 'J069'], 1), compiledRule('pdx_in_set', ['codes' => 'J'], 2)], 1);

    $tally->add(ruleVisit([['J069', '1'], ['J069', '4']], null, [], 10, 'อายุรกรรม'));
    $tally->add(ruleVisit([['J069', '1']], null, [], 11, ''));
    $tally->add(ruleVisit([], null, ['9018170'], 12, 'อายุรกรรม'));

    expect($tally->total)->toBe(2)
        ->and($tally->found)->toBe([1 => 2, 2 => 2])
        ->and($tally->violations[1])->toBe([['visit_id' => 10, 'detail' => 'พบรหัส J069']])
        ->and($tally->depts)->toBe(['อายุรกรรม' => ['total' => 1, 'found' => [1 => 1, 2 => 1]], '(ไม่ระบุ)' => ['total' => 1, 'found' => [1 => 1, 2 => 1]]]);
});

it('reads the code CSV with aliases, Thai values and Buddhist years', function () {
    $csv = "\xEF\xBB\xBFPID;VisitNo;DateServ;Gender;Age;Clinic;Kind;ICD10;DiagType;Seq\n"
        ."001;V1;05/01/2569;ญ;34;อายุรกรรม;;j06.9;principal;1\n"
        ."001;V1;05/01/2569;ญ;34;อายุรกรรม;proc;73.59;;2\n"
        ."002;;;;;;dx;A09;1;1\n"
        ."003;V3;2026-02-30;1;;;dx;A09;1;1\n"
        ."004;V4;2026-01-01;x;;;dx;A09;1;1\n"
        ."005;V5;2026-01-01;1;;;dx;;1;1\n";
    $fh = fopen('php://memory', 'w+');
    fwrite($fh, $csv);
    rewind($fh);
    $recs = [];
    $rejects = [];

    $stats = DxCsv::iterate($fh, function ($r) use (&$recs) {
        $recs[] = $r;
    }, function ($line, $msg) use (&$rejects) {
        $rejects[] = [$line, $msg];
    });

    expect($stats)->toBe(['rows' => 6, 'skipped' => 1, 'rejected' => 3, 'header_errors' => []])
        ->and($recs[0])->toMatchArray(['hn' => '001', 'vn' => 'V1', 'date' => '2026-01-05', 'sex' => 2, 'age' => 34, 'kind' => 'dx', 'code' => 'J069', 'dx_type' => '1', 'seq' => 1, 'key' => 'v:V1'])
        ->and($recs[1])->toMatchArray(['kind' => 'proc', 'code' => '7359', 'dx_type' => null])
        ->and($rejects)->toBe([
            [4, 'ไม่มี VN/AN และไม่มีวันที่รับบริการ (ระบุการรับบริการไม่ได้)'],
            [5, 'วันที่ไม่ถูกต้อง: 2026-02-30'],
            [6, 'เพศไม่ถูกต้อง: x'],
        ]);
    expect(DxCsv::headerMap(['foo'])['errors'])->toHaveCount(3)
        ->and(DxCsv::parseDate('20260105'))->toBe('2026-01-05')
        ->and(DxCsv::cleanCode(' s72.0+ '))->toBe('S720');
});
