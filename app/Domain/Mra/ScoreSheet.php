<?php

namespace App\Domain\Mra;

/** The scored topics of one audit form and their totals. */
final class ScoreSheet
{
    /** @param  list<TopicScore>  $scores */
    private function __construct(
        public array $scores,
        public int $totalScore,
        public int $totalFullScore,
        public float $totalPercent,
    ) {}

    /**
     * Gives every topic a score row, as the legacy forms always saved all of them, and totals the scores.
     * A topic that cannot be NA loses a given NA mark.
     *
     * @param  list<TopicScore>  $given
     * @param  list<ScoringTopic>  $topics
     */
    public static function tally(array $given, array $topics): self
    {
        $byTopic = [];
        foreach ($given as $score) {
            $byTopic[$score->topicId] = $score;
        }
        $scores = [];
        $total = 0;
        $full = 0;
        foreach ($topics as $topic) {
            $score = $byTopic[$topic->id] ?? new TopicScore($topic->id);
            if (! $topic->canBeNa) {
                $score->na = false;
            }
            $scores[] = $score;
            $total += $score->rawScore($topic->maxCriteria);
            $full += $score->fullScore($topic->maxCriteria);
        }

        return new self($scores, $total, $full, $full > 0 ? round($total / $full * 100, 2) : 0.0);
    }

    /**
     * Topic id => criteria count, for showing and storing scores.
     *
     * @param  list<ScoringTopic>  $topics
     * @return array<int, int>
     */
    public static function maxCriteria(array $topics): array
    {
        $max = [];
        foreach ($topics as $topic) {
            $max[$topic->id] = $topic->maxCriteria;
        }

        return $max;
    }
}
