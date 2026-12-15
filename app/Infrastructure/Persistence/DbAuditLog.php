<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Mra\AuditLog;
use App\Domain\Mra\AuditLogEntry;
use App\Infrastructure\Persistence\Models\AuditLogModel;
use Illuminate\Support\Facades\DB;

final class DbAuditLog implements AuditLog
{
    public function record(string $module, int $sessionId, int $userId, string $action, ?float $scoreBefore, ?float $scoreAfter): void
    {
        AuditLogModel::create([
            'session_id' => $sessionId,
            'module' => $module,
            'user_id' => $userId,
            'action' => $action,
            'score_before' => $scoreBefore,
            'score_after' => $scoreAfter,
            'timestamp' => now()->format('Y-m-d H:i:s'),
        ]);
    }

    public function forSession(string $module, int $sessionId): array
    {
        return DB::table('audit_logs as l')
            ->leftJoin('users as u', 'u.id', '=', 'l.user_id')
            ->where('l.module', $module)
            ->where('l.session_id', $sessionId)
            ->orderByDesc('l.timestamp')
            ->orderByDesc('l.id')
            ->get(['l.timestamp', 'u.fullname', 'l.action', 'l.score_before', 'l.score_after'])
            ->map(fn (object $r) => new AuditLogEntry(
                (string) $r->timestamp,
                $r->fullname,
                $r->action,
                $r->score_before === null ? null : (float) $r->score_before,
                $r->score_after === null ? null : (float) $r->score_after,
            ))
            ->all();
    }
}
