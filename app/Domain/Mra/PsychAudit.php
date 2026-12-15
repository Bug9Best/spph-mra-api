<?php

namespace App\Domain\Mra;

/**
 * One Psych IPD medical record audit (audit_psych_head) with its topic scores (audit_psych_detail)
 * and its Rehabilitation record rows (audit_psych_rehab). It uses the 12 IPD topics, with two rules of its own:
 * a living patient ("ALIVE") takes criterion 7 of topic 1 out of the full score, and topic 11 scores
 * the rounded average of the rehab rows that are not NA.
 */
final class PsychAudit
{
    public const ALIVE_TOPIC = 1;

    public const ALIVE_CRITERION = 7;

    public const REHAB_TOPIC = 11;

    /** The tag the legacy form keeps in topic 1's remarks for a living patient. */
    public const ALIVE_TAG = '[ALIVE]';

    /**
     * @param  list<string>  $findings  e.g. sort_error, no_identifier, result_no_issue, result_has_issue
     * @param  list<TopicScore>  $scores
     * @param  list<PsychRehab>  $rehab
     */
    public function __construct(
        public ?int $id,
        public string $an,
        public ?string $hn,
        public string $patientName,
        public int $departmentId,
        public int $wardId,
        public ?int $doctorId,
        public ?int $docAuditorId,
        public int $professionId,
        public ?int $coAuditorId,
        public ?string $admitDate,
        public string $dischargeDate,
        public ?string $auditDate,
        public bool $alive,
        public array $findings,
        public string $overallRemark,
        public array $scores,
        public array $rehab,
        public ?int $recorderId = null,
        public ?int $updatedBy = null,
        public int $totalScore = 0,
        public int $totalFullScore = 0,
        public float $totalPercent = 0.0,
        public ?string $createdAt = null,
        public ?string $updatedAt = null,
        public ?PsychAuditNames $names = null,
    ) {}

    /** @param  list<IpdTopic>  $topics */
    public function score(array $topics): void
    {
        $given = array_map(fn (TopicScore $s) => match (true) {
            $s->topicId === self::ALIVE_TOPIC && $this->alive => new TopicScore($s->topicId, $s->na, $s->missing, $s->noRecord, $s->checked, [...$s->naColumns, self::ALIVE_CRITERION], $s->remarks),
            $s->topicId === self::REHAB_TOPIC => new TopicScore($s->topicId, $s->na, $s->missing, $s->noRecord, [], [], $s->remarks),
            default => $s,
        }, $this->scores);
        $sheet = ScoreSheet::tally($given, $topics);
        $this->scores = $sheet->scores;
        $rehab = $this->scoreFor(self::REHAB_TOPIC);
        $this->totalScore = $sheet->totalScore + ($rehab !== null && ! $rehab->blocked() ? $this->rehabAverage() : 0);
        $this->totalFullScore = $sheet->totalFullScore;
        $this->totalPercent = $this->totalFullScore > 0 ? round($this->totalScore / $this->totalFullScore * 100, 2) : 0.0;
    }

    /** A topic's score: topic 11 takes the rehab average unless it is NA, Missing or No record. */
    public function rawScore(TopicScore $score, int $maxCriteria): int
    {
        if ($score->topicId === self::REHAB_TOPIC && ! $score->blocked()) {
            return min($this->rehabAverage(), $score->fullScore($maxCriteria));
        }

        return $score->rawScore($maxCriteria);
    }

    /** The legacy rule: the rounded mean of the rows that are not NA, 0 when there are none. */
    public function rehabAverage(): int
    {
        return PsychRehab::average($this->rehab, PsychRehab::CRITERIA);
    }

    public function scoreFor(int $topicId): ?TopicScore
    {
        foreach ($this->scores as $score) {
            if ($score->topicId === $topicId) {
                return $score;
            }
        }

        return null;
    }
}
