<?php

namespace App\Domain\Report;

/** Running totals of one topic's rows: pooled score and the Missing / No record / NA counts. */
final class TopicTally
{
    public int $rows = 0;

    public float $score = 0.0;

    public float $fullScore = 0.0;

    public int $missing = 0;

    public int $noRecord = 0;

    public int $na = 0;

    public function add(ReportDetail $detail): void
    {
        $this->rows++;
        $this->score += $detail->rawScore;
        $this->fullScore += $detail->maxScore;
        $this->missing += $detail->missing ? 1 : 0;
        $this->noRecord += $detail->noRecord ? 1 : 0;
        $this->na += $detail->na ? 1 : 0;
    }

    public function percent(int $decimals = 2): ?float
    {
        return ReportRules::percent($this->score, $this->fullScore, $decimals);
    }
}
