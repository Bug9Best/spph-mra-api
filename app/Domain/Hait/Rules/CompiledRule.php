<?php

namespace App\Domain\Hait\Rules;

/** A rule ready to evaluate (legacy hr_compile_rule + hr_eval_rule). */
final class CompiledRule
{
    /** @param  array<string, mixed>  $p */
    private function __construct(
        public HaitRule $rule,
        public HaitRuleType $type,
        private array $p,
    ) {}

    /** @return self|string the compiled rule, or why its parameters are not valid */
    public static function compile(HaitRule $rule): self|string
    {
        $v = HaitRuleParams::validate($rule->ruleType, $rule->paramsJson);
        if (! $v['ok']) {
            return implode('; ', $v['errors']);
        }
        $p = $v['params'];
        $type = HaitRuleType::from($rule->ruleType);
        $c = match ($type) {
            HaitRuleType::SexSpecific => ['allowed' => (int) $p['allowed_sex'], 'm' => CodeMatcher::of($p['codes'])],
            HaitRuleType::PdxInSet, HaitRuleType::CodeInList, HaitRuleType::ProcInList => ['m' => CodeMatcher::of($p['codes'])],
            HaitRuleType::RequiredCompanion => ['tm' => CodeMatcher::of($p['trigger']), 'rm' => CodeMatcher::of($p['require']), 'req' => $p['require']],
            HaitRuleType::ForbiddenCombo => [
                'tw' => $p['trigger']['where'], 'tm' => CodeMatcher::of($p['trigger']['codes']),
                'fw' => $p['forbid']['where'], 'fm' => CodeMatcher::of($p['forbid']['codes']),
                'em' => isset($p['except']) ? CodeMatcher::of($p['except']) : null,
            ],
            HaitRuleType::FormatLength => ['m' => CodeMatcher::of($p['codes']), 'len' => $p['length']],
        };

        return new self($rule, $type, $c);
    }

    /** Null when the visit is clean, else a short Thai note naming the offending codes. */
    public function evaluate(RuleVisit $v): ?string
    {
        $dx = $v->dx;
        $p = $this->p;
        $detail = null;
        switch ($this->type) {
            case HaitRuleType::SexSpecific:
                if ($v->sex === null || $v->sex === $p['allowed'] || ($v->sex !== 1 && $v->sex !== 2)) {
                    return null;
                }
                $hit = $this->hits($dx, array_keys($dx), $p['m']);
                if ($hit !== []) {
                    $detail = ($v->sex === 2 ? 'ผู้ป่วยหญิง' : 'ผู้ป่วยชาย').' พบรหัส '.self::codesOf($dx, $hit);
                }
                break;
            case HaitRuleType::PdxInSet:
                $hit = $this->hits($dx, $v->pdxIndexes(), $p['m']);
                if ($hit !== []) {
                    $detail = 'รหัสโรคหลัก '.self::codesOf($dx, $hit);
                }
                break;
            case HaitRuleType::CodeInList:
                $hit = $this->hits($dx, array_keys($dx), $p['m']);
                if ($hit !== []) {
                    $detail = 'พบรหัส '.self::codesOf($dx, $hit);
                }
                break;
            case HaitRuleType::ProcInList:
                $hit = [];
                foreach ($v->proc as $code) {
                    if ($p['m']->matches($code)) {
                        $hit[$code] = true;
                    }
                }
                if ($hit !== []) {
                    $detail = 'พบรหัสหัตถการ '.implode(', ', array_slice(array_keys($hit), 0, 4));
                }
                break;
            case HaitRuleType::RequiredCompanion:
                $trig = [];
                foreach ($dx as $i => $row) {
                    if ($p['rm']->matches($row['code'])) {
                        return null;
                    }
                    if ($p['tm']->matches($row['code'])) {
                        $trig[] = $i;
                    }
                }
                if ($trig !== []) {
                    $detail = 'พบรหัส '.self::codesOf($dx, $trig).' แต่ไม่มีรหัสที่ต้องมีร่วม ('.$p['req'].')';
                }
                break;
            case HaitRuleType::FormatLength:
                $hit = [];
                foreach ($dx as $i => $row) {
                    if (strlen($row['code']) !== $p['len'] && $p['m']->matches($row['code'])) {
                        $hit[] = $i;
                    }
                }
                if ($hit !== []) {
                    $detail = 'รหัส '.self::codesOf($dx, $hit).' ความยาวไม่ครบ '.$p['len'].' ตัวอักษร';
                }
                break;
            case HaitRuleType::ForbiddenCombo:
                $t = $this->hits($dx, $this->rows($v, $p['tw']), $p['tm']);
                if ($t === []) {
                    return null;
                }
                $f = [];
                foreach ($this->rows($v, $p['fw'], array_flip($t)) as $i) {
                    $code = $dx[$i]['code'];
                    if (! $p['fm']->matches($code) || ($p['em'] !== null && $p['em']->matches($code))) {
                        continue;
                    }
                    if (count($t) === 1 && $t[0] === $i) {
                        continue;
                    }
                    $f[] = $i;
                }
                if ($f !== []) {
                    $detail = 'รหัส '.self::codesOf($dx, $t).' ใช้ร่วมกับ '.self::codesOf($dx, $f);
                }
                break;
        }

        return $detail === null ? null : mb_substr($detail, 0, 250);
    }

    /**
     * @param  list<array{code: string, type: ?string, seq: ?int}>  $dx
     * @param  list<int>  $indexes
     * @return list<int>
     */
    private function hits(array $dx, array $indexes, CodeMatcher $m): array
    {
        return array_values(array_filter($indexes, fn (int $i) => $m->matches($dx[$i]['code'])));
    }

    /** @param  array<int, true>  $exclude @return list<int> */
    private function rows(RuleVisit $v, string $where, array $exclude = []): array
    {
        if ($where === 'pdx') {
            return $v->pdxIndexes();
        }
        $out = [];
        foreach (array_keys($v->dx) as $i) {
            if ($where === 'any' || ! isset($exclude[$i])) {
                $out[] = $i;
            }
        }

        return $out;
    }

    /** @param  list<array{code: string, type: ?string, seq: ?int}>  $dx @param  list<int>  $indexes */
    private static function codesOf(array $dx, array $indexes, int $limit = 4): string
    {
        $out = [];
        foreach ($indexes as $i) {
            $out[$dx[$i]['code']] = true;
            if (count($out) >= $limit) {
                break;
            }
        }

        return implode(', ', array_keys($out));
    }
}
