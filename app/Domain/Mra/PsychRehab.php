<?php

namespace App\Domain\Mra;

/**
 * One Rehabilitation record row of a Psych audit (audit_psych_rehab, audit_psych_opd_rehab): an auditor
 * of one profession scores the rehab note of one round, against 9 criteria on IPD and 7 on OPD.
 * The audit's rehab topic (11 on IPD, 10 on OPD) scores the rows' average.
 */
final class PsychRehab
{
    /** The IPD form's criteria count. */
    public const CRITERIA = 9;

    public const OPD_CRITERIA = 7;

    public function __construct(
        public int $professionId,
        public ?int $auditorId,
        public int $roundNo,
        public TopicScore $score,
        public string $remark = '',
        public ?string $professionName = null,
        public ?string $auditorName = null,
        public int $criteria = self::CRITERIA,
    ) {}

    public function rawScore(): int
    {
        return $this->score->rawScore($this->criteria);
    }

    public function fullScore(): int
    {
        return $this->score->fullScore($this->criteria);
    }

    /**
     * The legacy rule for the rehab topic: the rounded mean of the rows that are not NA, 0 when there are none.
     *
     * @param  list<self>  $rows
     */
    public static function average(array $rows, int $criteria): int
    {
        $scored = array_filter($rows, fn (self $r) => ! $r->score->na);
        if ($scored === []) {
            return 0;
        }
        $mean = array_sum(array_map(fn (self $r) => $r->rawScore(), $scored)) / count($scored);

        return max(0, min($criteria, (int) round($mean)));
    }

    /** The profession, auditor and round that the table keeps unique within one audit. */
    public function key(): string
    {
        return $this->professionId.':'.($this->auditorId ?? 0).':'.$this->roundNo;
    }
}
