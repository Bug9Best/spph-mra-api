<?php

namespace App\Infrastructure\Persistence;

use App\Domain\Hait\HaitTopicScore;
use Illuminate\Support\Facades\DB;

/**
 * The topic scores of a record-quality head: audit_hait_opd_detail (A1) or audit_hait_ipd_detail (A3),
 * which share their columns. Remarks are a JSON list; some older rows hold comma-separated text.
 */
final class HaitScoreRows
{
    /** @return list<HaitTopicScore> */
    public function read(string $table, int $headId): array
    {
        return DB::table($table)->where('session_id', $headId)->orderBy('topic_id')->get()
            ->map(fn (object $d) => new HaitTopicScore((int) $d->topic_id, (bool) $d->is_na ? null : (int) $d->raw_score, (bool) $d->is_na, $this->remarks($d->remark)))
            ->all();
    }

    /** Replaces the head's scores. @param  list<HaitTopicScore>  $scores */
    public function write(string $table, int $headId, array $scores): void
    {
        DB::table($table)->where('session_id', $headId)->delete();
        foreach ($scores as $score) {
            DB::table($table)->insert([
                'session_id' => $headId,
                'topic_id' => $score->topicId,
                'raw_score' => $score->na ? 0 : (int) $score->score,
                'is_na' => $score->na,
                'remark' => $score->remarks !== [] ? json_encode(array_values($score->remarks), JSON_UNESCAPED_UNICODE) : null,
            ]);
        }
    }

    /** @return list<string> */
    private function remarks(?string $raw): array
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return [];
        }
        $list = str_starts_with($raw, '[') ? json_decode($raw, true) : explode(',', $raw);

        return is_array($list) ? array_values(array_filter(array_map(fn ($v) => trim((string) $v), $list), fn (string $v) => $v !== '')) : [];
    }
}
