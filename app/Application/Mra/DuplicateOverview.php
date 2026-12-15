<?php

namespace App\Application\Mra;

use App\Domain\Mra\DuplicateChecker;
use App\Domain\Mra\DuplicateSystem;

/**
 * The admin page report/duplicate_check.php over every audit system: A) the same AN / VN recorded more than once in a
 * system, B) one HN under different names, C) an HN audited more than once in a system (often legitimate). It only
 * warns; nothing blocks a save. HN and names: admins only.
 */
final class DuplicateOverview
{
    public const LABELS = [
        'mra_ipd' => 'MRA IPD',
        'mra_opd' => 'MRA OPD',
        'psych_ipd' => 'จิตเวช IPD',
        'psych_opd' => 'จิตเวช OPD',
        'hait_ipd' => 'HAIT IPD (A3)',
        'hait_opd' => 'HAIT OPD (A1)',
        'hait_icd_o' => 'HAIT ICD OPD',
        'hait_icd_i' => 'HAIT ICD IPD',
    ];

    public function __construct(private DuplicateChecker $checker) {}

    /** @return array<string, mixed> */
    public function build(): array
    {
        $rows = array_map(fn (array $r) => [
            'system' => $r['system']->value, 'label' => self::LABELS[$r['system']->value], 'id' => $r['id'], 'uid' => $r['uid'],
            'hn' => $r['hn'], 'key' => $r['key'], 'name' => $r['name'],
        ], $this->checker->records());

        $group = function (callable $key) use ($rows): array {
            $groups = [];
            foreach ($rows as $r) {
                $k = $key($r);
                if ($k !== null) {
                    $groups[$k][] = $r;
                }
            }

            return $groups;
        };
        $encounters = array_values(array_filter(
            $group(fn ($r) => $r['key'] === '' ? null : $r['system'].'|'.mb_strtolower($r['key'])),
            fn (array $g) => count($g) > 1,
        ));
        $names = [];
        foreach ($group(fn ($r) => $r['hn'] === '' ? null : mb_strtolower($r['hn'])) as $g) {
            $seen = [];
            foreach ($g as $r) {
                $seen[mb_strtolower($r['name'])] = $r['name'];
            }
            if (count($seen) > 1) {
                $names[] = ['hn' => $g[0]['hn'], 'names' => array_values($seen), 'rows' => $g];
            }
        }
        $repeats = array_values(array_filter(
            $group(fn ($r) => $r['hn'] === '' ? null : $r['system'].'|'.mb_strtolower($r['hn'])),
            fn (array $g) => count($g) > 1,
        ));
        usort($repeats, fn (array $a, array $b) => count($b) <=> count($a));

        return [
            'records' => count($rows),
            'systems' => count(DuplicateSystem::cases()),
            'encounters' => $encounters,
            'names' => $names,
            'repeats' => $repeats,
        ];
    }
}
