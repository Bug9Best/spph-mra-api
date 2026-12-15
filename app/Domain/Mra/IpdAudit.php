<?php

namespace App\Domain\Mra;

/** One IPD medical record audit (audit_ipd_head) with its topic scores (audit_ipd_detail). */
final class IpdAudit
{
    /**
     * @param  list<string>  $findings  e.g. sort_error, no_identifier, result_no_issue, result_has_issue
     * @param  list<TopicScore>  $scores
     */
    public function __construct(
        public ?int $id,
        public string $an,
        public ?string $hn,
        public string $patientName,
        public ?int $departmentId,
        public ?int $wardId,
        public ?int $doctorId,
        public ?int $auditorId,
        public ?string $admitDate,
        public string $dischargeDate,
        public ?string $auditDate,
        public array $findings,
        public string $otherText,
        public string $overallRemark,
        public array $scores,
        public ?int $recorderId = null,
        public ?int $updatedBy = null,
        public int $totalScore = 0,
        public int $totalFullScore = 0,
        public float $totalPercent = 0.0,
        public ?string $createdAt = null,
        public ?string $updatedAt = null,
        public ?IpdAuditNames $names = null,
    ) {}

    /** @param  list<IpdTopic>  $topics */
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
