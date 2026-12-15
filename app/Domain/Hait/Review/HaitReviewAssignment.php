<?php

namespace App\Domain\Hait\Review;

/** The legacy hr_assign: round-robin over the reviewer pool, never giving a record to the auditor who audited it first. */
final class HaitReviewAssignment
{
    /**
     * @param  list<array{0: int, 1: int}>  $cases  [ICD head id, first auditor id] in draw order
     * @param  list<int>  $pool  reviewer ids
     * @return list<array{0: int, 1: ?int}> [ICD head id, reviewer id or null when no one else is in the pool]
     */
    public static function assign(array $cases, array $pool): array
    {
        $pool = array_values(array_unique(array_map('intval', $pool)));
        $n = count($pool);
        $pointer = 0;
        $out = [];
        foreach ($cases as [$headId, $auditorId]) {
            $pick = null;
            for ($i = 0; $i < $n; $i++) {
                $candidate = $pool[($pointer + $i) % $n];
                if ($candidate !== $auditorId) {
                    $pick = $candidate;
                    $pointer = ($pointer + $i + 1) % $n;
                    break;
                }
            }
            $out[] = [$headId, $pick];
        }

        return $out;
    }
}
