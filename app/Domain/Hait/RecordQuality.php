<?php

namespace App\Domain\Hait;

use App\Domain\Shared\DomainException;

/**
 * A scored record-quality form (A1 OPD / A3 IPD), as the legacy hait_score_calc(): every topic must be scored,
 * an NA topic leaves its maximum out of the full score, and NA is refused on topics that do not allow it.
 */
final class RecordQuality
{
    /** @param  list<HaitTopicScore>  $scores  one per topic, in topic order */
    private function __construct(
        public array $scores,
        public int $totalScore,
        public int $totalFullScore,
        public float $totalPercent,
    ) {}

    /**
     * @param  list<HaitTopic>  $topics
     * @param  list<HaitTopicScore>  $given
     */
    public static function score(array $topics, array $given): self
    {
        $byTopic = [];
        foreach ($given as $score) {
            $byTopic[$score->topicId] = $score;
        }
        $errors = [];
        $scores = [];
        $total = 0;
        $full = 0;
        foreach ($topics as $topic) {
            $score = $byTopic[$topic->id] ?? new HaitTopicScore($topic->id, null);
            if ($score->na && $topic->canBeNa) {
                $scores[] = new HaitTopicScore($topic->id, null, true, $score->remarks);

                continue;
            }
            if ($score->na) {
                $errors[] = "หัวข้อ {$topic->name} ไม่อนุญาตให้ NA";
            } elseif ($score->score === null) {
                $errors[] = "ยังไม่ได้ให้คะแนนหัวข้อ {$topic->name}";
            } elseif ($score->score < $topic->minScore || $score->score > $topic->maxScore) {
                $errors[] = "คะแนนหัวข้อ {$topic->name} ต้องอยู่ระหว่าง {$topic->minScore}-{$topic->maxScore}";
            }
            $raw = $score->score ?? 0;
            $scores[] = new HaitTopicScore($topic->id, $raw, false, $score->remarks);
            $total += $raw;
            $full += $topic->maxScore;
        }
        if ($errors !== []) {
            throw new DomainException(implode(' / ', $errors), 'a1');
        }

        return new self($scores, $total, $full, $full > 0 ? round($total / $full * 100, 2) : 0.0);
    }

    /** A form as stored: the totals are the saved ones, not recalculated. @param  list<HaitTopicScore>  $scores */
    public static function stored(array $scores, int $totalScore, int $totalFullScore, float $totalPercent): self
    {
        return new self($scores, $totalScore, $totalFullScore, $totalPercent);
    }
}
