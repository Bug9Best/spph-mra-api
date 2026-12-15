<?php

namespace App\Domain\Mra;

/**
 * The marks for one topic of an audit: the whole topic NA, Missing or No record, or up to 9 criteria ticked.
 * A single criterion can also be marked NA, which takes it out of the topic's full score.
 */
final class TopicScore
{
    public const COLUMNS = 9;

    /** @var list<int> */
    public array $checked;

    /** @var list<int> */
    public array $naColumns;

    /** @var list<string> */
    public array $remarks;

    /**
     * @param  list<int>  $checked  ticked criteria, 1-9
     * @param  list<int>  $naColumns  criteria marked NA, 1-9
     * @param  list<string>  $remarks
     */
    public function __construct(
        public int $topicId,
        public bool $na = false,
        public bool $missing = false,
        public bool $noRecord = false,
        array $checked = [],
        array $naColumns = [],
        array $remarks = [],
    ) {
        $this->naColumns = self::columns($naColumns);
        $this->checked = array_values(array_diff(self::columns($checked), $this->naColumns));
        $this->remarks = array_values(array_unique(array_filter(array_map('trim', $remarks), fn (string $r) => $r !== '')));
    }

    /** Whether the criteria cannot be ticked: the topic is NA, Missing or No record. */
    public function blocked(): bool
    {
        return $this->na || $this->missing || $this->noRecord;
    }

    /** The legacy rule: NA scores 0 of 0; Missing / No record 0 of the full criteria; otherwise each NA criterion lowers the full score. */
    public function fullScore(int $maxCriteria): int
    {
        if ($this->na) {
            return 0;
        }
        if ($this->missing || $this->noRecord) {
            return $maxCriteria;
        }

        return max(0, $maxCriteria - count($this->naColumns));
    }

    public function rawScore(int $maxCriteria): int
    {
        return $this->blocked() ? 0 : min(count($this->ticked($maxCriteria)), $this->fullScore($maxCriteria));
    }

    /** The criteria stored as ticked (c1-c9): only those the form lets one tick. @return list<int> */
    public function ticked(int $maxCriteria): array
    {
        return $this->blocked() ? [] : array_values(array_filter($this->checked, fn (int $c) => $c <= $maxCriteria));
    }

    /** @param  list<int>  $columns  @return list<int> */
    private static function columns(array $columns): array
    {
        $valid = array_unique(array_filter(array_map('intval', $columns), fn (int $c) => $c >= 1 && $c <= self::COLUMNS));
        sort($valid);

        return array_values($valid);
    }
}
