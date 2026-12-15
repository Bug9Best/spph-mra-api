<?php

namespace App\Domain\Hait\Rules;

/**
 * A comma separated list of code tokens (legacy hr_tokens_parse / hr_matcher / hr_match). Codes are compared without dots, upper case:
 * "D29" is a prefix, "C60-C63" a range over the bounds' length (both the same length, the code's first characters compared as
 * strings), "A-T" a letter range and "*" any code; "D29.-" is read as "D29".
 */
final class CodeMatcher
{
    /** @param  array<int, array<string, true>>  $prefixes  length => prefixes @param  list<array{0: int, 1: string, 2: string}>  $ranges */
    private function __construct(
        private bool $any,
        private array $prefixes,
        private array $ranges,
    ) {}

    /** @return self|string the matcher, or the Thai reason the list is not valid */
    public static function parse(string $list): self|string
    {
        if (trim($list) === '') {
            return 'ยังไม่ได้ระบุรหัส';
        }
        $parts = explode(',', $list);
        if (count($parts) > 1000) {
            return 'ระบุรหัสได้ไม่เกิน 1,000 รายการ';
        }
        $any = false;
        $prefixes = [];
        $ranges = [];
        foreach ($parts as $raw) {
            $t = rtrim(strtoupper((string) preg_replace('/[\s.]+/', '', $raw)), '-');
            if ($t === '') {
                return 'พบรายการรหัสว่างระหว่างเครื่องหมายจุลภาค';
            }
            if ($t === '*') {
                $any = true;
            } elseif (preg_match('/^[A-Z0-9]{1,12}$/', $t)) {
                $prefixes[strlen($t)][$t] = true;
            } elseif (preg_match('/^([A-Z0-9]{1,12})-([A-Z0-9]{1,12})$/', $t, $m)) {
                if (strlen($m[1]) !== strlen($m[2])) {
                    return 'ช่วงรหัส '.$t.' ต้องมีความยาวต้นและปลายเท่ากัน';
                }
                if (strcmp($m[1], $m[2]) > 0) {
                    return 'ช่วงรหัส '.$t.' ต้นทางมากกว่าปลายทาง';
                }
                $ranges[] = [strlen($m[1]), $m[1], $m[2]];
            } else {
                return 'รูปแบบรหัสไม่ถูกต้อง: '.mb_substr(trim($raw), 0, 30);
            }
        }

        return new self($any, $prefixes, $ranges);
    }

    /** Parses a list already validated. */
    public static function of(string $list): self
    {
        $m = self::parse($list);

        return $m instanceof self ? $m : throw new \InvalidArgumentException($m);
    }

    public function matches(string $code): bool
    {
        if ($code === '') {
            return false;
        }
        if ($this->any) {
            return true;
        }
        $n = strlen($code);
        foreach ($this->prefixes as $len => $set) {
            if ($n >= $len && isset($set[substr($code, 0, $len)])) {
                return true;
            }
        }
        foreach ($this->ranges as [$len, $lo, $hi]) {
            if ($n >= $len) {
                $p = substr($code, 0, $len);
                if (strcmp($p, $lo) >= 0 && strcmp($p, $hi) <= 0) {
                    return true;
                }
            }
        }

        return false;
    }
}
