<?php

namespace App\Domain\Mra;

/**
 * One Psych OPD medical record audit (audit_psych_opd_head) with its topic scores (audit_psych_opd_detail)
 * and its Rehabilitation record rows (audit_psych_opd_rehab). Topic 10 takes the rehab rows' rounded average
 * of 7 when there are rows: NA if every row is NA, otherwise scored whatever its own boxes said.
 * Without rows only its NA / Missing / No record boxes count, as the legacy form locked its criteria.
 */
final class PsychOpdAudit
{
    public const REHAB_TOPIC = 10;

    /**
     * @param  list<string>  $findings  any of handwriting, no_time, no_signature, no_icd10
     * @param  list<TopicScore>  $scores
     * @param  list<PsychRehab>  $rehab
     */
    public function __construct(
        public ?int $id,
        public string $vn,
        public string $hn,
        public string $patientName,
        public string $visitDate,
        public ?string $visitTime,
        public ?int $departmentId,
        public ?int $doctorId,
        public ?int $auditorId,
        public ?string $auditDate,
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
        public ?OpdAuditNames $names = null,
    ) {}

    /** @param  list<ScoringTopic>  $topics */
    public function score(array $topics): void
    {
        $given = array_map(fn (TopicScore $s) => $s->topicId === self::REHAB_TOPIC ? $this->rehabTopic($s) : $s, $this->scores);
        if (! in_array(self::REHAB_TOPIC, array_map(fn (TopicScore $s) => $s->topicId, $given), true)) {
            $given[] = $this->rehabTopic(new TopicScore(self::REHAB_TOPIC));
        }
        $sheet = ScoreSheet::tally($given, $topics);
        $this->scores = $sheet->scores;
        $rehab = $this->scoreFor(self::REHAB_TOPIC);
        $max = ScoreSheet::maxCriteria($topics)[self::REHAB_TOPIC] ?? PsychRehab::OPD_CRITERIA;
        $this->totalScore = $sheet->totalScore + ($rehab !== null ? $this->rawScore($rehab, $max) : 0);
        $this->totalFullScore = $sheet->totalFullScore;
        $this->totalPercent = $this->totalFullScore > 0 ? round($this->totalScore / $this->totalFullScore * 100, 2) : 0.0;
    }

    /** A topic's score: topic 10 takes the rehab average when it has rows and is not blocked. */
    public function rawScore(TopicScore $score, int $maxCriteria): int
    {
        if ($score->topicId === self::REHAB_TOPIC) {
            return $this->rehab === [] || $score->blocked() ? 0 : min($this->rehabAverage(), $score->fullScore($maxCriteria));
        }

        return $score->rawScore($maxCriteria);
    }

    public function rehabAverage(): int
    {
        return PsychRehab::average($this->rehab, PsychRehab::OPD_CRITERIA);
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

    /** Topic 10 without ticks of its own: the rows decide NA, and with no rows its own flags stand. */
    private function rehabTopic(TopicScore $given): TopicScore
    {
        if ($this->rehab === []) {
            return new TopicScore(self::REHAB_TOPIC, $given->na, $given->missing, $given->noRecord, [], [], $given->remarks);
        }
        $allNa = array_filter($this->rehab, fn (PsychRehab $r) => ! $r->score->na) === [];

        return new TopicScore(self::REHAB_TOPIC, $allNa, false, false, [], [], $given->remarks);
    }
}
