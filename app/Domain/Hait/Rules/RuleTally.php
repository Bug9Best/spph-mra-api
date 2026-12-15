<?php

namespace App\Domain\Hait\Rules;

/**
 * The counts of one run, fed visit by visit (legacy hr_state_*): a visit without a diagnosis row is left out; each rule counts a
 * visit at most once, by clinic too, and keeps the first 500 offending visits.
 */
final class RuleTally
{
    public const MAX_VIOLATIONS = 500;

    public const NO_DEPT = '(ไม่ระบุ)';

    public int $total = 0;

    /** @var array<int, int> rule id => visits found */
    public array $found = [];

    /** @var array<int, list<array{visit_id: int, detail: string}>> */
    public array $violations = [];

    /** @var array<string, array{total: int, found: array<int, int>}> */
    public array $depts = [];

    /** @param  list<CompiledRule>  $rules */
    public function __construct(public array $rules, private int $cap = self::MAX_VIOLATIONS)
    {
        foreach ($rules as $r) {
            $this->found[$r->rule->id] = 0;
            $this->violations[$r->rule->id] = [];
        }
    }

    public function add(RuleVisit $visit): void
    {
        if ($visit->dx === []) {
            return;
        }
        $this->total++;
        $d = trim((string) $visit->dept);
        $d = $d === '' ? self::NO_DEPT : mb_substr($d, 0, 60);
        $this->depts[$d] ??= ['total' => 0, 'found' => []];
        $this->depts[$d]['total']++;
        foreach ($this->rules as $r) {
            $detail = $r->evaluate($visit);
            if ($detail === null) {
                continue;
            }
            $id = $r->rule->id;
            $this->found[$id]++;
            $this->depts[$d]['found'][$id] = ($this->depts[$d]['found'][$id] ?? 0) + 1;
            if (count($this->violations[$id]) < $this->cap) {
                $this->violations[$id][] = ['visit_id' => $visit->id, 'detail' => $detail];
            }
        }
    }
}
