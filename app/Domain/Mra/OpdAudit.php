<?php

namespace App\Domain\Mra;

/** One OPD medical record audit (audit_opd_head) with its topic scores (audit_opd_detail). */
final class OpdAudit
{
    /**
     * @param  list<string>  $findings  any of handwriting, no_time, no_signature, no_icd10
     * @param  list<TopicScore>  $scores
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
        public ?int $recorderId = null,
        public ?int $updatedBy = null,
        public int $totalScore = 0,
        public int $totalFullScore = 0,
        public float $totalPercent = 0.0,
        public ?string $createdAt = null,
        public ?string $updatedAt = null,
        public ?OpdAuditNames $names = null,
    ) {}

    /** @param  list<OpdTopic>  $topics */
    public function score(array $topics): void
    {
        $sheet = ScoreSheet::tally($this->scores, $topics);
        $this->scores = $sheet->scores;
        $this->totalScore = $sheet->totalScore;
        $this->totalFullScore = $sheet->totalFullScore;
        $this->totalPercent = $sheet->totalPercent;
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
