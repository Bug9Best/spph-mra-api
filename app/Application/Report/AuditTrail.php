<?php

namespace App\Application\Report;

use App\Domain\Report\AuditModule;
use App\Domain\Report\ReportSource;
use App\Domain\Report\TrailEntry;

/**
 * "Audit Trail แก้ไขคะแนน" (admins only): who created or edited which audit, and how its score moved.
 * Filtered by action, user, AN/VN/HN and "score changed only", summed up, then cut into pages of 50
 * (or up to 10,000 rows for an export).
 */
final class AuditTrail
{
    public const PER_PAGE = 50;

    public const EXPORT_LIMIT = 10000;

    public function __construct(private ReportSource $source) {}

    /**
     * @param  array{action: ?string, user_id: ?int, changed_only: bool, search: string}  $filter
     * @return array<string, mixed>
     */
    public function run(AuditModule $module, string $from, string $to, array $filter, int $page, bool $all = false): array
    {
        $entries = $this->source->trail($module, $from, $to);
        $users = [];
        foreach ($entries as $e) {
            $users[$e->userId] ??= ['id' => $e->userId, 'name' => $e->userName ?? "ผู้ใช้รหัส {$e->userId}"];
        }
        usort($users, fn (array $a, array $b) => strcmp($a['name'], $b['name']));

        $search = mb_strtolower(trim($filter['search']));
        $entries = array_values(array_filter($entries, fn (TrailEntry $e) => ($filter['action'] === null || $e->action === $filter['action'])
            && ($filter['user_id'] === null || $e->userId === $filter['user_id'])
            && (! $filter['changed_only'] || abs($e->delta() ?? 0) >= 0.01)
            && ($search === '' || str_contains(mb_strtolower((string) $e->caseKey), $search) || str_contains(mb_strtolower((string) $e->hn), $search))));

        $deltas = array_values(array_filter(array_map(fn (TrailEntry $e) => $e->delta(), $entries), fn (?float $d) => $d !== null));
        $total = count($entries);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pages);
        $shown = $all ? array_slice($entries, 0, self::EXPORT_LIMIT) : array_slice($entries, ($page - 1) * self::PER_PAGE, self::PER_PAGE);

        return [
            'start' => $from,
            'end' => $to,
            'total' => $total,
            'creates' => count(array_filter($entries, fn (TrailEntry $e) => $e->action === 'create')),
            'updates' => count($deltas),
            'changed' => count(array_filter($deltas, fn (float $d) => abs($d) >= 0.01)),
            'average_change' => $deltas ? round(array_sum(array_map('abs', $deltas)) / count($deltas), 2) : null,
            'largest_rise' => $deltas ? max(0, max($deltas)) : null,
            'largest_fall' => $deltas ? abs(min(0, min($deltas))) : null,
            'users' => $users,
            'page' => $page,
            'pages' => $pages,
            'per_page' => self::PER_PAGE,
            'logs' => array_map(fn (TrailEntry $e) => [
                'id' => $e->id,
                'timestamp' => $e->timestamp,
                'action' => $e->action,
                'user' => $e->userName,
                'case_key' => $e->caseKey,
                'hn' => $e->hn,
                'unit' => $e->unitName,
                'score_before' => $e->action === 'update' && $e->scoreBefore !== null ? round($e->scoreBefore, 2) : null,
                'score_after' => $e->scoreAfter === null ? null : round($e->scoreAfter, 2),
                'delta' => $e->delta(),
            ], $shown),
        ];
    }
}
