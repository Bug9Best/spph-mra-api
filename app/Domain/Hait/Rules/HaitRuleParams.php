<?php

namespace App\Domain\Hait\Rules;

/**
 * Checks a rule's params_json for its type (legacy hr_validate_params): pure data, never executed or turned into SQL.
 * Unknown keys are refused; allowed_sex comes back as "1" / "2" and length as an int.
 */
final class HaitRuleParams
{
    /** @return array{ok: bool, errors: list<string>, params: array<string, mixed>|null} */
    public static function validate(string $ruleType, string $json): array
    {
        $type = HaitRuleType::tryFrom($ruleType);
        if ($type === null) {
            return self::fail(['ไม่รู้จักชนิดกฎ: '.mb_substr($ruleType, 0, 30)]);
        }
        if (strlen($json) > 20000) {
            return self::fail(['พารามิเตอร์ยาวเกินไป']);
        }
        $p = json_decode($json, true, 6);
        if (! is_array($p) || ($p !== [] && array_is_list($p))) {
            return self::fail(['พารามิเตอร์ต้องเป็น JSON object (เช่น {"codes":"J069"})']);
        }
        $err = [];
        $codes = function (array $src, string $key, string $label) use (&$err): ?string {
            if (! isset($src[$key]) || ! is_string($src[$key])) {
                $err[] = "ต้องระบุ \"$label\" เป็นข้อความรหัสคั่นด้วยจุลภาค";

                return null;
            }
            $m = CodeMatcher::parse($src[$key]);
            if (is_string($m)) {
                $err[] = "$label: ".$m;

                return null;
            }

            return $src[$key];
        };
        $only = function (array $src, array $allowed, string $where) use (&$err): void {
            foreach (array_keys($src) as $k) {
                if (! in_array($k, $allowed, true)) {
                    $err[] = 'พารามิเตอร์ที่ไม่รู้จัก'.($where !== '' ? " ใน $where" : '').': '.mb_substr((string) $k, 0, 30);
                }
            }
        };
        $out = [];
        switch ($type) {
            case HaitRuleType::SexSpecific:
                $only($p, ['allowed_sex', 'codes'], '');
                $s = $p['allowed_sex'] ?? null;
                if (is_int($s)) {
                    $s = (string) $s;
                }
                if ($s !== '1' && $s !== '2') {
                    $err[] = 'allowed_sex ต้องเป็น "1" (ชาย) หรือ "2" (หญิง)';
                }
                $out = ['allowed_sex' => $s, 'codes' => $codes($p, 'codes', 'codes')];
                break;
            case HaitRuleType::PdxInSet:
            case HaitRuleType::CodeInList:
            case HaitRuleType::ProcInList:
                $only($p, ['codes'], '');
                $out = ['codes' => $codes($p, 'codes', 'codes')];
                break;
            case HaitRuleType::RequiredCompanion:
                $only($p, ['trigger', 'require'], '');
                $out = ['trigger' => $codes($p, 'trigger', 'trigger'), 'require' => $codes($p, 'require', 'require')];
                break;
            case HaitRuleType::ForbiddenCombo:
                $only($p, ['trigger', 'forbid', 'except'], '');
                foreach (['trigger', 'forbid'] as $part) {
                    if (! isset($p[$part]) || ! is_array($p[$part]) || array_is_list($p[$part])) {
                        $err[] = "ต้องระบุ \"$part\" เป็น object {\"where\":...,\"codes\":...}";
                        $out[$part] = null;

                        continue;
                    }
                    $only($p[$part], ['where', 'codes'], $part);
                    $w = $p[$part]['where'] ?? null;
                    $okW = $part === 'trigger' ? ['pdx', 'any'] : ['pdx', 'any', 'other'];
                    if (! is_string($w) || ! in_array($w, $okW, true)) {
                        $err[] = "$part.where ต้องเป็น ".implode(' / ', $okW);
                    }
                    $out[$part] = ['where' => $w, 'codes' => $codes($p[$part], 'codes', "$part.codes")];
                }
                if (array_key_exists('except', $p)) {
                    $out['except'] = $codes($p, 'except', 'except');
                }
                break;
            case HaitRuleType::FormatLength:
                $only($p, ['codes', 'length'], '');
                $len = $p['length'] ?? null;
                if (is_string($len) && ctype_digit($len)) {
                    $len = (int) $len;
                }
                if (! is_int($len) || $len < 1 || $len > 12) {
                    $err[] = 'length ต้องเป็นจำนวนเต็ม 1-12';
                }
                $out = ['codes' => $codes($p, 'codes', 'codes'), 'length' => $len];
                break;
        }

        return $err === [] ? ['ok' => true, 'errors' => [], 'params' => $out] : self::fail($err);
    }

    /** @param  list<string>  $errors @return array{ok: false, errors: list<string>, params: null} */
    private static function fail(array $errors): array
    {
        return ['ok' => false, 'errors' => $errors, 'params' => null];
    }
}
